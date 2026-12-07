<?php

namespace Tests\Feature;

use App\Auth\ParticipantAccess;
use App\Models\Participant;
use App\Models\PatientCredential;
use App\Models\ResearchRole;
use App\Models\StaffUser;
use App\Notifications\StaffDestinations;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SyntheticCommunicationTest extends TestCase
{
    public function test_isolated_communications_incident_replay_and_sla_escalation(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        if ($db->getDriverName() !== 'mysql' || ! str_ends_with($schema, '_test')) {
            $this->markTestSkipped('Use disposable MySQL.');
        }
        $env = app()->environment();
        DB::beginTransaction();
        try {
            $this->travelTo(CarbonImmutable::parse('2026-12-01 03:00 UTC'));
            $person = Participant::factory()->create(['kode' => 'SYN-UAT-PR28-A', 'versi_consent' => 'SYNTHETIC-UAT', 'tanggal_pulang' => '2026-11-01']);
            $patient = PatientCredential::factory()->create(['responden_id' => $person->id]);
            $other = PatientCredential::factory()->create(['responden_id' => Participant::factory()->create([
                'kode' => 'SYN-UAT-PR28-B', 'versi_consent' => 'SYNTHETIC-UAT', 'tanggal_pulang' => '2026-11-02',
            ])->id]);
            $researcher = StaffUser::factory()->create();
            $researcher->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
            $api = '/patient/synthetic-communication';
            $research = '/research/synthetic-communication/incidents';
            $escalate = '/research/synthetic-monitoring/escalations';
            $fictional = '+120255501'.random_int(10, 99);
            config(['communication.synthetic_enabled' => true, 'assessment.synthetic_uat' => true, 'assessment.synthetic_monitoring' => true,
                'health_itues.collection_enabled' => true, 'communication.nurse_phone' => $fictional,
                'communication.researcher_phone' => 'invalid']);
            $this->callApi($researcher, 'GET', '/research/synthetic-staff')->assertNotFound();
            $this->callApi($patient, 'GET', $api.'/contacts')->assertNotFound();
            app()->instance('env', 'uat');
            $this->callApi($patient, 'GET', $api.'/contacts')->assertNotFound();
            // Actual PDO continues using the disposable test database.
            $db->setDatabaseName('telenapas_synthetic_uat_test');
            $this->callApi($researcher, 'GET', $api.'/contacts')->assertForbidden();
            $this->callApi($patient, 'GET', $api.'/contacts')->assertOk()->assertJsonCount(0, 'data')->assertHeader('Cache-Control', 'no-store, private');

            $nurse = StaffUser::factory()->create(['status' => 'AKTIF']);
            $nurse->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PERAWAT_PEMANTAU']));
            $registry = '/research/synthetic-staff';
            $assignment = '/research/synthetic-assignments/'.$person->id;
            $contact = $registry.'/contact/'.$nurse->id;
            $number = ['destination' => $fictional, 'priority' => 10, 'active' => true, 'availability' => 'Jadwal uji'];
            $this->callApi($patient, 'GET', $registry)->assertForbidden();
            $this->callApi($nurse, 'GET', $registry)->assertForbidden();
            $email = $registry.'/email/'.$nurse->id;
            $address = 'pr41-alerts@example.invalid';
            $loginAddress = $nurse->email;
            $this->callApi($researcher, 'PATCH', $email, ['destination' => 'invalid', 'active' => true])->assertUnprocessable();
            $this->callApi($researcher, 'PATCH', $email, ['destination' => $address, 'active' => true])->assertOk();
            $this->callApi($researcher, 'PATCH', $registry.'/email/'.$researcher->id, ['destination' => $address, 'active' => true])->assertConflict();
            $this->callApi($researcher, 'POST', $email.'/challenge')->assertConflict();
            $this->assertNull(StaffDestinations::verifiedEmail($nurse->id));
            config(['telenapas_notifications.verification_destinations' => [$address]]);
            $row = DB::table('staff_notification_emails')->where('staff_id', $nurse->id);
            $row->update(['challenge_hash' => StaffDestinations::digest($row->first()->destination_key.':123456'),
                'challenge_expires_at' => now()->utc()->addMinutes(10)]);
            config(['telenapas_notifications.verification_destinations' => []]);
            $this->callApi($researcher, 'POST', $email.'/verify', ['code' => '123456'])->assertUnprocessable();
            config(['telenapas_notifications.verification_destinations' => [$address]]);
            $row->update(['challenge_attempts' => 4]);
            $this->callApi($researcher, 'POST', $email.'/verify', ['code' => '999999'])->assertUnprocessable();
            $this->callApi($researcher, 'POST', $email.'/verify', ['code' => '123456'])->assertUnprocessable();
            $row->update(['challenge_attempts' => 0]);
            $this->callApi($researcher, 'POST', $email.'/verify', ['code' => '123456'])->assertOk();
            $this->assertSame($address, StaffDestinations::verifiedEmail($nurse->id)->address);
            $this->assertSame($loginAddress, $nurse->fresh()->email);
            $this->callApi($researcher, 'PATCH', $email, ['destination' => 'pr41-changed@example.invalid', 'active' => true])->assertOk();
            $this->assertNull(StaffDestinations::verifiedEmail($nurse->id));
            $this->callApi($researcher, 'DELETE', $email)->assertOk();
            $this->callApi($researcher, 'GET', $registry.'/evidence')->assertOk()->assertDontSee($address);
            $this->callApi($researcher, 'PATCH', $contact, $number)->assertOk();
            $this->assertDatabaseMissing('staff_contact_numbers', ['phone_encrypted' => $fictional]);
            $this->callApi($researcher, 'PATCH', $contact, $number + ['verify' => true])->assertOk();
            $start = ['staff_id' => $nurse->id, 'kind' => 'PEMANTAU', 'starts_at' => '2026-12-01T09:00:00+07:00'];
            $this->callApi($nurse, 'POST', $assignment, $start)->assertForbidden();
            $this->callApi($researcher, 'POST', $assignment, $start)->assertOk();
            $this->callApi($researcher, 'POST', $assignment, $start)->assertConflict();
            $id = $this->callApi($researcher, 'GET', $assignment)->assertOk()->assertJsonPath('data.0.state', 'ACTIVE')->json('data.0.id');
            $this->callApi($patient, 'GET', $api.'/contacts')->assertOk()->assertJsonPath('data.0.phone', $fictional);
            $this->callApi($other, 'GET', $api.'/contacts')->assertOk()->assertJsonCount(0, 'data');
            $this->callApi($researcher, 'POST', $assignment.'/'.$id.'/end')->assertOk();
            $this->callApi($patient, 'GET', $api.'/contacts')->assertOk()->assertJsonCount(0, 'data');
            $this->callApi($researcher, 'GET', $assignment)->assertOk()->assertJsonPath('data.0.state', 'EXPIRED');
            $scheduler = StaffUser::factory()->create();
            $scheduler->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
            $this->callApi($scheduler, 'POST', $assignment.'/'.$id.'/end')->assertConflict();
            $future = array_replace($start, ['starts_at' => '2026-12-01T10:00:00+07:00', 'ends_at' => '2026-12-01T12:00:00+07:00']);
            $this->callApi($scheduler, 'POST', $assignment, $future)->assertOk();
            $this->travel(1)->seconds();
            $bounded = $this->callApi($scheduler, 'GET', $assignment)->assertJsonPath('data.0.state', 'ACTIVE')->json('data.0.id');
            $backup = StaffUser::factory()->create();
            $backup->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PERAWAT_CADANGAN']));
            $this->callApi($scheduler, 'POST', $assignment, array_replace($future, ['kind' => 'CADANGAN']))->assertUnprocessable();
            $this->callApi($scheduler, 'POST', $assignment, array_replace($future, ['staff_id' => $backup->id, 'kind' => 'CADANGAN']))->assertOk();
            $this->callApi($scheduler, 'POST', '/research/synthetic-assignments/'.$other->responden_id.'/'.$bounded.'/end')->assertNotFound();
            $this->callApi($patient, 'GET', $api.'/contacts')->assertJsonCount(1, 'data');
            $phoneRow = DB::table('staff_contact_numbers')->where('staff_id', $nurse->id);
            $ciphertext = $phoneRow->value('phone_encrypted');
            $phoneRow->update(['phone_encrypted' => 'invalid-ciphertext']);
            $this->callApi($patient, 'GET', $api.'/contacts')->assertOk()->assertJsonCount(0, 'data');
            $this->callApi($scheduler, 'GET', $registry)->assertOk()->assertDontSee('invalid-ciphertext');
            $phoneRow->update(['phone_encrypted' => $ciphertext]);
            $this->assertTrue(app(ParticipantAccess::class)->monitoringVisible($nurse, Participant::whereKey($person->id))->exists());
            $this->callApi($scheduler, 'POST', $assignment.'/'.$bounded.'/end')->assertOk();
            $this->assertFalse(app(ParticipantAccess::class)->monitoringVisible($nurse, Participant::whereKey($person->id))->exists());
            $this->callApi($patient, 'GET', $api.'/contacts')->assertJsonCount(0, 'data');

            $scheduled = array_replace($future, ['starts_at' => '2026-12-01T12:00:00+07:00', 'ends_at' => '2026-12-01T14:00:00+07:00']);
            $this->callApi($scheduler, 'POST', $assignment, $scheduled)->assertOk();
            $scheduledId = $this->callApi($scheduler, 'GET', $assignment)->assertJsonPath('data.0.state', 'SCHEDULED')->json('data.0.id');
            $this->callApi($scheduler, 'POST', $assignment, array_replace($scheduled, ['starts_at' => '2026-12-01T11:00:00+07:00']))->assertConflict();
            $this->callApi($scheduler, 'POST', $assignment, array_replace($scheduled, ['starts_at' => '2026-12-01T14:00:00+07:00', 'ends_at' => null]))->assertOk();
            $this->callApi($scheduler, 'POST', $assignment.'/'.$scheduledId.'/end')->assertOk();
            $this->callApi($scheduler, 'GET', $assignment)->assertJsonFragment(['id' => $scheduledId, 'state' => 'EXPIRED']);
            $this->callApi($scheduler, 'POST', $assignment.'/'.$scheduledId.'/end')->assertConflict();
            $this->callApi($patient, 'GET', $api.'/contacts')->assertJsonCount(0, 'data');

            $this->callApi($researcher, 'DELETE', $contact)->assertOk();
            $this->assertDatabaseHas('audit_log', ['aksi' => 'synthetic_directory.assignment_ended', 'entity_id' => (string) $id]);

            $this->callApi($researcher, 'POST', '/research/daily-instruments/publish', [
                'version' => 'SYNTHETIC-UAT-PR28-TEST', 'expected_current_version' => null, 'confirm_publication' => true,
                'approval_reference' => 'SYNTHETIC-UAT-TECHNICAL-ONLY',
                'effective_at' => '2026-12-01T03:01:00.000Z', 'expires_at' => '2026-12-02T12:00:00.000Z',
                'schedule' => ['timezone' => 'Asia/Jakarta', 'first_day' => 1, 'last_day' => 30, 'late_policy' => 'same_day_only'],
                'questions' => [['code' => 'SYNTHETIC_UAT_TEST', 'label' => 'Sintetis', 'required' => false,
                    'options' => [['value' => 'SYNTHETIC', 'label' => 'Sintetis']]]],
            ])->assertCreated();
            $this->travel(2)->minutes();

            $case = (string) Str::uuid();
            DB::table('synthetic_monitoring_cases')->insert(['id' => $case, 'participant_id' => $person->id, 'level' => 'KUNING',
                'date_wib' => '2026-12-01', 'rule_version' => 'SYNTHETIC-MONITORING-V1', 'rules' => '[]',
                'created_at' => '2026-12-01 00:00:00', 'deadline_at' => '2026-12-01 02:00:00', 'repeat_at' => '2026-12-01 04:00:00']);
            $inbox = $this->callApi($patient, 'POST', $api.'/inbox')->assertOk()->assertJsonCount(2, 'data')
                ->assertJsonPath('synthetic_uat', true)->assertJsonMissingPath('research_final')
                ->assertJsonPath('schedule.0.kind', 'VAS_REPEAT')->json('data');
            $items = collect($inbox)->keyBy('kind');
            $this->assertSame(['DAILY', 'HEALTH_ITUES'], $items->keys()->sort()->values()->all());
            $item = $items['DAILY'];
            $this->assertSame('IN_APP_AVAILABLE', $item['delivery_status']);
            $this->assertNull($item['read_at']);
            $this->callApi($patient, 'POST', $api.'/inbox')->assertOk()->assertJsonCount(2, 'data');
            $read = $api.'/inbox/'.$item['id'].'/read';
            $this->callApi($other, 'POST', $read)->assertNotFound();
            $firstRead = $this->callApi($patient, 'POST', $read)->assertOk()->json('data.read_at');
            $this->travel(5)->seconds();
            $this->callApi($patient, 'POST', $read)->assertOk()->assertJsonPath('data.read_at', $firstRead);
            $this->assertDatabaseCount('synthetic_inbox', 2);
            config(['telenapas_notifications.in_app' => false]);
            $this->callApi($patient, 'POST', $api.'/inbox')->assertOk()
                ->assertJsonCount(2, 'data')->assertJsonPath('schedule', []);
            $this->assertDatabaseCount('synthetic_inbox', 2);

            $body = ['submission_id' => (string) Str::uuid(), 'kind' => 'IGD', 'date_wib' => '2026-12-01',
                'place' => 'Fasilitas sintetis', 'reason' => 'Skenario uji'];
            $this->callApi($patient, 'POST', $api.'/incidents', array_replace($body, ['date_wib' => '2026-12-02']))->assertUnprocessable();
            $readmission = array_replace($body, ['kind' => 'RAWAT_INAP', 'submission_id' => (string) Str::uuid()]);
            $this->callApi($patient, 'POST', $api.'/incidents', array_replace($readmission, ['date_wib' => '2026-10-31']))
                ->assertUnprocessable()->assertJsonValidationErrors('date_wib');
            $receipt = $this->callApi($patient, 'POST', $api.'/incidents', $body)->assertCreated()
                ->assertJsonPath('data.verification', 'BELUM_DIVERIFIKASI')->json('data');
            $this->callApi($patient, 'POST', $api.'/incidents', $body)->assertOk()->assertJsonPath('data', $receipt)->assertJsonPath('replayed', true);
            $this->callApi($patient, 'POST', $api.'/incidents', array_replace($body, ['reason' => 'Berbeda']))->assertConflict();
            $this->callApi($other, 'POST', $api.'/incidents', $body)->assertConflict();
            $this->callApi($other, 'GET', $api.'/incidents')->assertOk()->assertJsonCount(0, 'data');
            $this->callApi($patient, 'GET', $research)->assertForbidden();
            $this->callApi($researcher, 'GET', $research)->assertOk()->assertJsonPath('data.0.participant_code', 'SYN-UAT-PR28-A');

            $this->callApi($patient, 'POST', $escalate)->assertForbidden();
            $this->callApi($researcher, 'POST', $escalate)->assertOk()->assertJsonPath('created', 1);
            $this->callApi($researcher, 'POST', $escalate)->assertOk()->assertJsonPath('created', 0);
            $this->callApi($researcher, 'POST', '/research/synthetic-monitoring/'.$case.'/follow-up', ['expected_step' => 0])
                ->assertOk()->assertJsonPath('state', 'DIKONFIRMASI');
            $this->callApi($researcher, 'GET', '/research/synthetic-monitoring')
                ->assertOk()->assertJsonPath('data.0.escalation_reason', 'SLA_EXPIRED_WITHOUT_ACK');
            $this->assertDatabaseCount('synthetic_escalations', 1);
            $this->assertDatabaseCount('synthetic_incidents', 1);
            $this->assertDatabaseCount('notification_deliveries', 0);
            $this->assertDatabaseHas('audit_log', ['aksi' => 'synthetic_incident.submitted', 'entity_id' => $body['submission_id']]);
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
            ['Authorization' => 'Bearer '.$actor->createToken('synthetic-comms', ['api'], now()->addHour())->plainTextToken]);
    }
}
