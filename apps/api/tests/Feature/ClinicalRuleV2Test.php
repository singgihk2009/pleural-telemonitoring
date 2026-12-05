<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\PatientCredential;
use App\Models\ResearchRole;
use App\Models\StaffUser;
use App\Monitoring\ClinicalRuleV2;
use App\Monitoring\MockWhatsAppProvider;
use App\Monitoring\SyntheticWhatsAppOutbox;
use App\Monitoring\WhatsAppCloudApiProvider;
use App\Notifications\SyntheticAlertEmail;
use App\Notifications\SyntheticAlertNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClinicalRuleV2Test extends TestCase
{
    public static function boundaryCases(): array
    {
        return [[0, 'HIJAU'], [39, 'HIJAU'], [40, 'KUNING'], [60, 'KUNING'], [61, 'KUNING'], [69, 'KUNING'], [70, 'MERAH'], [100, 'MERAH']];
    }

    #[DataProvider('boundaryCases')]
    public function test_absolute_vas_boundaries(int $vas, string $expected): void
    {
        $this->assertSame($expected, ClinicalRuleV2::evaluate($vas));
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_vas_is_rejected(mixed $vas): void
    {
        $this->expectException(InvalidArgumentException::class);
        ClinicalRuleV2::evaluate($vas);
    }

    public static function invalidValues(): array
    {
        return [[null], [-1], [101], [40.5], ['40'], [true]];
    }

    public function test_isolated_v2_review_delivery_and_uuid_lifecycle(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        if ($db->getDriverName() !== 'mysql' || ! str_ends_with($schema, '_test')) {
            $this->markTestSkipped('Use disposable MySQL.');
        }
        $env = app()->environment();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        DB::beginTransaction();
        try {
            $this->travelTo(CarbonImmutable::parse('2026-12-02 14:00 UTC'));
            config(['assessment.synthetic_clinical_v2' => true, 'assessment.synthetic_monitoring' => true, 'assessment.synthetic_uat' => true]);
            $this->assertFalse(ClinicalRuleV2::enabled());
            app()->instance('env', 'uat');
            $db->setDatabaseName('telenapas_synthetic_uat_test');
            $staff = StaffUser::factory()->create(['email' => 'researcher@example.invalid']);
            $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
            $other = StaffUser::factory()->create(['email' => 'assessor@example.invalid']);
            $other->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENILAI_HASIL']));
            $recipient = fn ($id, $phone) => ['staff_id' => $id, 'phone' => $phone, 'enabled' => true, 'verified' => true, 'consent' => true, 'levels' => ['KUNING', 'MERAH']];
            config(['whatsapp.synthetic_recipients' => [$recipient($staff->id, '+12025550123'), $recipient($staff->id, '+12025550123'), $recipient($other->id, '+12025550124')]]);
            $recipientPath = '/research/synthetic-whatsapp/recipients';
            $this->api($other, 'GET', $recipientPath)->assertForbidden();
            $settings = ['phone' => '+12025550123', 'enabled' => true, 'verified' => true,
                'consent' => true, 'levels' => ['KUNING', 'MERAH']];
            $this->api($staff, 'POST', $recipientPath.'/'.$staff->id, $settings)->assertOk();
            $this->api($staff, 'GET', $recipientPath)->assertOk()->assertJsonPath('data.0.phone_mask', '••••23')
                ->assertDontSee('+12025550123');
            $this->assertDatabaseHas('audit_log', ['aksi' => 'synthetic_whatsapp.recipient_updated']);
            $this->assertNotSame($settings['phone'], DB::table('synthetic_whatsapp_recipients')->value('phone_encrypted'));

            Http::preventStrayRequests();
            Http::fake(['https://graph.facebook.com/v99.0/123/messages' => Http::response(['messages' => [['id' => 'wamid.synthetic']]])]);
            config(['whatsapp.cloud' => ['enabled' => true, 'graph_version' => 'v99.0', 'phone_id' => '123',
                'token' => 'fixture-token-not-real', 'test_destinations' => ['+12025550123']]]);
            $reference = (string) Str::uuid();
            $generation = (string) Str::uuid();
            try {
                app(WhatsAppCloudApiProvider::class)->send('+12025550123', 'telenapas_alert_red', $reference);
                $this->fail('Suspended Cloud API must reject outbound calls.');
            } catch (\RuntimeException) {
                Http::assertNothingSent();
            }
            config(['telenapas_notifications.whatsapp' => true, 'telenapas_notifications.whatsapp_generation' => $generation,
                'telenapas_notifications.email' => true, 'telenapas_notifications.synthetic_email_staff_ids' => [$staff->id, $other->id]]);
            Mail::fake();
            $this->assertSame('wamid.synthetic', app(WhatsAppCloudApiProvider::class)->send('+12025550123', 'telenapas_alert_red', $reference));
            Http::assertSent(fn ($request) => $request['template']['components'][0]['parameters'] === [['type' => 'text', 'text' => $reference]]);
            $version = 'SYNTHETIC-UAT-PR33-TEST';
            $this->api($staff, 'POST', '/research/daily-instruments/publish', [
                'version' => $version, 'expected_current_version' => null, 'confirm_publication' => true,
                'approval_reference' => 'SYNTHETIC-UAT-TECHNICAL-ONLY',
                'effective_at' => '2026-12-02T14:00:10.000Z', 'expires_at' => '2026-12-03T14:00:00.000Z',
                'schedule' => ['timezone' => 'Asia/Jakarta', 'first_day' => 1, 'last_day' => 30, 'late_policy' => 'same_day_only'],
                'questions' => array_map(fn ($n) => ['code' => 'SYNTHETIC_UAT_Q0'.$n, 'label' => 'Sintetis '.$n, 'required' => false,
                    'options' => [['value' => 'NO', 'label' => 'Tidak'], ['value' => 'YES', 'label' => 'Ya']]], range(1, 8)),
            ])->assertCreated();
            $this->travel(20)->seconds();
            $actors = [];
            foreach ([[0, 100, 0, 'HIJAU'], [40, 0, 0, 'KUNING'], [40, 90, 8, 'KUNING'], [70, 100, 3, 'MERAH']] as $i => [$vas, $baseline, $count, $level]) {
                $actors[$i] = $patient = PatientCredential::factory()->create(['responden_id' => Participant::factory()->create([
                    'kode' => 'SYN-UAT-PR33-'.$i, 'versi_consent' => 'SYNTHETIC-UAT', 'vas_baseline_mm' => $baseline, 'tanggal_pulang' => '2026-12-01',
                ])->id]);
                $status = $this->api($patient, 'GET', '/patient/assessments/status')->assertOk()->json('data');
                $answers = array_map(fn ($q) => ['code' => $q['code'], 'option_id' => $q['options'][1]['id']], array_slice($status['questionnaire']['questions'], 0, $count));
                $body = [
                    'submission_id' => $status['submission_id'], 'version' => $version, 'date_wib' => '2026-12-02',
                    'study_day' => 1, 'calendar_policy' => 'discharge_v1', 'vas_mm' => $vas,
                    'filled_by' => 'PASIEN', 'device_created_at' => '2026-12-02T14:00:20.000Z', 'answers' => $answers,
                ];
                $response = $this->api($patient, 'POST', '/patient/assessments', $body)->assertCreated()
                    ->assertJsonPath('data.clinical_result.level', $level)->assertJsonCount($count, 'data.answers')->json('data');
                $this->api($patient, 'POST', '/patient/assessments', $body)->assertOk()->assertJsonPath('data', $response);
                $this->api($patient, 'GET', '/patient/assessments?submission_id='.$body['submission_id'])->assertOk()->assertJsonPath('data.0', $response);
            }
            $this->assertDatabaseCount('synthetic_monitoring_cases', 4);
            $this->assertDatabaseCount('synthetic_whatsapp_outbox', 3);
            $this->assertDatabaseCount('notification_deliveries', 0);
            $this->assertDatabaseCount('synthetic_notification_events', 3);
            $this->assertDatabaseCount('synthetic_notification_deliveries', 3);
            $this->assertDatabaseMissing('synthetic_notification_deliveries', ['staff_id' => $other->id]);
            Mail::assertNothingSent();
            $dispatcher = app(SyntheticAlertNotifications::class);
            config(['telenapas_notifications.email' => false]);
            $this->assertSame(0, $dispatcher->drainEmail());
            config(['telenapas_notifications.email' => true]);
            $this->assertSame(3, $dispatcher->drainEmail());
            $this->assertSame(0, $dispatcher->drainEmail());
            Mail::assertSentCount(3);
            Mail::assertSent(SyntheticAlertEmail::class, fn ($mail) => $mail->hasTo('researcher@example.invalid'));
            $this->assertSame(3, DB::table('synthetic_notification_deliveries')->where('status', 'SIMULATED')->count());
            $this->assertDatabaseCount('synthetic_notification_events', 3);
            $this->api($other, 'GET', '/research/synthetic-monitoring')->assertForbidden();
            $red = $this->api($staff, 'GET', '/research/synthetic-monitoring')->assertOk()->assertJsonPath('data.0.level', 'MERAH')
                ->assertJsonPath('data.0.deadline_at', '2026-12-02T14:30:20.000000Z')->json('data.0.id');
            $this->api($staff, 'POST', "/research/synthetic-monitoring/{$red}/follow-up", ['expected_step' => 0])->assertOk();
            $this->api($staff, 'GET', '/research/synthetic-monitoring')->assertOk()->assertJsonPath('data.0.contacted_at', null);
            $this->api($staff, 'POST', "/research/synthetic-monitoring/{$red}/contact")->assertCreated();
            $this->api($staff, 'POST', "/research/synthetic-monitoring/{$red}/contact")->assertConflict();
            $yellow = $this->api($actors[1], 'GET', '/patient/synthetic-monitoring')->assertOk()->assertJsonPath('data.repeat', null)->json('data.latest.id');
            $this->api($staff, 'POST', "/research/synthetic-monitoring/{$yellow}/repeat-schedule", ['due_at' => '2026-12-02T18:00:20.000Z'])->assertCreated();
            $this->api($actors[1], 'GET', '/patient/synthetic-monitoring')->assertOk()->assertJsonPath('data.repeat.ready', false);

            $outbox = app(SyntheticWhatsAppOutbox::class);
            $mock = app(MockWhatsAppProvider::class);
            // Legacy pending rows predate the generation column and must remain untouched.
            $legacy = DB::table('synthetic_whatsapp_outbox')->where('case_id', $red)->first();
            DB::table('synthetic_whatsapp_outbox')->where('id', $legacy->id)->update(['dispatch_generation' => null]);
            config(['telenapas_notifications.whatsapp' => false]);
            $this->artisan('telenapas:drain-synthetic-whatsapp')->expectsOutput('Outbound WhatsApp is suspended.')->assertExitCode(0);
            $this->assertSame(0, $outbox->drain($mock));
            $outbox->stage($red, $actors[3]->participant, 'MERAH');
            $this->assertSame(3, DB::table('synthetic_whatsapp_outbox')->where('attempts', 0)->count());
            config(['telenapas_notifications.whatsapp' => true, 'telenapas_notifications.whatsapp_generation' => (string) Str::uuid()]);
            $this->assertSame(0, $outbox->drain($mock));
            config(['telenapas_notifications.whatsapp_generation' => $generation, 'whatsapp.mock_failure' => true]);
            $this->assertSame(2, $outbox->drain($mock));
            $this->assertDatabaseHas('synthetic_whatsapp_outbox', ['id' => $legacy->id, 'status' => 'PENDING', 'attempts' => 0]);
            // Restore only the test fixture so the rest of the existing lifecycle can run.
            DB::table('synthetic_whatsapp_outbox')->where('id', $legacy->id)->update(['dispatch_generation' => $generation, 'attempts' => 1,
                'status' => 'FAILED', 'next_attempt_at' => now()->utc()->addSeconds(30)]);
            $this->assertSame(0, $outbox->drain($mock));
            $this->assertSame(3, DB::table('synthetic_whatsapp_outbox')->where('status', 'FAILED')->count());
            $this->travel(30)->seconds();
            config(['telenapas_notifications.whatsapp' => false, 'whatsapp.mock_failure' => false]);
            $this->assertSame(0, $outbox->drain($mock));
            $this->assertSame(3, DB::table('synthetic_whatsapp_outbox')->where('attempts', 1)->count());
            config(['telenapas_notifications.whatsapp' => true]);
            $this->assertSame(3, $outbox->drain($mock));
            $this->assertSame(0, $outbox->drain($mock));
            $this->assertSame(3, DB::table('synthetic_whatsapp_outbox')->where('status', 'SENT')->count());
            $row = DB::table('synthetic_whatsapp_outbox')->first();
            DB::table('synthetic_whatsapp_outbox')->where('id', $row->id)->update(['provider_message_id' => 'wamid.synthetic']);
            config(['telenapas_notifications.whatsapp' => false]);
            config(['whatsapp.webhook' => ['enabled' => true, 'app_secret' => 'fixture-webhook-secret', 'verify_token' => 'fixture-verify-token']]);
            $webhook = '/api/v1/webhooks/whatsapp';
            $this->get($webhook.'?hub.mode=subscribe&hub.verify_token=fixture-verify-token&hub.challenge=123')->assertOk()->assertContent('123');
            $callback = fn ($status) => json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => [
                'metadata' => ['phone_number_id' => '123'],
                'statuses' => [['id' => 'wamid.synthetic', 'status' => $status, 'timestamp' => (string) now()->timestamp]],
            ]]]]]], JSON_THROW_ON_ERROR);
            $this->call('POST', $webhook, server: ['HTTP_X_HUB_SIGNATURE_256' => 'sha256=wrong'], content: $callback('read'))->assertForbidden();
            foreach (['read', 'read', 'delivered', 'sent'] as $status) {
                $raw = $callback($status);
                $this->call('POST', $webhook,
                    server: ['HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, 'fixture-webhook-secret')],
                    content: $raw)->assertNoContent();
            }
            $this->assertDatabaseHas('synthetic_whatsapp_outbox', ['id' => $row->id, 'status' => 'READ']);
            $this->assertSame(1, DB::table('audit_log')->where('aksi', 'synthetic_whatsapp.status_updated')->count());
            $this->travelTo(CarbonImmutable::parse('2026-12-02 18:00:20 UTC'));
            $this->api($actors[1], 'POST', "/patient/synthetic-monitoring/{$yellow}/repeat", ['submission_id' => (string) Str::uuid(), 'vas' => 100])
                ->assertCreated()->assertJsonPath('data.level', 'TINJAU_MANUAL');
            $this->assertDatabaseCount('entri_harian', 4);
        } finally {
            $this->travelBack();
            app()->instance('env', $env);
            $db->setDatabaseName($schema);
            DB::rollBack();
        }
    }

    private function api($actor, string $method, string $path, array $data = [])
    {
        Auth::forgetGuards();

        return $this->json($method, '/api/v1'.$path, $data,
            ['Authorization' => 'Bearer '.$actor->createToken('synthetic-pr33', ['api'], now()->addHour())->plainTextToken]);
    }
}
