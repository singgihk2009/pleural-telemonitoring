<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\PatientCredential;
use App\Models\ResearchRole;
use App\Models\StaffUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class HealthItuesTest extends TestCase
{
    public function test_version_one_catalog_is_pinned_to_the_reviewed_transcription(): void
    {
        $this->assertSame('e4c1b69e69931dc223188a726cafc91ff4aaf6386049fe67770a94352b377e39',
            hash_file('sha256', resource_path('instruments/health-itues-v1.0.json')));
    }

    public function test_content_review_is_audited_and_patient_preview_is_isolated(): void
    {
        if (DB::getDriverName() !== 'mysql' || ! str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
            $this->markTestSkipped('Requires a disposable MySQL test schema.');
        }

        DB::beginTransaction();
        try {
            $review = '/api/v1/research/health-itues/instrument';
            $status = '/api/v1/patient/health-itues/status';
            $staff = StaffUser::factory()->create();
            $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
            $this->getJson($review)->assertUnauthorized();
            $this->getJson($review, $this->headers($staff))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                ->assertJsonPath('data.version', '1.0')->assertJsonCount(4, 'data.subscales')
                ->assertJsonPath('data.subscales.0.items.0.statement', 'Menggunakan [Sistem/Aplikasi] ini dapat meningkatkan kualitas layanan kesehatan yang saya berikan.')
                ->assertJsonPath('data.subscales.3.items.4.code', 'S20')->assertJsonMissingPath('data.scoring');
            $this->assertDatabaseHas('audit_log', ['aksi' => 'health_itues.reviewed', 'entity_id' => '1.0', 'actor_id' => $staff->id]);
            $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'ADMIN_IT']));
            $this->getJson($review, $this->headers($staff))->assertForbidden();
            $this->getJson($status, $this->headers($staff))->assertForbidden();

            $patient = PatientCredential::factory()->create();
            $this->getJson($review, $this->headers($patient))->assertForbidden();
            $this->getJson($status, $this->headers($patient))->assertOk()->assertJsonPath('data.can_submit', false)->assertJsonPath('data.preview', null);
            $connection = DB::connection();
            $originalName = $connection->getDatabaseName();
            $originalEnv = app()->environment();
            $originalFlag = config('assessment.synthetic_uat');
            try {
                app()->instance('env', 'uat');
                config(['assessment.synthetic_uat' => true]);
                $this->getJson($status, $this->headers($patient))->assertOk()->assertJsonPath('data.preview', null);
                // Simulate the isolated schema name without changing the test PDO connection.
                $connection->setDatabaseName('telenapas_synthetic_uat_test');
                $response = $this->getJson($status, $this->headers($patient))->assertOk()
                    ->assertJsonPath('data.can_submit', false)->assertJsonCount(4, 'data.preview.subscales');
                $this->assertSame(array_map(fn ($n) => sprintf('S%02d', $n), range(1, 20)),
                    collect($response->json('data.preview.subscales'))->flatMap(fn ($group) => array_column($group['items'], 'code'))->all());
            } finally {
                $connection->setDatabaseName($originalName);
                app()->instance('env', $originalEnv);
                config(['assessment.synthetic_uat' => $originalFlag]);
            }

            $this->assertDatabaseCount('health_itues_versions', 0);
            $this->assertDatabaseCount('health_itues_responses', 0);

            $fixture = '{"label":"SYNTHETIC STORAGE TEST"}';
            DB::table('health_itues_versions')->insert(['version' => 'synthetic-storage', 'definition' => $fixture, 'definition_sha256' => hash('sha256', $fixture)]);
            $id = Str::uuid()->toString();
            $entry = ['submission_id' => $id, 'version' => 'synthetic-storage', 'answers' => '{"S01":"SYNTHETIC"}', 'received_at' => now()];
            DB::table('health_itues_responses')->insert($entry);
            $checks = [
                [fn () => DB::table('health_itues_responses')->insert($entry), '23000'],
                [fn () => DB::table('health_itues_responses')->insert(array_replace($entry, [
                    'submission_id' => Str::uuid()->toString(), 'version' => 'unregistered',
                ])), '23000'],
                [fn () => DB::table('health_itues_versions')->where('version', 'synthetic-storage')->update(['definition' => '{}']), '45000'],
                [fn () => DB::table('health_itues_responses')->where('submission_id', $id)->delete(), '45000'],
            ];
            foreach ($checks as [$operation, $sqlState]) {
                try {
                    $operation();
                    $this->fail('Storage accepted an invalid operation.');
                } catch (QueryException $exception) {
                    $this->assertSame($sqlState, $exception->errorInfo[0]);
                }
            }
        } finally {
            DB::rollBack();
        }
    }

    public function test_patient_eligibility_raw_submissions_idempotency_and_coded_read(): void
    {
        if (DB::getDriverName() !== 'mysql' || ! str_ends_with(DB::connection()->getDatabaseName(), '_test')) {
            $this->markTestSkipped('Requires a disposable MySQL test schema.');
        }

        $connection = DB::connection();
        $originalName = $connection->getDatabaseName();
        $originalEnv = app()->environment();
        $originalFlag = config('assessment.synthetic_uat');
        DB::beginTransaction();
        try {
            config(['health_itues.collection_enabled' => true]);
            $this->travelTo(CarbonImmutable::parse('2026-12-01 16:59:59 UTC'));
            $patient = PatientCredential::factory()->for(Participant::factory()->state(['tanggal_pulang' => '2026-11-02', 'tanggal_tindakan' => '2026-11-01']), 'participant')->create();
            $status = '/api/v1/patient/health-itues/status';
            $write = '/api/v1/patient/health-itues/responses';
            $read = '/api/v1/research/health-itues/responses';
            $body = ['submission_id' => Str::uuid()->toString(), 'contract_version' => 'health_itues_response_v1',
                'version' => '1.0', 'answers' => (object) ['S01' => 1, 'S20' => null]];
            $this->getJson($status, $this->headers($patient))->assertOk()
                ->assertJsonPath('data.study_day', 29)->assertJsonPath('data.can_submit', false);
            $this->postJson($write, $body, $this->headers($patient))->assertConflict();
            $this->travelTo(CarbonImmutable::parse('2026-12-01 17:00:00 UTC'));
            $this->getJson($status, $this->headers($patient))->assertOk()->assertJsonPath('data.reason', 'collection_disabled');
            $this->postJson($write, $body, $this->headers($patient))->assertConflict();
            $this->getJson('/api/v1/synthetic-uat/profile')->assertNotFound();

            app()->instance('env', 'uat');
            $connection->setDatabaseName('telenapas_synthetic_uat_test');
            config(['assessment.synthetic_uat' => true, 'health_itues.collection_enabled' => false]);
            $this->getJson($status, $this->headers($patient))->assertOk()->assertJsonPath('data.reason', 'collection_disabled');
            config(['health_itues.collection_enabled' => true]);
            $instrument = $this->getJson($status, $this->headers($patient))->assertOk()
                ->assertJsonPath('data.study_day', 30)->assertJsonPath('data.can_submit', true)
                ->assertJsonPath('data.instrument.scale.1.label', 'Tidak setuju')
                ->assertJsonPath('data.instrument.interpretation_bands.4.label', 'Sangat Tinggi / Sangat Baik')
                ->json('data.instrument');
            $this->assertSame(array_map(fn ($n) => sprintf('S%02d', $n), range(1, 20)),
                collect($instrument['subscales'])->flatMap(fn ($group) => array_column($group['items'], 'code'))->all());
            $this->assertDatabaseCount('health_itues_versions', 0);
            foreach ([[0, 'S01'], [6, 'S01'], ['1', 'S01'], [1.5, 'S01'], [true, 'S01'], [1, 'S21']] as [$value, $code]) {
                $this->postJson($write, array_replace($body, ['answers' => (object) [$code => $value]]), $this->headers($patient))->assertUnprocessable();
            }
            $this->postJson($write, array_replace($body, ['version' => 'stale']), $this->headers($patient))->assertConflict();
            $this->postJson($write, $body + ['participant_id' => $patient->responden_id], $this->headers($patient))->assertUnprocessable();
            $saved = $this->postJson($write, $body, $this->headers($patient))->assertCreated()
                ->assertJsonPath('data.answers.S01', 1)->assertJsonMissingPath('data.answers.S20')
                ->assertJsonMissingPath('data.score')->json('data');
            $this->postJson($write, array_replace($body, ['answers' => (object) ['S01' => 1]]), $this->headers($patient))
                ->assertOk()->assertJsonPath('replayed', true)->assertJsonPath('data', $saved);
            $this->postJson($write, array_replace($body, ['answers' => (object) ['S01' => 2]]), $this->headers($patient))->assertConflict();
            $this->postJson($write, array_replace($body, ['submission_id' => Str::uuid()->toString()]), $this->headers($patient))->assertConflict();
            $this->getJson($status, $this->headers($patient))->assertOk()->assertJsonPath('data.submitted', $saved);

            foreach ([(object) [], (object) array_fill_keys(array_map(fn ($n) => sprintf('S%02d', $n), range(1, 20)), 5)] as $answers) {
                $other = PatientCredential::factory()->for(Participant::factory()->state(['tanggal_pulang' => '2026-11-02']), 'participant')->create();
                $this->getJson($status, $this->headers($other))->assertOk()->assertJsonPath('data.submitted', null);
                $this->postJson($write, $body, $this->headers($other))->assertConflict();
                $this->postJson($write, array_replace($body, ['submission_id' => Str::uuid()->toString(), 'answers' => $answers]), $this->headers($other))
                    ->assertCreated()->assertJsonCount(count((array) $answers), 'data.answers');
            }
            $staff = StaffUser::factory()->create();
            $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
            $this->getJson($read, $this->headers($patient))->assertForbidden();
            $this->postJson($write, $body, $this->headers($staff))->assertForbidden();
            $this->getJson($read, $this->headers($staff))->assertOk()->assertJsonCount(3, 'data')
                ->assertJsonMissingPath('data.0.received_at')->assertJsonMissingPath('data.0.responden_id')
                ->assertJsonFragment(['participant_code' => $patient->participant->kode]);
            $this->assertDatabaseHas('audit_log', ['aksi' => 'health_itues.submitted', 'entity_id' => $body['submission_id'], 'actor_id' => null]);
            $this->assertSame(3, DB::table('audit_log')->where('aksi', 'health_itues.submitted')->count());
            $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'ADMIN_IT']));
            $this->getJson($read, $this->headers($staff))->assertForbidden();

            $late = PatientCredential::factory()->for(Participant::factory()->state(['tanggal_pulang' => '2026-11-01']), 'participant')->create();
            $this->getJson($status, $this->headers($late))->assertOk()
                ->assertJsonPath('data.study_day', 31)->assertJsonPath('data.can_submit', true);
            $connection->setDatabaseName($originalName);
            $this->getJson($status, $this->headers($late))->assertOk()->assertJsonPath('data.reason', 'collection_disabled');
            $this->postJson($write, array_replace($body, ['submission_id' => Str::uuid()->toString()]), $this->headers($late))->assertConflict();
            $control = Participant::factory()->control()->create();
            try {
                PatientCredential::factory()->for($control, 'participant')->create();
                $this->fail('Control participants must not receive patient credentials.');
            } catch (QueryException $failure) {
                $this->assertSame('23000', $failure->errorInfo[0]);
            }
            try {
                DB::table('health_itues_responses')->where('submission_id', $saved['submission_id'])->update(['answers' => '{}']);
                $this->fail('Patient responses must remain immutable.');
            } catch (QueryException $failure) {
                $this->assertSame('45000', $failure->errorInfo[0]);
            }
            $this->assertDatabaseCount('health_itues_responses', 3);
        } finally {
            $connection->setDatabaseName($originalName);
            app()->instance('env', $originalEnv);
            config(['assessment.synthetic_uat' => $originalFlag]);
            $this->travelBack();
            DB::rollBack();
        }
    }

    private function headers($actor): array
    {
        Auth::forgetGuards();

        return ['Authorization' => 'Bearer '.$actor->createToken('synthetic-health-itues', ['api'], now()->addHour())->plainTextToken];
    }
}
