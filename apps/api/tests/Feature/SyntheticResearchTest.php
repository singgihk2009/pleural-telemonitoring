<?php

namespace Tests\Feature;

use App\Models\DailyEntry;
use App\Models\Participant;
use App\Models\PatientCredential;
use App\Models\ResearchRole;
use App\Models\StaffUser;
use App\Research\HealthItuesPreview;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SyntheticResearchTest extends TestCase
{
    public function test_preview_half_up_and_source_subscales(): void
    {
        $path = resource_path('instruments/');
        $definition = json_decode(file_get_contents($path.'health-itues-v1.0.json'), true)
            + json_decode(file_get_contents($path.'health-itues-response-v1.json'), true);
        $answers = [];
        for ($i = 1; $i <= 16; $i++) {
            $answers[sprintf('S%02d', $i)] = $i <= 13 ? 2 : 1;
        }
        $preview = HealthItuesPreview::summarize($answers + ['S17' => '5', 'S18' => 0, 'OTHER' => 5], $definition);
        $this->assertSame(['answered' => 16, 'missing' => 4, 'mean' => '1.81', 'interpretation' => 'Rendah / Buruk'], $preview['overall']);
        $this->assertSame('1.00', $preview['subscales'][3]['mean']);
        $this->assertSame(['answered' => 0, 'missing' => 20, 'mean' => null, 'interpretation' => null],
            HealthItuesPreview::summarize([], $definition)['overall']);
    }

    public function test_exact_discharge_lookup_is_minimal_and_isolated(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        if ($db->getDriverName() !== 'mysql' || ! str_ends_with($schema, '_test')) {
            $this->markTestSkipped('Use disposable MySQL.');
        }
        $environment = app()->environment();
        DB::beginTransaction();
        try {
            $researcher = StaffUser::factory()->create();
            $researcher->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
            $assessor = StaffUser::factory()->create();
            $assessor->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENILAI_HASIL']));
            $participant = Participant::factory()->create([
                'kode' => 'SYN-UAT-35', 'versi_consent' => 'SYNTHETIC-UAT', 'tanggal_pulang' => '2026-11-01',
                'synthetic_profile_encrypted' => ['full_name' => 'Fiktif 35'],
            ]);
            foreach (range(100, 129) as $suffix) {
                Participant::factory()->create([
                    'kode' => 'SYN-UAT-35'.$suffix, 'versi_consent' => 'SYNTHETIC-UAT', 'tanggal_pulang' => '2026-11-02',
                ]);
            }
            Participant::factory()->create(['kode' => 'SYN-UAT-EXCLUDED-35', 'versi_consent' => 'OTHER']);
            $patient = PatientCredential::factory()->create(['responden_id' => $participant->id]);
            $path = '/research/synthetic-data/participant-discharge';
            $code = ['participant_code' => $participant->kode];

            config(['assessment.synthetic_uat' => true]);
            $this->api($researcher, 'POST', $path, $code)->assertNotFound();
            app()->instance('env', 'uat');
            $this->api($researcher, 'POST', $path, $code)->assertNotFound();
            // PDO continues to use the disposable test schema.
            $db->setDatabaseName('telenapas_synthetic_uat_test');
            $this->api($researcher, 'POST', $path, $code)->assertOk()
                ->assertExactJson(['data' => $code + ['discharge_date_wib' => '2026-11-01']])
                ->assertHeader('Cache-Control', 'no-store, private');
            foreach (['SYN-UAT-3', 'SYN-UAT-EXCLUDED-35', 'SYN-UAT-%'] as $missing) {
                $this->api($researcher, 'POST', $path, ['participant_code' => $missing])->assertNotFound();
            }
            foreach ([[], ['participant_code' => []], ['participant_code' => str_repeat('x', 33)]] as $invalid) {
                $this->api($researcher, 'POST', $path, $invalid)->assertUnprocessable()->assertJsonValidationErrors('participant_code');
            }
            $this->api($patient, 'POST', $path, $code)->assertForbidden();
            $this->api($assessor, 'POST', $path, $code)->assertForbidden();
            Auth::forgetGuards();
            $this->postJson('/api/v1'.$path, $code)->assertUnauthorized();
        } finally {
            app()->instance('env', $environment);
            $db->setDatabaseName($schema);
            DB::rollBack();
        }
    }

    public function test_synthetic_review_export_and_outcomes_are_isolated_and_audited(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        if ($db->getDriverName() !== 'mysql' || ! str_ends_with($schema, '_test')) {
            $this->markTestSkipped('Use disposable MySQL.');
        }
        $environment = app()->environment();
        DB::beginTransaction();
        try {
            $this->travelTo(CarbonImmutable::parse('2026-12-01 03:00 UTC'));
            $researcher = StaffUser::factory()->create();
            $researcher->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
            $assessor = StaffUser::factory()->create();
            $assessor->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENILAI_HASIL']));
            $assessor->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
            $intervention = Participant::factory()->create(['kode' => 'SYN-UAT-PR29-I', 'versi_consent' => 'SYNTHETIC-UAT', 'tanggal_pulang' => '2026-11-01']);
            $intervention->update(['synthetic_profile_encrypted' => [
                'full_name' => 'FIKTIF PROFIL 35', 'diagnosis' => 'DIAGNOSIS FIKTIF 35',
            ]]);
            $later = Participant::factory()->create(['kode' => 'SYN-UAT-PR29-L', 'versi_consent' => 'SYNTHETIC-UAT', 'tanggal_pulang' => '2026-10-31']);
            $control = Participant::factory()->create(['kode' => 'SYN-UAT-PR29-C', 'versi_consent' => 'SYNTHETIC-UAT', 'kelompok' => 'KONTROL', 'tanggal_pulang' => '2026-11-01']);
            $excluded = Participant::factory()->create(['kode' => 'SYN-UAT-PR29-EXCLUDED', 'versi_consent' => 'OTHER']);
            $patient = PatientCredential::factory()->create(['responden_id' => $intervention->id]);
            $second = PatientCredential::factory()->create(['responden_id' => $later->id]);
            $path = '/research/synthetic-data';
            config(['assessment.synthetic_uat' => true, 'health_itues.collection_enabled' => true]);
            $this->api($researcher, 'GET', $path.'/exports/participants')->assertNotFound();
            app()->instance('env', 'uat');
            $this->api($researcher, 'GET', $path.'/exports/participants')->assertNotFound();
            // The PDO connection remains in its disposable test schema.
            $db->setDatabaseName('telenapas_synthetic_uat_test');
            Auth::forgetGuards();
            $this->get('/api/v1'.$path.'/exports/participants', ['Accept' => 'text/csv'])->assertUnauthorized();
            $this->api($patient, 'GET', $path.'/exports/participants')->assertForbidden();
            $this->api($assessor, 'GET', $path.'/exports/participants')->assertForbidden();

            foreach ([[$patient, 30, ['S01' => 1, 'S02' => 2, 'S03' => null]], [$second, 31, []]] as [$actor, $day, $answers]) {
                $status = $this->api($actor, 'GET', '/patient/health-itues/status')->assertOk()
                    ->assertJsonPath('data.study_day', $day)->assertJsonPath('data.can_submit', true)->json('data');
                $this->api($actor, 'POST', '/patient/health-itues/responses', [
                    'submission_id' => $status['submission_id'], 'version' => '1.0',
                    'contract_version' => 'health_itues_response_v1', 'answers' => (object) $answers,
                ])->assertCreated();
            }
            $rawBefore = DB::table('health_itues_responses')->pluck('answers', 'submission_id')->all();
            $previews = collect($this->api($researcher, 'GET', $path.'/health-itues-preview')->assertOk()->json('data'))->keyBy('participant_code');
            $this->assertSame(HealthItuesPreview::LABEL, $previews[$intervention->kode]['preview']['label']);
            $this->assertSame('1.50', $previews[$intervention->kode]['preview']['overall']['mean']);
            $this->assertSame(18, $previews[$intervention->kode]['preview']['overall']['missing']);
            $this->assertNull($previews[$later->kode]['preview']['overall']['mean']);
            $this->assertSame($rawBefore, DB::table('health_itues_responses')->pluck('answers', 'submission_id')->all());

            $body = ['participant_code' => $control->kode, 'vas_day30_mm' => 0, 'readmission' => false, 'source' => 'REKAM_MEDIS'];
            $this->api($researcher, 'POST', $path.'/outcomes', $body + ['readmission_date_wib' => '2026-11-30'])->assertUnprocessable();
            $this->api($researcher, 'POST', $path.'/outcomes', array_replace($body, ['participant_code' => $excluded->kode]))->assertNotFound();
            $this->api($researcher, 'POST', $path.'/outcomes', $body)->assertCreated()
                ->assertJsonPath('data.research_group', 'KONTROL')->assertJsonPath('data.readmission', 0);
            $this->api($researcher, 'POST', $path.'/outcomes', $body)->assertConflict();
            $this->api($researcher, 'POST', $path.'/outcomes', ['participant_code' => $intervention->kode, 'vas_day30_mm' => 7, 'source' => 'KONFIRMASI_FASILITAS'])
                ->assertCreated()->assertJsonPath('data.readmission', null);
            $readmission = ['participant_code' => $later->kode, 'readmission' => true, 'source' => 'LAPORAN_PASIEN_KELUARGA'];
            foreach (['2026-10-30', '2026-12-02'] as $invalidDate) {
                $this->api($researcher, 'POST', $path.'/outcomes', $readmission + ['readmission_date_wib' => $invalidDate])
                    ->assertUnprocessable()->assertJsonValidationErrors('readmission_date_wib');
            }
            $this->api($researcher, 'POST', $path.'/outcomes', ['participant_code' => $later->kode, 'readmission' => true,
                'readmission_date_wib' => '2026-10-31', 'source' => 'LAPORAN_PASIEN_KELUARGA'])->assertCreated()
                ->assertJsonPath('data.readmission', 1)->assertJsonPath('data.readmission_date_wib', '2026-10-31');
            $this->api($researcher, 'GET', $path.'/outcomes')->assertOk()->assertJsonCount(3, 'data');

            $entry = DailyEntry::factory()->create(['responden_id' => $intervention->id]);
            DB::table('synthetic_monitoring_cases')->insert(['id' => $entry->id, 'participant_id' => $intervention->id,
                'entry_id' => $entry->id, 'date_wib' => '2026-11-02', 'level' => 'KUNING',
                'rule_version' => 'SYNTHETIC-V1', 'rules' => '[]', 'created_at' => now()]);
            DB::table('synthetic_monitoring_events')->insert(['case_id' => $entry->id, 'step' => 1, 'actor_id' => $researcher->id, 'created_at' => now()]);
            DB::table('synthetic_monitoring_cases')->insert(['id' => (string) Str::uuid(), 'participant_id' => $later->id,
                'absence_anchor' => '2026-11-04', 'date_wib' => '2026-11-07', 'level' => 'KUNING',
                'rule_version' => 'SYNTHETIC-V1', 'rules' => '[]', 'created_at' => now()]);
            foreach (['participants', 'daily', 'monitoring', 'health-itues', 'outcomes'] as $dataset) {
                $csv = $this->api($researcher, 'GET', $path.'/exports/'.$dataset)->assertOk()
                    ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->streamedContent();
                $this->assertStringContainsString($intervention->kode, $csv);
                $this->assertStringNotContainsString($excluded->kode, $csv);
                $this->assertStringNotContainsString($intervention->id, $csv);
                $this->assertStringNotContainsString($researcher->email, $csv);
                $this->assertStringNotContainsString('FIKTIF PROFIL 35', $csv);
                $this->assertStringNotContainsString('DIAGNOSIS FIKTIF 35', $csv);
                $this->assertStringNotContainsString('synthetic_profile', $csv);
                $this->assertStringNotContainsString('1.50', $csv);
                $this->assertDatabaseHas('audit_log', ['aksi' => 'synthetic_research.export_requested',
                    'entity_id' => $dataset, 'actor_id' => $researcher->id]);
                if ($dataset === 'monitoring') {
                    $this->assertStringContainsString($later->kode.',INTERVENSI,2026-11-07,7,discharge_v1', $csv);
                }
                if ($dataset === 'health-itues') {
                    $this->assertStringContainsString(',{},0,20', $csv);
                    $this->assertStringContainsString(',2,18', $csv);
                }
            }
        } finally {
            $this->travelBack();
            app()->instance('env', $environment);
            $db->setDatabaseName($schema);
            DB::rollBack();
        }
    }

    private function api($actor, string $method, string $path, array $data = []): TestResponse
    {
        Auth::forgetGuards();

        return $this->json($method, '/api/v1'.$path, $data,
            ['Authorization' => 'Bearer '.$actor->createToken('synthetic-research', ['api'], now()->addHour())->plainTextToken]);
    }
}
