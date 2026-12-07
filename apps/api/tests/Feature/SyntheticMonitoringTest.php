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
use Tests\Support\SyntheticDailyInstrument;
use Tests\TestCase;

class SyntheticMonitoringTest extends TestCase
{
    public function test_gates_immutable_lifecycle_and_repeat_receipt(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        if ($db->getDriverName() !== 'mysql' || ! str_ends_with($schema, '_test')) {
            $this->markTestSkipped('Use disposable MySQL.');
        }
        $env = app()->environment();
        DB::beginTransaction();
        try {
            $this->travelTo(CarbonImmutable::parse('2026-12-01 02:58 UTC'));
            $setting = SyntheticDailyInstrument::create(required: false);
            $daily = '/patient/assessments';
            $monitor = '/patient/synthetic-monitoring';
            $staffRoute = '/research/synthetic-monitoring';
            $staff = $setting->approver;
            $participant = Participant::factory()->create(['kode' => 'SYN-UAT-PR27-TEST', 'versi_consent' => 'SYNTHETIC-UAT',
                'tanggal_pulang' => '2026-11-30', 'vas_baseline_mm' => 20]);
            $patient = PatientCredential::factory()->create(['responden_id' => $participant->id]);
            $body = ['submission_id' => (string) Str::uuid(), 'version' => $setting->versi, 'date_wib' => '2026-12-01',
                'calendar_policy' => 'discharge_v1', 'study_day' => 1, 'vas_mm' => 40, 'filled_by' => 'PASIEN',
                'device_created_at' => '2026-12-01T03:00:00.000Z', 'answers' => []];

            config(['assessment.synthetic_monitoring' => true, 'assessment.synthetic_uat' => true]);
            $this->callApi($patient, 'GET', $monitor)->assertNotFound();
            app()->instance('env', 'uat');
            $this->callApi($staff, 'GET', $staffRoute)->assertNotFound();
            // The actual connection remains this disposable test database.
            $db->setDatabaseName('telenapas_synthetic_uat_test');
            // Synthetic fixture from the normal tests is intentionally unsupported
            // by the version mapping. Use a UAT-tagged immutable publication.
            $body['version'] = 'SYNTHETIC-UAT-PR27-TECH';
            $this->callApi($staff, 'POST', '/research/daily-instruments/publish', [
                'version' => $body['version'], 'expected_current_version' => null, 'confirm_publication' => true,
                'approval_reference' => 'SYNTHETIC-UAT-TECHNICAL-ONLY',
                'effective_at' => '2026-12-01T02:59:00.000Z', 'expires_at' => '2026-12-01T11:00:00.000Z',
                'schedule' => ['timezone' => 'Asia/Jakarta', 'first_day' => 1, 'last_day' => 30, 'late_policy' => 'same_day_only'],
                'questions' => [['code' => 'SYNTHETIC_UAT_TEST', 'label' => 'SYNTHETIC', 'required' => false,
                    'options' => [['value' => 'SYNTHETIC', 'label' => 'Sintetis']]]],
            ])->assertCreated();
            $this->travel(2)->minutes();
            $saved = $this->callApi($patient, 'POST', $daily, $body)->assertCreated()->json('data');
            $this->callApi($patient, 'POST', $daily, $body)->assertOk()->assertJsonPath('data', $saved);
            $this->assertDatabaseCount('synthetic_monitoring_cases', 1);
            $this->assertDatabaseCount('notification_deliveries', 0);
            $case = $this->callApi($patient, 'GET', $monitor)->assertOk()->assertJsonPath('data.latest.level', 'KUNING')
                ->assertJsonPath('data.latest.delta', 20)->assertJsonPath('data.repeat.ready', false)
                ->assertJsonPath('data.repeat.due_at', '2026-12-01T07:00:00.000000Z')->json('data.latest.id');

            $repeat = $monitor.'/'.$case.'/repeat';
            $payload = ['submission_id' => (string) Str::uuid(), 'vas' => 39];
            $this->callApi($patient, 'POST', $repeat, $payload)->assertConflict();
            $this->callApi($patient, 'GET', $staffRoute)->assertForbidden();
            $unauthorized = StaffUser::factory()->create();
            $unauthorized->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'ADMIN_IT']));
            $this->callApi($unauthorized, 'GET', $staffRoute)->assertForbidden();
            $nurse = StaffUser::factory()->create();
            $nurse->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PERAWAT_PEMANTAU']));
            $this->callApi($nurse, 'GET', '/research/access')->assertForbidden();
            $this->callApi($nurse, 'GET', $staffRoute)->assertForbidden();
            $this->callApi($staff, 'GET', $staffRoute.'?level=KUNING&state=BARU&date_wib=2026-12-01')->assertOk()->assertJsonCount(1, 'data');
            $follow = $staffRoute.'/'.$case.'/follow-up';
            $this->callApi($staff, 'POST', $follow, ['expected_step' => 0])->assertOk()->assertJsonPath('state', 'DIKONFIRMASI');
            $this->callApi($staff, 'POST', $follow, ['expected_step' => 0])->assertConflict();
            $this->callApi($staff, 'POST', $follow, ['expected_step' => 1])->assertOk()->assertJsonPath('state', 'DITINDAKLANJUTI');
            $this->callApi($staff, 'POST', $follow, ['expected_step' => 2])->assertOk()->assertJsonPath('state', 'SELESAI');

            $this->travel(4)->hours();
            $other = PatientCredential::factory()->create(['responden_id' => Participant::factory()->create([
                'kode' => 'SYN-UAT-PR27-OTHER', 'versi_consent' => 'SYNTHETIC-UAT', 'tanggal_pulang' => '2026-11-28',
            ])->id]);
            $this->callApi($other, 'GET', $monitor)->assertOk()->assertJsonPath('data.latest', null);
            $this->callApi($other, 'POST', $repeat, $payload)->assertNotFound();
            $receipt = $this->callApi($patient, 'POST', $repeat, $payload)->assertCreated()->assertJsonPath('data.kind', 'ULANG')->json('data');
            $this->callApi($patient, 'POST', $repeat, $payload)->assertOk()->assertJsonPath('data', $receipt);
            $this->callApi($patient, 'POST', $repeat, array_replace($payload, ['vas' => 40]))->assertConflict();
            $this->assertDatabaseCount('entri_harian', 1);
            $this->assertDatabaseCount('synthetic_monitoring_repeats', 1);
            $this->callApi($staff, 'POST', $staffRoute.'/missed', [])->assertOk()->assertJsonPath('created', 1);
            $this->callApi($staff, 'POST', $staffRoute.'/missed', [])->assertOk()->assertJsonPath('created', 0);
            $this->travel(1)->days();
            $this->callApi($staff, 'POST', $staffRoute.'/missed', [])->assertOk()->assertJsonPath('created', 0);

            try {
                DB::table('synthetic_monitoring_cases')->where('id', $case)->update(['level' => 'HIJAU']);
                $this->fail('Classification must be immutable.');
            } catch (QueryException $failure) {
                $this->assertSame('45000', $failure->errorInfo[0]);
            }
        } finally {
            $this->travelBack();
            app()->instance('env', $env);
            $db->setDatabaseName($schema);
            DB::rollBack();
        }
    }

    private function callApi($actor, string $method, string $path, array $body = [])
    {
        Auth::forgetGuards();

        return $this->json($method, '/api/v1'.$path, $body,
            ['Authorization' => 'Bearer '.$actor->createToken('synthetic-monitoring', ['api'], now()->addHour())->plainTextToken]);
    }
}
