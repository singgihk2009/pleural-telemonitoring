<?php

namespace Tests\Feature;

use App\Assessment\DailyCalendar;
use App\Auth\SecurityAudit;
use App\Models\AuditLog;
use App\Models\DailyEntry;
use App\Models\IdentifiedAccessGrant;
use App\Models\Participant;
use App\Models\ParticipantAssignment;
use App\Models\PatientCredential;
use App\Models\ResearchRole;
use App\Models\StaffUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SyntheticDailyInstrument;
use Tests\TestCase;

class DailyAssessmentTest extends TestCase
{
    private bool $transaction = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Daily assessment requires disposable MySQL.');
        }
        if (! preg_match('/^[a-z0-9_]+_test$/', DB::connection()->getDatabaseName())) {
            throw new \RuntimeException('Use a disposable _test schema.');
        }
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        DB::beginTransaction();
        $this->transaction = true;
        $this->travelTo(now()->setDate(2026, 11, 7)->setTime(5, 0));
        config(['research_auth.blinded_assessment' => true]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        if ($this->transaction) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function patient(): PatientCredential
    {
        return PatientCredential::factory()->create(['responden_id' => Participant::factory()->create(['tanggal_pulang' => '2026-11-06', 'tanggal_tindakan' => '2026-11-06'])->id]);
    }

    private function token($actor): string
    {
        return $actor->createToken('synthetic-assessment', ['api'], now()->addHour())->plainTextToken;
    }

    private function api(?string $token, string $method, string $path = '/patient/assessments', array $body = [])
    {
        Auth::forgetGuards();

        return $this->json($method, '/api/v1'.$path, $body, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    private function body($setting): array
    {
        return ['submission_id' => (string) Str::uuid(), 'version' => $setting->versi, 'date_wib' => '2026-11-07', 'calendar_policy' => 'discharge_v1', 'study_day' => 1, 'vas_mm' => 0,
            'filled_by' => 'PASIEN', 'device_created_at' => '2026-11-07T04:55:00.123Z',
            'answers' => [['code' => 'SYNTHETIC_ITEM', 'option_id' => $setting->nilai_json['questions'][0]['options'][0]['id']]]];
    }

    public function test_discharge_day_is_authoritative_at_wib_midnight_and_preserves_procedure_history(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $participant = Participant::factory()->create(['tanggal_pulang' => '2026-11-06', 'tanggal_tindakan' => '2026-11-04']);
        $patient = PatientCredential::factory()->create(['responden_id' => $participant->id]);
        $legacyBody = array_diff_key($this->body($setting), array_flip(['calendar_policy', 'study_day']));
        $legacyBody['date_wib'] = '2026-11-06';
        $legacy = DailyEntry::factory()->create([
            'id' => $legacyBody['submission_id'], 'responden_id' => $participant->id,
            'tanggal_tindakan' => '2026-11-04', 'tanggal_wib' => '2026-11-06',
            'assessment_setting_id' => $setting->id,
            'dibuat_di_perangkat_pada' => CarbonImmutable::parse($legacyBody['device_created_at'])->utc(),
            'submission_fingerprint' => hash('sha256', json_encode([
                $legacyBody['submission_id'], $legacyBody['version'], $legacyBody['date_wib'],
                $legacyBody['vas_mm'], $legacyBody['filled_by'], $legacyBody['device_created_at'],
                [['SYNTHETIC_ITEM', $legacyBody['answers'][0]['option_id']]],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $legacy->symptoms()->create([
            'symptom_option_id' => $legacyBody['answers'][0]['option_id'],
            'kode_gejala' => 'SYNTHETIC_ITEM', 'jawaban' => 'SYNTHETIC_A',
        ]);
        $original = $legacy->fresh()->getRawOriginal();
        $status = '/patient/assessments/status';

        $this->travelTo(CarbonImmutable::parse('2026-11-06 16:59:59 UTC'));
        $token = $this->token($patient);
        $this->api($token, 'GET', $status)->assertOk()->assertJsonPath('data.date_wib', '2026-11-06')
            ->assertJsonPath('data.study_day', 0)->assertJsonPath('data.can_submit', false)
            ->assertJsonPath('data.submitted.study_day', 2)->assertJsonPath('data.submitted.calendar_policy', 'procedure_v1');
        $this->travelTo(CarbonImmutable::parse('2026-11-06 17:00:00 UTC'));
        $this->api($token, 'GET', $status)->assertOk()->assertJsonPath('data.date_wib', '2026-11-07')
            ->assertJsonPath('data.study_day', 1)->assertJsonPath('data.can_submit', true)->assertJsonPath('data.calendar_policy', 'discharge_v1');
        $body = $this->body($setting);
        $this->api($token, 'POST', body: array_diff_key($body, array_flip(['calendar_policy', 'study_day'])))->assertConflict();
        $this->api($token, 'POST', body: array_diff_key($body, ['study_day' => true]))
            ->assertUnprocessable()->assertJsonValidationErrors('study_day');
        $this->api($token, 'POST', body: array_diff_key($body, ['calendar_policy' => true]))
            ->assertUnprocessable()->assertJsonValidationErrors('calendar_policy');
        $this->api($token, 'POST', body: array_replace($body, ['study_day' => 3]))->assertConflict();
        $this->api($token, 'POST', body: $body)->assertCreated()->assertJsonPath('data.study_day', 1)
            ->assertJsonPath('data.calendar_policy', 'discharge_v1');
        $this->api($token, 'POST', body: $legacyBody)->assertOk()->assertJsonPath('replayed', true)
            ->assertJsonPath('data.study_day', 2)->assertJsonMissingPath('data.calendar_policy');
        $this->assertDatabaseHas('entri_harian', ['id' => $body['submission_id'], 'tanggal_tindakan' => null, 'hari_ke' => 1]);
        $this->assertSame($original, $legacy->fresh()->getRawOriginal());

        $staffToken = $this->token($setting->approver);
        $this->api($staffToken, 'GET', '/participants/'.$participant->id.'/assessments')
            ->assertOk()->assertJsonPath('data.0.study_day', 1)->assertJsonPath('data.0.calendar_policy', 'discharge_v1')
            ->assertJsonPath('data.1.study_day', 2)->assertJsonPath('data.1.calendar_policy', 'procedure_v1');
        $this->api($staffToken, 'GET', '/research/participants/'.$participant->id)
            ->assertOk()->assertJsonPath('data.tanggal_tindakan', '2026-11-04')->assertJsonPath('data.procedure_date_locked', true);
        $this->api($staffToken, 'PATCH', '/research/participants/'.$participant->id, [
            'expected_updated_at' => $participant->fresh()->updated_at->toISOString(),
            'tanggal_tindakan' => '2026-11-05',
        ])->assertUnprocessable()->assertJsonValidationErrors('tanggal_tindakan');

        $this->travelTo(CarbonImmutable::parse('2026-12-06 16:59:59 UTC'));
        $token = $this->token($patient);
        $this->api($token, 'GET', $status)->assertOk()->assertJsonPath('data.study_day', 30)->assertJsonPath('data.can_submit', true);
        $this->travelTo(CarbonImmutable::parse('2026-12-06 17:00:00 UTC'));
        $this->api($token, 'GET', $status)->assertOk()->assertJsonPath('data.study_day', 31)->assertJsonPath('data.can_submit', false);
    }

    public function test_an_unanswered_synthetic_optional_item_stays_absent_in_receipt_and_storage(): void
    {
        $setting = SyntheticDailyInstrument::create(required: false);
        $patient = $this->patient();
        $token = $this->token($patient);
        $body = array_replace($this->body($setting), ['answers' => []]);

        $this->api($token, 'POST', body: $body)->assertCreated()->assertJsonPath('data.answers', []);
        $this->api($token, 'POST', body: $body)->assertOk()->assertJsonPath('data.answers', []);
        $this->assertDatabaseCount('jawaban_gejala', 0);
    }

    public function test_discharge_calendar_handles_missing_dates_without_using_procedure_as_fallback(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $participant = Participant::factory()->create(['tanggal_pulang' => '2026-11-06', 'tanggal_tindakan' => null]);
        $patient = PatientCredential::factory()->create(['responden_id' => $participant->id]);
        $token = $this->token($patient);
        $this->api($token, 'GET', '/patient/assessments/status')->assertOk()->assertJsonPath('data.available', true)
            ->assertJsonPath('data.study_day', 1)->assertJsonPath('data.can_submit', true);
        $this->api($token, 'POST', body: $this->body($setting))->assertCreated();
        // MySQL enrollment requires a discharge date. A missing anchor still fails closed in the calculator.
        $this->assertNull(DailyCalendar::day(null, '2026-11-07'));
    }

    public function test_synthetic_uat_packet_is_isolated_and_uses_the_complete_publication_and_assessment_flow(): void
    {
        $packet = json_decode(file_get_contents(base_path('tests/Fixtures/synthetic-uat-daily.json')), true, flags: JSON_THROW_ON_ERROR);
        $body = $packet['definition'] + [
            'expected_current_version' => null,
            'confirm_publication' => true,
            'approval_reference' => 'SYNTHETIC-UAT-TECHNICAL-ONLY',
            'effective_at' => now()->addMinute()->utc()->format('Y-m-d\TH:i:s.v\Z'),
            'expires_at' => now()->addMinutes(3)->utc()->format('Y-m-d\TH:i:s.v\Z'),
        ];
        $staff = StaffUser::factory()->create();
        $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
        $researcherToken = $this->token($staff);
        $patient = $this->patient();
        $patientToken = $this->token($patient);
        $publish = '/research/daily-instruments/publish';
        $status = '/patient/assessments/status';

        $database = DB::connection();
        $originalName = $database->getDatabaseName();
        $originalEnv = app()->environment();
        $originalFlag = config('assessment.synthetic_uat');
        try {
            config(['assessment.synthetic_uat' => true]);
            app()->instance('env', 'production');
            $this->api($researcherToken, 'POST', $publish, $body)->assertUnprocessable();
            $this->api($researcherToken, 'POST', $publish, array_replace($body, [
                'version' => 'RENAMED', 'approval_reference' => 'RENAMED',
            ]))->assertUnprocessable();

            app()->instance('env', 'uat');
            $database->setDatabaseName('telenapas_demo');
            $this->api($researcherToken, 'POST', $publish, $body)->assertUnprocessable();

            // Simulate the selected database name in generic CI; the PDO connection stays on its disposable schema.
            $database->setDatabaseName('telenapas_synthetic_uat_test');
            config(['assessment.synthetic_uat' => false]);
            $this->api($researcherToken, 'POST', $publish, $body)->assertUnprocessable();
            config(['assessment.synthetic_uat' => true]);

            $clinical = array_replace($body, [
                'version' => 'ORDINARY_V1', 'approval_reference' => 'ORDINARY_REFERENCE',
                'questions' => [array_replace($body['questions'][0], ['code' => 'ORDINARY_QUESTION'])],
            ]);
            $this->api($researcherToken, 'POST', $publish, $clinical)->assertUnprocessable();
            $this->api($patientToken, 'POST', $publish, $body)->assertForbidden();
            $this->assertDatabaseCount('pengaturan', 0);
            $this->api($researcherToken, 'POST', $publish, $body)->assertCreated()
                ->assertJsonPath('data.approval_reference', $body['approval_reference']);
            $this->api($patientToken, 'GET', $status)->assertOk()->assertJsonPath('data.available', false);

            $this->travel(61)->seconds();
            app()->instance('env', 'production');
            $this->api($patientToken, 'GET', $status)->assertOk()->assertJsonPath('data.available', false);
            app()->instance('env', 'uat');
            $available = $this->api($patientToken, 'GET', $status)->assertOk()
                ->assertJsonPath('data.can_submit', true)->assertJsonPath('data.study_day', 1)
                ->assertJsonPath('data.questionnaire.version', $body['version'])
                ->assertJsonPath('data.questionnaire.questions.0.label', $body['questions'][0]['label']);

            $submission = [
                'submission_id' => (string) Str::uuid(),
                'version' => $body['version'],
                'date_wib' => $available->json('data.date_wib'),
                'calendar_policy' => $available->json('data.calendar_policy'),
                'study_day' => $available->json('data.study_day'),
                'vas_mm' => 0,
                'filled_by' => 'PASIEN',
                'device_created_at' => now()->utc()->format('Y-m-d\TH:i:s.v\Z'),
                'answers' => [[
                    'code' => $body['questions'][0]['code'],
                    'option_id' => $available->json('data.questionnaire.questions.0.options.0.id'),
                ]],
            ];
            $this->api($patientToken, 'POST', body: array_replace($submission, ['answers' => []]))->assertUnprocessable();
            $initial = $this->api($patientToken, 'POST', body: $submission)->assertCreated()->assertJsonPath('data.vas_mm', 0);
            $this->api($patientToken, 'POST', body: $submission)->assertOk()
                ->assertJsonPath('replayed', true)->assertJsonPath('data', $initial->json('data'));
            $this->api($patientToken, 'POST', body: array_replace($submission, ['vas_mm' => 100]))->assertConflict();
            $this->api($researcherToken, 'GET', '/participants/'.$patient->responden_id.'/assessments?type=HARIAN')
                ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $submission['submission_id'])
                ->assertJsonPath('data.0.version', $body['version'])
                ->assertJsonPath('data.0.answers.0.answer_label', $body['questions'][0]['options'][0]['label']);

            $this->travel(120)->seconds();
            $this->api($patientToken, 'GET', $status)->assertOk()->assertJsonPath('data.available', false);
            $this->api($patientToken, 'GET', '/patient/assessments?submission_id='.$submission['submission_id'])
                ->assertOk()->assertJsonPath('meta.total', 1);
            $this->assertSame(1, AuditLog::where('aksi', 'instrument.published')->count());
            $this->assertSame(1, AuditLog::where('aksi', 'assessment.submitted')->count());
            $this->assertDatabaseCount('entri_harian', 1);
            $this->assertDatabaseCount('klasifikasi', 0);
            $this->assertDatabaseCount('peringatan', 0);
            $this->assertDatabaseCount('notification_deliveries', 0);
        } finally {
            $database->setDatabaseName($originalName);
            app()->instance('env', $originalEnv);
            config(['assessment.synthetic_uat' => $originalFlag]);
        }
    }

    public function test_research_history_filters_are_inclusive_scoped_and_use_the_linked_version_labels(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $patient = $this->patient();
        $body = $this->body($setting);
        $this->api($this->token($patient), 'POST', body: $body)->assertCreated();
        $legacy = DailyEntry::factory()->repeat()->create(['responden_id' => $patient->responden_id, 'tanggal_wib' => '2026-11-07']);
        $legacy->symptoms()->create(['symptom_option_id' => $body['answers'][0]['option_id'], 'kode_gejala' => 'SYNTHETIC_ITEM', 'jawaban' => 'SYNTHETIC_A']);
        DailyEntry::factory()->create(['responden_id' => Participant::factory()->create(['tanggal_pulang' => '2026-11-05'])->id]);
        // Today's setting must not change the wording of yesterday's linked immutable version.
        $newDefinition = $setting->nilai_json;
        $newDefinition['questions'][0]['label'] = 'SYNTHETIC DIFFERENT NEW LABEL';
        SyntheticDailyInstrument::create(['berlaku_mulai' => now(), 'nilai_json' => $newDefinition]);
        $token = $this->token($setting->approver);
        $path = '/participants/'.$patient->responden_id.'/assessments';
        $response = $this->api($token, 'GET', $path.'?from=2026-11-07&to=2026-11-07&type=HARIAN')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $body['submission_id'])
            ->assertJsonPath('meta.filters', ['from' => '2026-11-07', 'to' => '2026-11-07', 'type' => 'HARIAN'])
            ->assertJsonPath('data.0.answers.0.question_label', $setting->nilai_json['questions'][0]['label'])
            ->assertJsonPath('data.0.answers.0.answer_label', $setting->nilai_json['questions'][0]['options'][0]['label']);
        $response->assertDontSee('pin_hash')->assertDontSee('submission_fingerprint')->assertDontSee('kontak');
        $this->api($token, 'GET', $path.'?type=ULANG')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.version', null)
            ->assertJsonPath('data.0.answers.0.question_label', null)->assertJsonPath('data.0.answers.0.answer_label', null);
        $this->api($token, 'GET', $path.'?from=2026-11-08')->assertOk()->assertJsonPath('meta.total', 0);
        $this->api($token, 'GET', $path.'?to=2026-11-06')->assertOk()->assertJsonPath('meta.total', 0);
        $this->api($token, 'GET', $path)->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.filters', ['from' => null, 'to' => null, 'type' => null]);
        $this->assertSame(1, AuditLog::where('aksi', 'assessment.submitted')->count());
        $this->assertGreaterThanOrEqual(5, AuditLog::where('aksi', 'privileged.access')->count());
        $this->assertDatabaseCount('klasifikasi', 0);
        $this->assertDatabaseCount('peringatan', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
    }

    public function test_trend_returns_all_thirty_discharge_days_without_mixing_provenance_or_repeats(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $participant = Participant::factory()->create(['tanggal_pulang' => '2026-11-06', 'tanggal_tindakan' => '2026-11-05', 'vas_baseline_mm' => 100]);
        $patient = PatientCredential::factory()->create(['responden_id' => $participant->id]);
        $patientToken = $this->token($patient);
        $staffToken = $this->token($setting->approver);
        $body = $this->body($setting);
        $this->api($patientToken, 'POST', body: $body)->assertCreated();
        foreach (range(2, 30) as $day) {
            DailyEntry::factory()->create(['responden_id' => $participant->id,
                'tanggal_wib' => $participant->tanggal_pulang->addDays($day)->toDateString(), 'vas_mm' => $day]);
        }
        DailyEntry::factory()->create(['responden_id' => $participant->id, 'tanggal_tindakan' => '2026-11-05', 'tanggal_wib' => '2026-11-06']);
        DailyEntry::factory()->repeat()->create(['responden_id' => $participant->id, 'tanggal_wib' => '2026-11-07']);
        DailyEntry::factory()->create();
        $path = '/participants/'.$participant->id.'/assessments';
        $trend = '?view=trend';
        $this->api($patientToken, 'GET')->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.total', 32);
        $this->api($patientToken, 'GET', '/patient/assessments?view=details&page=2')->assertOk()
            ->assertJsonFragment(['answer_label' => $setting->nilai_json['questions'][0]['options'][0]['label']]);
        $response = $this->api($patientToken, 'GET', '/patient/assessments'.$trend)->assertOk()->assertJsonCount(30, 'data')
            ->assertJsonPath('meta', ['calendar_policy' => 'discharge_v1', 'date_wib' => '2026-11-07', 'study_day' => 1, 'vas_baseline_mm' => 100])
            ->assertJsonPath('data.0.id', $body['submission_id'])
            ->assertJsonPath('data.0.answers.0.question_label', $setting->nilai_json['questions'][0]['label'])
            ->assertJsonPath('data.29.study_day', 30)->assertJsonMissingPath('data.0.device_created_at')
            ->assertJsonMissingPath('data.0.answers.0.code');
        $this->assertSame(range(1, 30), array_column($response->json('data'), 'study_day'));
        $this->assertSame(['HARIAN'], array_values(array_unique(array_column($response->json('data'), 'type'))));
        $this->assertSame(['discharge_v1'], array_values(array_unique(array_column($response->json('data'), 'calendar_policy'))));
        $this->api($staffToken, 'GET', $path.$trend)->assertOk()->assertExactJson($response->json());
        $this->assertDatabaseHas('audit_log', ['aksi' => 'privileged.access', 'entity_id' => $participant->id]);
        $this->api($patientToken, 'GET', $path.$trend)->assertForbidden();
        $setting->approver->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENILAI_HASIL']));
        $this->api($staffToken, 'GET', $path.$trend)->assertForbidden();
    }

    public function test_filters_validate_after_authorization_and_do_not_allow_scope_or_role_bypasses(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $patient = $this->patient();
        $path = '/participants/'.$patient->responden_id.'/assessments';
        $token = $this->token($setting->approver);
        foreach (['?from=tomorrow', '?to=2026-02-30', '?from=2026-11-08&to=2026-11-07', '?type=INVENTED'] as $query) {
            $this->api($token, 'GET', $path.$query)->assertUnprocessable();
        }
        foreach (['ADMIN_IT', 'PERAWAT_PEMANTAU', 'PENILAI_HASIL'] as $role) {
            $staff = StaffUser::factory()->create();
            $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => $role]));
            $this->api($this->token($staff), 'GET', $path.'?from=INVALID')->assertForbidden();
        }
        $this->api($this->token($patient), 'GET', $path.'?from=INVALID')->assertForbidden();
        $this->api(null, 'GET', $path.'?from=INVALID')->assertUnauthorized();
        $setting->approver->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENILAI_HASIL']));
        $this->api($this->token($setting->approver), 'GET', $path.'?type=HARIAN')->assertForbidden();
        $this->assertDatabaseCount('entri_harian', 0);
    }

    public function test_filtered_history_keeps_bounded_pagination_and_no_patient_projection_change(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $patient = $this->patient();
        DailyEntry::factory()->repeat()->count(26)->create(['responden_id' => $patient->responden_id]);
        $path = '/participants/'.$patient->responden_id.'/assessments?type=ULANG';
        $token = $this->token($setting->approver);
        $this->api($token, 'GET', $path)->assertOk()->assertJsonCount(25, 'data')->assertJsonPath('meta.total', 26)->assertJsonPath('meta.last_page', 2);
        $this->api($token, 'GET', $path.'&page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.filters', ['from' => null, 'to' => null, 'type' => 'ULANG']);
        $this->api($this->token($patient), 'GET')->assertOk()->assertJsonMissingPath('meta.filters');
        $this->assertDatabaseCount('entri_harian', 26);
    }

    public function test_exact_uuid_history_reconciliation_is_owner_scoped_and_never_enumerates_foreign_entries(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $patient = $this->patient();
        $token = $this->token($patient);
        $body = $this->body($setting);
        $this->api($token, 'POST', body: $body)->assertCreated();
        DailyEntry::factory()->repeat()->create(['responden_id' => $patient->responden_id]);
        $other = $this->patient();
        $foreign = $this->body($setting);
        $this->api($this->token($other), 'POST', body: $foreign)->assertCreated();
        $this->api($token, 'GET', '/patient/assessments?submission_id='.$body['submission_id'])->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $body['submission_id']);
        $this->api($token, 'GET', '/patient/assessments?submission_id='.$foreign['submission_id'])->assertOk()->assertJsonPath('meta.total', 0)->assertJsonPath('data', []);
        $this->api($token, 'GET', '/patient/assessments?submission_id=INVALID')->assertUnprocessable();
    }

    public function test_unapproved_catalog_is_unavailable_and_no_write_is_possible(): void
    {
        $token = $this->token($this->patient());
        $this->api($token, 'GET', '/patient/assessments/status')->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.questionnaire', null)->assertJsonPath('data.can_submit', false);
        $setting = SyntheticDailyInstrument::create(['disetujui_oleh' => null, 'disetujui_pada' => null, 'berlaku_mulai' => null]);
        $this->api($token, 'POST', body: $this->body($setting))->assertConflict();
        $this->assertDatabaseCount('entri_harian', 0);
    }

    public function test_success_replay_conflicting_reuse_and_immutable_history(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $patient = $this->patient();
        $token = $this->token($patient);
        $body = $this->body($setting);
        $this->api($token, 'GET', '/patient/assessments/status')->assertOk()->assertJsonPath('data.can_submit', true)->assertJsonPath('data.study_day', 1)->assertJsonPath('data.questionnaire.version', $setting->versi)->assertDontSee('aturan_skoring');
        $first = $this->api($token, 'POST', body: $body)->assertCreated()->assertJsonPath('replayed', false)->assertJsonPath('data.vas_mm', 0)->assertJsonPath('data.version', $setting->versi);
        $this->api($token, 'POST', body: $body)->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('data', $first->json('data'));
        $this->api($token, 'POST', body: array_replace($body, ['vas_mm' => 1]))->assertConflict();
        $this->api($token, 'POST', body: array_replace($body, ['submission_id' => (string) Str::uuid()]))->assertConflict();
        $this->assertDatabaseCount('entri_harian', 1);
        $this->assertDatabaseCount('jawaban_gejala', 1);
        $this->assertSame(1, AuditLog::where('aksi', 'assessment.submitted')->count());
        $audit = AuditLog::where('aksi', 'assessment.submitted')->first();
        $this->assertSame(['outcome_code' => 'SUCCESS'], $audit->metadata_redacted);
        $this->assertSame('daily_entry', $audit->entity_type);
        $this->assertDatabaseCount('klasifikasi', 0);
        $this->assertDatabaseCount('peringatan', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
        $this->api($token, 'GET', '/patient/assessments/status')->assertJsonPath('data.can_submit', false)->assertJsonPath('data.submitted.id', $body['submission_id']);
        $this->api($token, 'GET')->assertOk()->assertJsonPath('meta.total', 1)->assertDontSee('submission_fingerprint')->assertDontSee('pin_hash');
        try {
            DailyEntry::whereKey($body['submission_id'])->update(['vas_mm' => 1]);
            $this->fail('Immutable trigger missing.');
        } catch (QueryException $e) {
            $this->assertSame('45000', $e->errorInfo[0]);
        }
    }

    public static function invalid(): array
    {
        return ['missing answer' => ['answers', []], 'unknown question' => ['answers', [['code' => 'INVENTED', 'option_id' => 1]]],
            'unknown option' => ['answers', [['code' => 'SYNTHETIC_ITEM', 'option_id' => 1]]],
            'negative VAS' => ['vas_mm', -1], 'high VAS' => ['vas_mm', 101], 'float VAS' => ['vas_mm', 1.5], 'numeric string' => ['vas_mm', '50'],
            'bad author' => ['filled_by', 'STAFF'], 'bad UUID' => ['submission_id', 'NOT-A-UUID'], 'bad timestamp' => ['device_created_at', 'yesterday']];
    }

    #[DataProvider('invalid')]
    public function test_invalid_answers_are_rejected_without_partial_records(string $field, mixed $value): void
    {
        $setting = SyntheticDailyInstrument::create();
        $token = $this->token($this->patient());
        $this->api($token, 'POST', body: array_replace($this->body($setting), [$field => $value]))->assertUnprocessable();
        $this->assertDatabaseCount('entri_harian', 0);
        $this->assertDatabaseCount('jawaban_gejala', 0);
    }

    public function test_version_change_ineligible_date_and_foreign_identity_are_rejected(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $patient = $this->patient();
        $token = $this->token($patient);
        $body = $this->body($setting);
        $this->api($token, 'POST', body: array_replace($body, ['version' => 'UNSUPPORTED']))->assertConflict();
        $this->api($token, 'POST', body: array_replace($body, ['date_wib' => '2026-11-06']))->assertConflict();
        $this->api($token, 'POST', body: $body + ['responden_id' => (string) Str::uuid()])->assertUnprocessable();
        $other = $this->patient();
        $otherToken = $this->token($other);
        $this->api($token, 'POST', body: $body)->assertCreated();
        $this->api($otherToken, 'GET')->assertJsonPath('meta.total', 0);
        $this->api($otherToken, 'POST', body: $body)->assertConflict()->assertDontSee($patient->responden_id);
        $this->api($otherToken, 'GET', '/participants/'.$patient->responden_id.'/assessments')->assertForbidden();
        $this->api($token, 'PATCH', '/patient/assessments/'.$body['submission_id'])->assertNotFound();
    }

    public function test_revoked_expired_inactive_control_and_staff_sessions_cannot_submit(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $body = $this->body($setting);
        $this->api(null, 'POST', body: $body)->assertUnauthorized();
        $patient = $this->patient();
        $token = $this->token($patient);
        $patient->update(['revoked_at' => now()]);
        $this->api($token, 'POST', body: $body)->assertUnauthorized();
        $patient = $this->patient();
        $token = $this->token($patient);
        $patient->participant->update(['status' => 'SELESAI']);
        $this->api($token, 'POST', body: $body)->assertUnauthorized();
        $patient = $this->patient();
        $expired = $patient->createToken('synthetic-expired', ['api'], now()->subMinute())->plainTextToken;
        $this->api($expired, 'POST', body: $body)->assertUnauthorized();
        $staff = StaffUser::factory()->create();
        $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
        $this->api($this->token($staff), 'POST', body: $body)->assertForbidden();
        $control = Participant::factory()->control()->create();
        $this->api(null, 'POST', '/auth/patient/login', ['code' => $control->kode, 'pin' => '012345'])->assertUnauthorized();
        $this->assertDatabaseCount('entri_harian', 0);
    }

    public function test_day_zero_and_day_31_cannot_create_but_exact_replay_survives_date_rollover(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $patient = $this->patient();
        $token = $this->token($patient);
        $body = $this->body($setting);
        $this->travelTo(now()->subDay());
        $this->api($token, 'POST', body: array_replace($body, ['date_wib' => '2026-11-06']))->assertConflict();
        $this->travelTo(now()->addDay());
        $this->api($token, 'POST', body: $body)->assertCreated();
        // New token at day 31, same active principal; lost-response receipt remains retrievable.
        $this->travelTo(now()->addDays(30));
        $token = $this->token($patient);
        $this->api($token, 'POST', body: $body)->assertOk()->assertJsonPath('replayed', true);
        $this->api($token, 'POST', body: array_replace($body, ['submission_id' => (string) Str::uuid(), 'date_wib' => '2026-12-07']))->assertConflict();
    }

    public function test_audit_database_failure_rolls_back_entire_submission_without_payload_exposure(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $token = $this->token($this->patient());
        $body = $this->body($setting);
        $this->mock(SecurityAudit::class, function ($mock) {
            $mock->shouldReceive('record')->once()->andThrow(new QueryException('mysql', 'synthetic failure', [], new \PDOException('synthetic')));
        });
        $this->api($token, 'POST', body: $body)->assertStatus(503)->assertDontSee('synthetic failure')->assertDontSee('SYNTHETIC_A');
        $this->assertDatabaseCount('entri_harian', 0);
        $this->assertDatabaseCount('jawaban_gejala', 0);
    }

    public function test_researcher_read_only_access_denies_blinded_combinations_and_it_without_clinical_scope(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $patient = $this->patient();
        $token = $this->token($patient);
        $this->api($token, 'POST', body: $this->body($setting))->assertCreated();
        $path = '/participants/'.$patient->responden_id.'/assessments';
        $researcher = $setting->approver;
        $this->api($this->token($researcher), 'GET', $path)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonStructure(['data' => [['received_at', 'answers', 'version']]]);
        $researcher->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENILAI_HASIL']));
        $this->api($this->token($researcher), 'GET', $path)->assertForbidden();
        foreach (['ADMIN_IT', 'PERAWAT_PEMANTAU'] as $role) {
            $staff = StaffUser::factory()->create();
            $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => $role]));
            $this->api($this->token($staff), 'GET', $path)->assertForbidden();
        }
        $this->api($this->token($setting->approver), 'POST', $path)->assertMethodNotAllowed();
    }

    public function test_it_scope_combinations_and_nurse_assignments_are_enforced_on_new_history_endpoint(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $patient = $this->patient();
        $this->api($this->token($patient), 'POST', body: $this->body($setting))->assertCreated();
        $path = '/participants/'.$patient->responden_id.'/assessments';
        foreach ([['TECHNICAL'], ['CONTACT'], ['TECHNICAL', 'CONTACT'], ['CLINICAL_READ'], ['CONTACT', 'CLINICAL_READ']] as $scopes) {
            $admin = StaffUser::factory()->create();
            $admin->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'ADMIN_IT']));
            $grant = IdentifiedAccessGrant::create(['pengguna_id' => $admin->id, 'responden_id' => $patient->responden_id,
                'approved_by' => $setting->disetujui_oleh, 'purpose_code' => 'SYNTHETIC_TEST', 'starts_at' => now()->subMinute(), 'expires_at' => now()->addHour()]);
            foreach ($scopes as $scope) {
                $grant->scopes()->create(['scope' => $scope]);
            }
            $this->api($this->token($admin), 'GET', $path)->assertStatus(in_array('CLINICAL_READ', $scopes) ? 200 : 403);
            $grant->update(['revoked_at' => now()]);
            $this->api($this->token($admin), 'GET', $path)->assertForbidden();
        }
        $nurse = StaffUser::factory()->create();
        $nurse->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PERAWAT_PEMANTAU']));
        $this->api($this->token($nurse), 'GET', $path)->assertForbidden();
        ParticipantAssignment::factory()->create(['responden_id' => $patient->responden_id, 'pengguna_id' => $nurse->id, 'jenis' => 'PEMANTAU', 'mulai_pada' => now()->subMinute(), 'berakhir_pada' => now()->addMinute()]);
        $this->api($this->token($nurse), 'GET', $path)->assertOk();
    }

    public function test_patient_cannot_override_identity_or_submit_extra_duplicate_or_foreign_catalog_answers(): void
    {
        $setting = SyntheticDailyInstrument::create();
        $other = SyntheticDailyInstrument::create(['berlaku_mulai' => now()->addDay()]);
        $token = $this->token($this->patient());
        $body = $this->body($setting);
        $foreign = $other->nilai_json['questions'][0]['options'][0]['id'];
        $this->api($token, 'POST', body: array_replace($body, ['answers' => [['code' => 'SYNTHETIC_ITEM', 'option_id' => $foreign]]]))->assertUnprocessable();
        $this->api($token, 'POST', body: array_replace($body, ['answers' => [$body['answers'][0], $body['answers'][0]]]))->assertUnprocessable();
        $this->api($token, 'POST', body: array_replace($body, ['answers' => [$body['answers'][0] + ['jawaban' => 'INVENTED']]]))->assertUnprocessable();
        $this->api($token, 'POST', body: $body + ['kelompok' => 'KONTROL'])->assertUnprocessable();
        $this->assertDatabaseCount('entri_harian', 0);
    }

    public function test_provenance_pair_and_fk_constraints_remain_active(): void
    {
        $patient = $this->patient();
        $attributes = DailyEntry::factory()->make(['responden_id' => $patient->responden_id])->getAttributes();
        foreach ([['submission_fingerprint' => str_repeat('a', 64)], ['assessment_setting_id' => 999999999, 'submission_fingerprint' => str_repeat('a', 64)]] as $invalid) {
            try {
                $entry = new DailyEntry;
                $entry->forceFill(array_merge($attributes, $invalid));
                $entry->save();
                $this->fail('Invalid provenance accepted.');
            } catch (QueryException $exception) {
                $this->assertContains($exception->errorInfo[1], [3819, 1452]);
            }
        }
        $this->assertDatabaseCount('entri_harian', 0);
    }

    public function test_assessment_requests_are_throttled_by_authenticated_principal(): void
    {
        $patient = $this->patient();
        $token = $this->token($patient);
        for ($i = 0; $i < 30; $i++) {
            $this->api($token, 'GET', '/patient/assessments/status')->assertOk();
        }
        $this->api($token, 'GET', '/patient/assessments/status')->assertTooManyRequests();
        $this->api($this->token($this->patient()), 'GET', '/patient/assessments/status')->assertOk();
    }

    public function test_malformed_future_ambiguous_and_wrong_catalog_definitions_fail_closed(): void
    {
        $token = $this->token($this->patient());
        $setting = SyntheticDailyInstrument::create(['berlaku_mulai' => now()->addDay()]);
        $this->api($token, 'GET', '/patient/assessments/status')->assertJsonPath('data.available', false);
        SyntheticDailyInstrument::create(['nilai_json' => ['format' => 'unsupported']]);
        $this->api($token, 'GET', '/patient/assessments/status')->assertJsonPath('data.available', false);
        $this->travelTo(now()->addHour());
        SyntheticDailyInstrument::create(['berlaku_mulai' => now(), 'nilai_json' => $setting->nilai_json]);
        $this->api($token, 'GET', '/patient/assessments/status')->assertJsonPath('data.available', false);
        SyntheticDailyInstrument::create(['berlaku_mulai' => now()]);
        $this->api($token, 'GET', '/patient/assessments/status')->assertJsonPath('data.available', false);
    }
}
