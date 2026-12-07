<?php

namespace Tests\Feature;

use App\Assessment\DailyCalendar;
use App\Assessment\DailyInstrument;
use App\Assessment\ResearchFinal;
use App\Models\Participant;
use App\Models\PatientCredential;
use App\Models\ResearchRole;
use App\Models\StaffUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ResearchFinalTest extends TestCase
{
    public function test_final_header_does_not_switch_another_environment(): void
    {
        $this->getJson('/api/v1/research-final/profile', ['X-TeleNapas-Mode' => 'research-final'])->assertStatus(503);
        $this->getJson('/api/v1/research-final/profile')->assertStatus(ResearchFinal::configured() ? 503 : 404);
    }

    public function test_master_data_requires_exact_content_and_a_non_test_reference(): void
    {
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
            $this->travelTo(now()->startOfSecond());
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
                    ->assertJsonPath('data.clinical_result.level', $expectedLevel);
                $this->postJson('/api/v1/patient/assessments', $entry, $patientHeaders)->assertOk()->assertJsonPath('replayed', true);
                Auth::forgetGuards();
            }
            Sanctum::actingAs($staff, ['api']);
            $this->getJson('/api/v1/research/synthetic-monitoring')->assertOk()->assertJsonCount(6, 'data');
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
            $health = $this->getJson('/api/v1/patient/health-itues/status', $headers + $finalBearer)->assertOk()
                ->assertJsonPath('data.study_day', 30)->assertJsonPath('data.can_submit', true);
            $this->postJson('/api/v1/patient/health-itues/responses', [
                'submission_id' => $health->json('data.submission_id'), 'version' => '1.0',
                'contract_version' => $health->json('data.instrument.contract_version'), 'answers' => ['S01' => 5, 'S02' => null],
            ], $headers + $finalBearer)->assertCreated()->assertJsonPath('data.answers', ['S01' => 5]);
            $this->getJson('/api/v1/patient/assessments/status', $finalBearer)->assertForbidden();
            config(['research_final.collection' => false]);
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
