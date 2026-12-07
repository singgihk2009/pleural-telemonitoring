<?php

use App\Assessment\DailyInstrument;
use App\Assessment\ResearchFinal;
use App\Assessment\ResearchPilot;
use App\Assessment\SyntheticUatPublication;
use App\Auth\ResearchRoleCode;
use App\Education\EducationCatalog;
use App\Models\AuditLog;
use App\Models\ResearchRole;
use App\Models\StaffUser;
use App\Monitoring\ClinicalRuleV2;
use App\Monitoring\MockWhatsAppProvider;
use App\Monitoring\SyntheticWhatsAppOutbox;
use App\Notifications\NotificationChannels;
use App\Notifications\SyntheticAlertNotifications;
use App\Notifications\SyntheticEmailTransport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

Artisan::command('telenapas:create-staff', function () {
    if (ResearchFinal::configured() && ! ResearchFinal::enabled()) {
        $this->error('Research Final is disabled or misconfigured.');

        return 1;
    }
    if (ResearchPilot::configured() && ! ResearchPilot::enabled()) {
        $this->error('Research pilot is disabled or misconfigured.');

        return 1;
    }
    // Trusted console operator only; no password argument, environment variable or default account.
    $email = mb_strtolower(trim($this->ask('Staff email')));
    $name = $this->ask('Staff name');
    $role = $this->choice('Research role', array_values(array_map(fn ($role) => $role->value, array_filter(ResearchRoleCode::cases(), fn ($role) => $role !== ResearchRoleCode::Patient))));
    $password = $this->secret('Password (12–72 characters)');
    $confirmation = $this->secret('Confirm password');
    Validator::make(['email' => $email, 'nama' => $name, 'password' => $password, 'password_confirmation' => $confirmation], [
        'email' => 'required|email|max:190|unique:pengguna,email', 'nama' => 'required|string|max:120',
        'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed', function ($attribute, $value, $fail) {
            if (strlen($value) > 72) {
                $fail('The password must not exceed 72 bytes.');
            }
        }],
    ])->validate();
    DB::transaction(function () use ($email, $name, $password, $role) {
        $staff = StaffUser::create(['email' => $email, 'nama' => $name, 'password_hash' => Hash::make($password), 'status' => 'AKTIF']);
        $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => $role]));
        AuditLog::create(['actor_id' => null, 'aksi' => 'staff.provisioned', 'entity_type' => 'staff', 'entity_id' => (string) $staff->id, 'terjadi_pada' => now(), 'metadata_redacted' => ['outcome_code' => 'CONSOLE_OPERATOR']]);
    });
    $this->info('Staff account provisioned. Credentials are not displayed.');
})->purpose('Provision a staff account through a trusted, interactive console operator');

Artisan::command('telenapas:import-education-drafts', function (EducationCatalog $catalog) {
    if (! app()->environment(['local', 'testing', 'uat']) || DB::connection()->getDriverName() !== 'mysql'
        || ! (DB::connection()->getDatabaseName() === 'pleural_dev' || str_ends_with(DB::connection()->getDatabaseName(), '_test'))) {
        $this->error('Use a local development or disposable UAT MySQL schema.');

        return 1;
    }
    $drafts = json_decode(file_get_contents(resource_path('education/research-baseline.json')), true, flags: JSON_THROW_ON_ERROR);
    DB::transaction(function () use ($drafts, $catalog) {
        foreach ($drafts as $draft) {
            $catalog->validateLinks($draft['references']);
            if (! DB::table('education_topics')->insertOrIgnore(['code' => $draft['code']])) {
                continue;
            }
            $catalog->append((object) ['code' => $draft['code'], 'latest_version' => 0, 'published_version' => null], $draft, 'DRAFT', null);
            AuditLog::create(['actor_id' => null, 'aksi' => 'education.draft_imported', 'entity_type' => 'education_topic',
                'entity_id' => $draft['code'], 'terjadi_pada' => now(), 'metadata_redacted' => ['outcome_code' => 'CONSOLE_OPERATOR']]);
        }
    }, 3);
    $this->info('Missing topics imported as drafts. Existing topics preserved.');
})->purpose('Import the supplied education references as drafts in development or isolated UAT');

Artisan::command('telenapas:provision-synthetic-researcher', function () {
    if (! SyntheticUatPublication::isIsolated()
        || DB::selectOne('SELECT DATABASE() AS name')->name !== 'telenapas_synthetic_uat_test') {
        $this->error('Use the isolated synthetic UAT database.');

        return 1;
    }
    $password = rtrim(stream_get_contents(STDIN), "\r\n");
    if (strlen($password) < 16 || strlen($password) > 72) {
        $this->error('Supply a private 16–72 byte password on standard input.');

        return 1;
    }

    $email = 'synthetic-uat-researcher@example.invalid';
    $ready = DB::transaction(function () use ($email, $password) {
        $staff = StaffUser::where('email', $email)->lockForUpdate()->first();
        if ($staff) {
            return $staff->status === 'AKTIF'
                && $staff->roleCodes() === ['PENELITI_UTAMA'] && Hash::check($password, $staff->password_hash);
        }
        $staff = StaffUser::create(['email' => $email, 'nama' => 'SYNTHETIC UAT RESEARCHER',
            'password_hash' => $password, 'status' => 'AKTIF']);
        $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
        AuditLog::create(['actor_id' => null, 'aksi' => 'staff.provisioned', 'entity_type' => 'staff',
            'entity_id' => (string) $staff->id, 'terjadi_pada' => now(),
            'metadata_redacted' => ['outcome_code' => 'SYNTHETIC_UAT_CONSOLE']]);

        return true;
    }, 3);
    if (! $ready) {
        $this->error('Existing synthetic researcher differs from supplied configuration. No changes made.');

        return 1;
    }
    $this->info('Synthetic researcher ready.');
})->purpose('Provision the fixed synthetic researcher using a password from standard input');

Artisan::command('telenapas:drain-synthetic-whatsapp', function () {
    if (! ClinicalRuleV2::enabled()) {
        $this->error('Synthetic Clinical Rule V2 is required.');

        return 1;
    }
    if (NotificationChannels::whatsappGeneration() === null) {
        $this->info('Outbound WhatsApp is suspended.');

        return 0;
    }
    $count = app(SyntheticWhatsAppOutbox::class)->drain(app(MockWhatsAppProvider::class));
    $this->info("Processed {$count} synthetic outbox entries.");
})->purpose('Run one pass of the synthetic WhatsApp mock outbox');

Artisan::command('telenapas:drain-synthetic-notifications', function (SyntheticAlertNotifications $notifications) {
    $count = $notifications->drainEmail();
    $this->info("Processed {$count} synthetic email deliveries.");
})->purpose('Process the configured Synthetic UAT email outbox');

Artisan::command('telenapas:email-config-check', function (SyntheticEmailTransport $transport) {
    $ready = ClinicalRuleV2::enabled() && NotificationChannels::enabled('email')
        && $transport->mode() === 'smtp' && $transport->smtpReady();
    $this->line($ready ? 'Gmail SMTP configuration is ready for an authorized smoke test.' : 'Gmail SMTP configuration is incomplete or disabled.');

    return $ready ? 0 : 1;
})->purpose('Validate configuration without network access or printing secrets');

Artisan::command('telenapas:email-smoke {staff} {--confirm}', function (SyntheticAlertNotifications $notifications) {
    $staff = filter_var($this->argument('staff'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $outcome = $staff === false ? 'NOT_AUTHORIZED' : $notifications->smoke($staff, (bool) $this->option('confirm'));
    $this->line($outcome);

    return $outcome === 'ACCEPTED' ? 0 : 1;
})->purpose('Send a test email only to a configured verified Synthetic UAT staff member');

Artisan::command('telenapas:email-inspect {delivery}', function (SyntheticAlertNotifications $notifications) {
    $record = $notifications->inspect((int) $this->argument('delivery'));
    $this->line($record ? json_encode($record, JSON_THROW_ON_ERROR) : 'Delivery not available.');

    return $record ? 0 : 1;
})->purpose('Inspect redacted email delivery status as a trusted console operator');

Artisan::command('telenapas:email-retry {delivery} {--accept-duplicate-risk}', function (SyntheticAlertNotifications $notifications) {
    $queued = $notifications->retry((int) $this->argument('delivery'), (bool) $this->option('accept-duplicate-risk'));
    $this->line($queued ? 'Email retry queued.' : 'Delivery cannot be retried.');

    return $queued ? 0 : 1;
})->purpose('Requeue a failed delivery or an explicitly reviewed uncertain delivery');

Artisan::command('telenapas:final-content-hash {path}', function () {
    $payload = json_decode(file_get_contents($this->argument('path')), true, flags: JSON_THROW_ON_ERROR);
    $this->line(ResearchFinal::digest($payload));
})->purpose('Hash an authorized final publication payload without printing or importing it');

Artisan::command('telenapas:final-init-roles', function () {
    if (! ResearchFinal::enabled() || config('research_final.collection') || DB::table('responden')->exists()) {
        $this->error('Use the pinned and empty Research Final database with collection disabled.');

        return 1;
    }

    foreach (ResearchRoleCode::cases() as $role) {
        ResearchRole::firstOrCreate(['kode' => $role->value]);
    }
    $this->info('Research role catalog initialized.');
})->purpose('Initialize only the approved project role catalog');

Artisan::command('telenapas:final-verify-clean {--ready} {--authorize}', function (EducationCatalog $education) {
    if (! ResearchFinal::enabled() || config('research_final.collection')) {
        $this->error('Verification requires the pinned Research Final database with collection disabled.');

        return 1;
    }
    $masters = ['migrations', 'pengguna', 'user_roles', 'role_assignments', 'pengaturan', 'symptom_options',
        'instrument_publications', 'education_topics', 'education_revisions', 'education_references',
        'audit_log', 'auth_rate_limits', 'auth_rate_limit_locks'];
    $tables = DB::table('information_schema.tables')->where('table_schema', ResearchFinal::DATABASE)
        ->where('table_type', 'BASE TABLE')->pluck('TABLE_NAME');
    $unexpected = $tables->reject(fn ($table) => in_array($table, $masters, true))
        ->filter(fn ($table) => DB::table($table)->exists())->values();
    if ($unexpected->isNotEmpty()) {
        $this->error('Expected empty tables contain records: '.$unexpected->implode(', '));

        return 1;
    }
    if ($this->option('authorize') && ! $this->option('ready')) {
        $this->error('Specify --ready together with --authorize.');

        return 1;
    }
    if ($this->option('ready')) {
        $daily = app(DailyInstrument::class)->current();
        $topics = $education->selected(true)->get();
        if (! $daily || ! ResearchFinal::approvedHealthItues() || $topics->count() !== 2) {
            $this->error('An authorized current Daily Assessment, Health-ITUES and two published education topics are required.');

            return 1;
        }
        foreach ($topics as $topic) {
            $content = (array) $topic + ['references' => $education->references($topic->id)];
            if (! in_array($topic->topic_code, ['EDU-01', 'EDU-02'], true)
                || ! ResearchFinal::allows($topic->topic_code, $education->publicationPayload($content, $topic->topic_code))) {
                $this->error('Published education does not match authorized content.');

                return 1;
            }
        }
    }
    if ($this->option('authorize')) {
        AuditLog::create(['actor_id' => null, 'aksi' => ResearchFinal::ATTESTATION, 'entity_type' => 'research_final',
            'entity_id' => ResearchFinal::attestationId(), 'terjadi_pada' => now(), 'metadata_redacted' => ['outcome_code' => 'CONSOLE_OPERATOR']]);
    }
    $this->info('Zero participant transactions verified.');
})->purpose('Check the isolated Research Final database before handover');
