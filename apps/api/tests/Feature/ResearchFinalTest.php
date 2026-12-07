<?php

namespace Tests\Feature;

use App\Assessment\DailyCalendar;
use App\Assessment\DailyInstrument;
use App\Assessment\ResearchFinal;
use App\Models\Participant;
use App\Models\ParticipantAssignment;
use App\Models\PatientCredential;
use App\Models\ResearchRole;
use App\Models\StaffUser;
use App\Notifications\StaffDestinations;
use App\Notifications\SyntheticAlertEmail;
use App\Notifications\SyntheticAlertNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Tests\TestCase;

final class ResearchFinalTest extends TestCase
{
    private function assertNurseWorkspace(StaffUser $nurse, StaffUser $researcher): void
    {
        $access = '/api/v1/research/access';
        $monitor = '/api/v1/research/synthetic-monitoring';
        $staffWith = function (string $role): StaffUser {
            $staff = StaffUser::factory()->create();
            $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => $role]));

            return $staff;
        };
        $call = function ($actor, string $method, string $path, array $body = []) {
            Auth::forgetGuards();

            return $this->json($method, $path, $body, [
                'Authorization' => 'Bearer '.$actor->createToken('nurse-workspace-fixture', ['api'], now()->addHour())->plainTextToken,
                'X-TeleNapas-Mode' => 'research-final',
            ]);
        };
        $call($staffWith('ADMIN_IT'), 'GET', $access)->assertOk()
            ->assertJsonPath('data.staff_directory_only', true)->assertJsonPath('data.can_manage_enrollment', false);
        $call($researcher, 'GET', $access)->assertOk()->assertJsonPath('data.can_manage_enrollment', true);
        $backup = $staffWith('PERAWAT_CADANGAN');
        $backup->update(['password_hash' => 'disposable-nurse-fixture-password']);
        Auth::forgetGuards();
        $loginToken = $this->postJson('/api/v1/auth/staff/login', [
            'email' => $backup->email, 'password' => 'disposable-nurse-fixture-password',
        ])->assertOk()->json('access_token');
        $loginHeaders = ['Authorization' => 'Bearer '.$loginToken];
        Auth::forgetGuards();
        $this->getJson($access, $loginHeaders)->assertOk()->assertJsonPath('data.monitoring_only', true);
        Auth::forgetGuards();
        $this->postJson('/api/v1/auth/logout', [], $loginHeaders)->assertOk();
        Auth::forgetGuards();
        $this->getJson($access, $loginHeaders)->assertUnauthorized();

        foreach ([$nurse, $backup] as $actor) {
            $call($actor, 'GET', $access)->assertOk()->assertExactJson(['data' => [
                'can_manage_enrollment' => false, 'staff_directory_only' => false,
                'monitoring_only' => true, 'research_final_enabled' => true,
            ]]);
        }
        $call($backup, 'GET', $monitor)->assertOk()
            ->assertJsonPath('has_assignments', false)->assertJsonCount(0, 'data');

        $assessor = $staffWith('PENILAI_HASIL');
        $assessor->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PERAWAT_PEMANTAU']));
        $call($assessor, 'GET', $access)->assertForbidden();
        $call($assessor, 'GET', $monitor)->assertForbidden();

        $assigned = Participant::where('kode', 'P001')->firstOrFail();
        $other = Participant::where('kode', 'EFUSI-01')->firstOrFail();
        $case = DB::table('synthetic_monitoring_cases')->where('participant_id', $assigned->id)->value('id');
        $otherCase = DB::table('synthetic_monitoring_cases')->where('participant_id', $other->id)->value('id');
        ParticipantAssignment::factory()->create([
            'responden_id' => $other->id, 'pengguna_id' => $nurse->id, 'jenis' => 'CADANGAN',
            'mulai_pada' => now()->subHour(), 'berakhir_pada' => now()->addHour(),
        ]);
        $backupAssignment = ParticipantAssignment::factory()->create([
            'responden_id' => $other->id, 'pengguna_id' => $backup->id, 'jenis' => 'CADANGAN',
            'mulai_pada' => now()->subHour(), 'berakhir_pada' => now()->addHour(),
        ]);
        $call($backup, 'GET', $monitor)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $otherCase);
        $dashboard = $call($nurse, 'GET', $monitor)->assertOk()->assertJsonPath('research_final', true)
            ->assertJsonMissingPath('synthetic_uat')->assertJsonPath('has_assignments', true)
            ->assertJsonPath('v2_counts', ['HIJAU' => 0, 'KUNING' => 1, 'MERAH' => 1])
            ->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.email_deliveries');
        $this->assertEqualsCanonicalizing(['P001', 'A/2026/001'], array_column($dashboard->json('data'), 'participant_code'));

        $call(PatientCredential::findOrFail($assigned->id), 'GET', $access)->assertForbidden();
        $call($nurse, 'GET', '/api/v1/participants/'.$other->id.'/classifications')->assertForbidden();
        foreach ([
            ['POST', '/research/participants'], ['PATCH', '/research/participants/'.$assigned->id],
            ['POST', '/participants/'.$assigned->id.'/credentials'], ['DELETE', '/participants/'.$assigned->id.'/credentials'],
            ['POST', '/research/daily-instruments/publish'], ['PUT', '/research/education/EDU-01'],
            ['GET', '/research/synthetic-data/exports/participants'], ['POST', '/research/synthetic-monitoring/missed'],
        ] as [$method, $path]) {
            $call($nurse, $method, '/api/v1'.$path)->assertForbidden();
        }
        $due = ['due_at' => now()->utc()->addHour()->format('Y-m-d\TH:i:s.v\Z')];
        foreach (['contact' => [], 'repeat-schedule' => $due, 'follow-up' => ['expected_step' => 0]] as $action => $body) {
            $call($nurse, 'POST', "$monitor/$otherCase/$action", $body)->assertNotFound();
        }
        $call($nurse, 'POST', "$monitor/$case/contact")->assertCreated();
        $call($nurse, 'POST', "$monitor/$case/repeat-schedule", $due)->assertCreated();
        $call($nurse, 'POST', "$monitor/$case/follow-up", ['expected_step' => 0])->assertOk();
        $call($nurse, 'POST', "$monitor/$case/follow-up", ['expected_step' => 0])->assertConflict();
        foreach (['contacted_at', 'due_at', 'follow_up'] as $action) {
            $this->assertDatabaseHas('audit_log', ['aksi' => 'synthetic_monitoring.'.$action, 'entity_id' => $case]);
        }
        $backupAssignment->update(['berakhir_pada' => now()]);
        $call($backup, 'GET', $monitor)->assertOk()->assertJsonPath('has_assignments', false)->assertJsonCount(0, 'data');
        $call($backup, 'POST', "$monitor/$otherCase/contact")->assertNotFound();

        $inactive = $staffWith('PERAWAT_PEMANTAU');
        $inactive->update(['status' => 'NONAKTIF']);
        $call($inactive, 'GET', $access)->assertUnauthorized();
        config(['research_final.collection' => false]);
        $call($nurse, 'GET', $monitor)->assertNotFound();
        $call($nurse, 'POST', "$monitor/$case/contact")->assertNotFound();
        config(['research_final.collection' => true]);
    }

    public function test_final_header_does_not_switch_another_environment(): void
    {
        $this->getJson('/api/v1/research-final/profile', ['X-TeleNapas-Mode' => 'research-final'])->assertStatus(503);
        $this->getJson('/api/v1/research-final/profile')->assertStatus(ResearchFinal::configured() ? 503 : 404);
    }

    public function test_master_data_requires_exact_content_and_a_non_test_reference(): void
    {
        $decode = fn ($name) => json_decode(file_get_contents(resource_path('instruments/'.$name)), true, flags: JSON_THROW_ON_ERROR);
        $health = $decode('health-itues-v1.0.json') + $decode('health-itues-response-v1.json');
        $this->assertCount(20, array_merge(...array_column($health['subscales'], 'items')));
        $this->assertSame('145946981b1c3f62dcf4c48d0b5f264ecf186e940ce906c18331d1a4c9c38508',
            hash('sha256', json_encode($health, JSON_THROW_ON_ERROR)));
        $questions = array_map(fn ($number) => ['code' => sprintf('Q%02d', $number), 'required' => false], range(1, 8));
        $this->assertTrue(ResearchFinal::acceptsDaily($questions));
        $this->assertFalse(ResearchFinal::acceptsDaily(array_reverse($questions)));
        $questions[3]['required'] = true;
        $this->assertFalse(ResearchFinal::acceptsDaily($questions));
        $payload = ['approval_reference' => 'FR-UNIT-FIXTURE', 'questions' => [['label' => 'A'], ['label' => 'B']]];
        config(['research_final.approved' => ['daily' => ResearchFinal::digest($payload)]]);
        $this->assertTrue(ResearchFinal::allows('daily', array_reverse($payload, true)));
        $this->assertFalse(ResearchFinal::allows('daily', array_replace($payload, ['questions' => array_reverse($payload['questions'])])));
        $payload['approval_reference'] = 'SYNTHETIC-UAT-TECHNICAL-ONLY';
        config(['research_final.approved' => ['daily' => ResearchFinal::digest($payload)]]);
        $this->assertFalse(ResearchFinal::allows('daily', $payload));
    }

    public function test_final_database_guard_and_free_text_credentials(): void
    {
        if (! getenv('TELENAPAS_FINAL_DISPOSABLE_TESTS')) {
            $this->markTestSkipped('Requires the separate disposable Research Final MySQL instance.');
        }
        $this->assertSame(ResearchFinal::DATABASE, DB::connection()->getDatabaseName());
        $this->assertSame(0, DB::table('responden')->count());
        DB::beginTransaction();
        try {
            app()->instance('env', 'research-final');
            $this->travelTo(CarbonImmutable::parse('2026-12-07 07:50:00', 'Asia/Jakarta'));
            $proof = ['version' => '1.0', 'approval_reference' => 'FR-UNIT-FIXTURE',
                'definition_sha256' => hash_file('sha256', resource_path('instruments/health-itues-v1.0.json')),
                'contract_sha256' => hash_file('sha256', resource_path('instruments/health-itues-response-v1.json'))];
            $daily = ['version' => 'FR-FIXTURE-V1', 'approval_reference' => $proof['approval_reference'],
                'effective_at' => now()->addMinute()->format('Y-m-d\TH:i:s.v\Z'), 'expires_at' => now()->addMonth()->format('Y-m-d\TH:i:s.v\Z'),
                'schedule' => ['timezone' => 'Asia/Jakarta', 'first_day' => 1, 'last_day' => 30, 'late_policy' => 'same_day_only'],
                'questions' => array_map(fn ($number) => ['code' => sprintf('Q%02d', $number), 'label' => 'Fixture '.$number,
                    'required' => false, 'options' => [['value' => 'NO', 'label' => 'Tidak']]], range(1, 8)),
            ];
            $education = ['title' => 'Fixture', 'description' => 'Konten fixture', 'display_order' => 1,
                'references' => [['type' => 'ARTICLE', 'label' => 'Fixture', 'url' => 'https://example.org/fixture', 'canonical_url' => null]],
                'approval_reference' => $proof['approval_reference']];
            config(['app.debug' => false, 'research_final.enabled' => true, 'research_final.collection' => true,
                'research_final.health_itues_reference' => 'FR-UNIT-FIXTURE',
                'research_final.approved' => ['health-itues' => ResearchFinal::digest($proof),
                    'daily' => ResearchFinal::digest($daily),
                    'EDU-01' => ResearchFinal::digest($education + ['code' => 'EDU-01']),
                    'EDU-02' => ResearchFinal::digest($education + ['code' => 'EDU-02'])]]);
            $headers = ['X-TeleNapas-Mode' => 'research-final'];
            $this->getJson('/api/v1/research-final/profile', $headers)->assertStatus(503);
            config(['research_final.mysql_uuid' => DB::selectOne('SELECT @@server_uuid AS id')->id]);
            $this->getJson('/api/v1/research-final/profile', $headers)->assertNotFound();
            config(['research_final.collection' => false]);
            $this->artisan('telenapas:final-verify-clean', ['--ready' => true])->assertFailed();
            $staff = StaffUser::factory()->create();
            $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
            $token = $staff->createToken('final-fixture', ['api'], now()->addHour());
            $bearer = ['Authorization' => 'Bearer '.$token->plainTextToken];
            $body = $daily + ['confirm_publication' => true, 'expected_current_version' => null];
            $this->postJson('/api/v1/research/daily-instruments/publish', array_replace($body, ['version' => 'FR-ALTERED']), $bearer)->assertForbidden();
            $this->postJson('/api/v1/research/daily-instruments/publish', $body, $bearer)->assertCreated();
            foreach (['EDU-01', 'EDU-02'] as $code) {
                $this->postJson('/api/v1/research/education', array_diff_key($education, ['approval_reference' => true]) + ['code' => $code], $bearer)->assertCreated();
                $this->postJson('/api/v1/research/education/'.$code.'/publish', [
                    'expected_version' => 1, 'confirm' => true, 'approval_reference' => $education['approval_reference'],
                ], $bearer)->assertSuccessful();
            }
            $token->accessToken->delete();
            Auth::forgetGuards();
            $this->travel(2)->minutes();
            $this->assertSame('FR-FIXTURE-V1', app(DailyInstrument::class)->current()?->versi);
            $this->artisan('telenapas:final-verify-clean', ['--ready' => true, '--authorize' => true])->assertSuccessful();
            config(['research_final.collection' => true]);
            $this->getJson('/api/v1/research-final/profile', $headers)->assertOk()->assertJsonPath('profile', 'TELENAPAS_RESEARCH_FINAL');
            $this->getJson('/api/v1/synthetic-uat/profile')->assertNotFound();
            $this->getJson('/api/v1/research-pilot/profile', ['X-TeleNapas-Mode' => 'research-pilot'])->assertStatus(503);

            config(['health_itues.collection_enabled' => false, 'telenapas_notifications.in_app' => true,
                'telenapas_notifications.email' => true, 'telenapas_notifications.email_mode' => 'smtp',
                'telenapas_notifications.smtp_enabled' => true,
                'mail.mailers.telenapas_gmail.username' => 'sender@example.org',
                'mail.mailers.telenapas_gmail.password' => str_repeat('x', 16)]);
            $nurse = StaffUser::factory()->create();
            $nurse->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PERAWAT_PEMANTAU']));
            $researchInbox = 'research-fixture@example.org';
            $nurseInbox = 'nurse-fixture@example.org';
            foreach ([[$staff, $researchInbox], [$nurse, $nurseInbox]] as [$employee, $address]) {
                DB::table('staff_notification_emails')->insert([
                    'staff_id' => $employee->id, 'notification_email' => Crypt::encryptString($address),
                    'destination_key' => StaffDestinations::digest($address), 'is_active' => true, 'verified_at' => now(),
                    'verified_by' => $staff->id, 'created_by' => $staff->id, 'updated_by' => $staff->id,
                ]);
            }
            foreach ([
                ['001', 0, 'HIJAU'], ['R-001', 39, 'HIJAU'], ['P001', 40, 'KUNING'],
                ['EFUSI-01', 69, 'KUNING'], ['A/2026/001', 70, 'MERAH'], ['Responden 01', 100, 'MERAH'],
            ] as [$code, $vas, $expectedLevel]) {
                Sanctum::actingAs($staff, ['api']);
                $payload = ['kode' => $code, 'kelompok' => 'INTERVENSI', 'tanggal_pulang' => now('Asia/Jakarta')->subDay()->toDateString(),
                    'tanggal_consent' => now('Asia/Jakarta')->subDay()->toDateString(), 'versi_consent' => 'FR-FIXTURE', 'vas_baseline_mm' => 40];
                $person = $this->postJson('/api/v1/research/participants', $payload)->assertCreated()
                    ->assertJsonPath('data.kode', $code)->json('data.id');
                $this->postJson('/api/v1/research/participants', $payload)->assertUnprocessable();
                if (in_array($code, ['P001', 'A/2026/001'], true)) {
                    ParticipantAssignment::factory()->create(['responden_id' => $person, 'pengguna_id' => $nurse->id,
                        'jenis' => 'PEMANTAU', 'mulai_pada' => now()->utc()->subHour()]);
                }
                PatientCredential::factory()->create(['responden_id' => $person, 'pin_hash' => '123456']);
                Auth::forgetGuards();
                $access = $this->postJson('/api/v1/auth/patient/login', ['code' => $code, 'pin' => '123456'], $headers)->assertOk()->json('access_token');
                Auth::forgetGuards();
                $patientHeaders = $headers + ['Authorization' => 'Bearer '.$access];
                $this->getJson('/api/v1/patient/assessments/status', $patientHeaders)->assertOk()
                    ->assertJsonPath('data.study_day', 1)->assertJsonCount(8, 'data.questionnaire.questions')
                    ->assertJsonPath('data.questionnaire.questions.3.code', 'Q04');
                $entry = ['submission_id' => (string) Str::uuid(), 'version' => $daily['version'], 'date_wib' => DailyCalendar::today(),
                    'calendar_policy' => DailyCalendar::DISCHARGE, 'study_day' => 1, 'vas_mm' => $vas, 'filled_by' => 'KELUARGA',
                    'device_created_at' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'), 'answers' => []];
                $this->postJson('/api/v1/patient/assessments', $entry, $patientHeaders)->assertCreated()
                    ->assertJsonPath('data.clinical_result.level', $expectedLevel)
                    ->assertJsonPath('data.clinical_result.research_final', true)->assertJsonMissingPath('data.clinical_result.synthetic_uat');
                $this->postJson('/api/v1/patient/assessments', $entry, $patientHeaders)->assertOk()->assertJsonPath('replayed', true);
                Auth::forgetGuards();
            }
            $staged = DB::table('synthetic_notification_deliveries as d')->join('synthetic_monitoring_cases as c', 'c.id', '=', 'd.case_id');
            $this->assertSame(0, (clone $staged)->where('c.level', 'HIJAU')->count());
            $this->assertSame(3, (clone $staged)->where('c.level', 'KUNING')->count());
            $this->assertSame(3, (clone $staged)->where('c.level', 'MERAH')->count());
            $this->assertSame(2, (clone $staged)->where('d.staff_id', $nurse->id)->count());

            $mailer = Mockery::mock();
            $researchMail = Mockery::mock();
            $nurseMail = Mockery::mock();
            Mail::shouldReceive('mailer')->with('telenapas_gmail')->times(7)->andReturn($mailer);
            $pending = fn () => DB::table('synthetic_notification_deliveries')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
            $beforePause = $pending();
            $worker = app(SyntheticAlertNotifications::class);
            config(['telenapas_notifications.smtp_enabled' => false]);
            $this->assertSame(0, $worker->drainEmail());
            Mail::shouldNotHaveReceived('mailer');
            $this->assertSame($beforePause, $pending());
            config(['telenapas_notifications.smtp_enabled' => true]);
            $mailer->shouldReceive('to')->with($researchInbox)->times(5)->andReturn($researchMail);
            $mailer->shouldReceive('to')->with($nurseInbox)->twice()->andReturn($nurseMail);
            $researchMail->shouldReceive('send')->once()->andThrow(new UnexpectedResponseException('Fixture temporary refusal', 451));
            $researchMessages = [];
            $nurseMessages = [];
            $researchMail->shouldReceive('send')->times(4)->andReturnUsing(function (SyntheticAlertEmail $message) use (&$researchMessages): SentMessage {
                $researchMessages[] = $message->build();

                return Mockery::mock(SentMessage::class);
            });
            $nurseMail->shouldReceive('send')->twice()->andReturnUsing(function (SyntheticAlertEmail $message) use (&$nurseMessages): SentMessage {
                $nurseMessages[] = $message->build();

                return Mockery::mock(SentMessage::class);
            });
            $this->assertSame(6, $worker->drainEmail());
            $this->assertDatabaseHas('synthetic_notification_deliveries', ['status' => 'PENDING', 'failure_code' => 'TEMPORARY_REFUSAL', 'attempts' => 1]);
            $this->assertSame(0, $worker->drainEmail());
            $this->travel(30)->seconds();
            $this->assertSame(1, $worker->drainEmail());
            $this->assertSame(0, $worker->drainEmail());
            $this->assertSame(6, DB::table('synthetic_notification_deliveries')->where('status', 'ACCEPTED')->count());
            $html = new \ReflectionProperty(SyntheticAlertEmail::class, 'html');
            foreach ($researchMessages as $message) {
                $this->assertStringContainsString('buka dashboard', strtolower($html->getValue($message)));
            }
            foreach ($nurseMessages as $message) {
                $body = strtolower($html->getValue($message));
                $this->assertStringContainsString('hubungi peneliti penanggung jawab melalui kanal koordinasi resmi', $body);
                $this->assertStringNotContainsString('dashboard', $body);
            }
            $subjects = array_map(fn (SyntheticAlertEmail $message) => $message->subject, [...$researchMessages, ...$nurseMessages]);
            $this->assertCount(3, array_filter($subjects, fn ($s) => str_contains($s, 'kuning')));
            $this->assertCount(3, array_filter($subjects, fn ($s) => str_contains($s, 'merah')));
            $this->assertStringNotContainsString('UAT', implode(' ', $subjects));

            $this->assertNurseWorkspace($nurse, $staff);
            Sanctum::actingAs($staff, ['api']);
            $this->getJson('/api/v1/research/synthetic-monitoring')->assertOk()->assertJsonCount(6, 'data')
                ->assertJsonPath('research_final', true)->assertJsonMissingPath('synthetic_uat');
            $this->getJson('/api/v1/research/synthetic-data/health-itues-preview')->assertNotFound();
            $this->getJson('/api/v1/research/synthetic-whatsapp/recipients')->assertNotFound();
            $outcome = $this->postJson('/api/v1/research/synthetic-data/participant-discharge', ['participant_code' => 'A/2026/001']);
            $outcome->assertOk()->assertJsonPath('data.participant_code', 'A/2026/001');
            $this->getJson('/api/v1/research/synthetic-data/exports/participants')->assertOk();
            $day30 = Participant::factory()->create(['kode' => 'Kuesioner 01', 'versi_consent' => 'FR-FIXTURE',
                'tanggal_pulang' => now('Asia/Jakarta')->subDays(30)->toDateString()]);
            $credential = PatientCredential::factory()->create(['responden_id' => $day30->id]);
            Auth::forgetGuards();
            $finalBearer = ['Authorization' => 'Bearer '.$credential->createToken('final-fixture', ['api'], now()->addHour())->plainTextToken];
            $endpoint = '/api/v1/patient/synthetic-communication/inbox';
            $inboxHeaders = $headers + $finalBearer;
            $inbox = $this->postJson($endpoint, [], $inboxHeaders)->assertOk()
                ->assertJsonPath('research_final', true)->assertJsonMissingPath('synthetic_uat')
                ->assertJsonCount(0, 'data');
            $planned = collect($inbox->json('schedule'))->firstWhere('kind', 'HEALTH_ITUES');
            $this->assertNotNull($planned);
            $this->assertSame('2026-12-07T01:00:00.000000Z', $planned['due_at']);
            $this->postJson($endpoint, [], $inboxHeaders)->assertJsonFragment($planned);
            $this->travelTo(CarbonImmutable::parse('2026-12-07 08:00:00', 'Asia/Jakarta'));
            $this->postJson($endpoint, [], $inboxHeaders)->assertOk()->assertJsonPath('schedule', []);
            $delivered = $this->postJson($endpoint, [], $inboxHeaders)->assertOk()->json('data');
            $items = collect($delivered)->where('kind', 'HEALTH_ITUES')->values();
            $this->assertCount(1, $items);
            $this->assertSame($planned['id'], $items[0]['id']);
            $this->assertSame('IN_APP_AVAILABLE', $items[0]['delivery_status']);
            $this->postJson($endpoint.'/'.$planned['id'].'/read', [], $inboxHeaders)->assertOk()
                ->assertJsonPath('research_final', true)->assertJsonMissingPath('synthetic_uat');
            $health = $this->getJson('/api/v1/patient/health-itues/status', $headers + $finalBearer)->assertOk()
                ->assertJsonPath('data.study_day', 30)->assertJsonPath('data.can_submit', true);
            $this->postJson('/api/v1/patient/health-itues/responses', [
                'submission_id' => $health->json('data.submission_id'), 'version' => '1.0',
                'contract_version' => $health->json('data.instrument.contract_version'), 'answers' => ['S01' => 5, 'S02' => null],
            ], $headers + $finalBearer)->assertCreated()->assertJsonPath('data.answers', ['S01' => 5]);
            $this->postJson($endpoint, [], $inboxHeaders)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('schedule', []);
            $late = Participant::factory()->create(['kode' => 'Kuesioner terlambat', 'versi_consent' => 'FR-FIXTURE',
                'tanggal_pulang' => now('Asia/Jakarta')->subDays(31)->toDateString()]);
            $lateCredential = PatientCredential::factory()->create(['responden_id' => $late->id]);
            Auth::forgetGuards();
            $lateToken = $lateCredential->createToken('final-fixture', ['api'], now()->addHour())->plainTextToken;
            $this->postJson($endpoint, [], $headers + ['Authorization' => 'Bearer '.$lateToken])->assertOk()
                ->assertJsonCount(0, 'data')->assertJsonPath('schedule', []);
            Auth::forgetGuards();
            $this->getJson('/api/v1/patient/assessments/status', $finalBearer)->assertForbidden();
            config(['research_final.collection' => false]);
            $this->postJson($endpoint, [], $inboxHeaders)->assertForbidden();
            $this->getJson('/api/v1/patient/assessments/status', $headers + $finalBearer)->assertForbidden();
            config(['research_final.collection' => true]);
            Auth::forgetGuards();
            $synthetic = Participant::factory()->create(['kode' => 'SYN-UAT-REJECT', 'versi_consent' => 'SYNTHETIC-UAT']);
            PatientCredential::factory()->create(['responden_id' => $synthetic->id, 'pin_hash' => '123456']);
            $this->postJson('/api/v1/auth/patient/login', ['code' => $synthetic->kode, 'pin' => '123456'], $headers)->assertUnauthorized();
        } finally {
            DB::rollBack();
        }
    }
}
