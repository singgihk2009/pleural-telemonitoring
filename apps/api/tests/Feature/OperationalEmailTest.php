<?php

namespace Tests\Feature;

use App\Assessment\ResearchFinal;
use App\Models\Participant;
use App\Models\ParticipantAssignment;
use App\Models\PatientCredential;
use App\Models\ResearchRole;
use App\Models\StaffUser;
use App\Monitoring\ClinicalRuleV2;
use App\Monitoring\SyntheticMonitoring;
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
use Mockery;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Tests\TestCase;

final class OperationalEmailTest extends TestCase
{
    private const PATH = '/api/v1/research/notification-emails';

    public function test_research_final_isolation_hides_operational_email(): void
    {
        $this->getJson(self::PATH, ['X-TeleNapas-Mode' => 'research-final'])->assertStatus(503);
    }

    public function test_administrative_replacement_preserves_routing_until_receipt_is_confirmed(): void
    {
        $this->inFinal(function () {
            $this->getJson(self::PATH)->assertUnauthorized();
            $admin = $this->staff('ADMIN_IT');
            $researcher = $this->staff('PENELITI_UTAMA');
            $nurse = $this->staff('PERAWAT_PEMANTAU');
            $backup = $this->staff('PERAWAT_CADANGAN');
            $otherResearcher = $this->staff('PENELITI_UTAMA');
            $this->callAs($researcher, 'PATCH', self::PATH.'/'.$otherResearcher->id, [
                'destination' => $otherResearcher->email, 'recipient_authorized' => true,
            ])->assertForbidden();
            $mixed = $this->staff('PENILAI_HASIL', 'PENELITI_UTAMA', 'PERAWAT_PEMANTAU');
            $legacy = 'legacy-fixture@example.invalid';
            $next = 'replacement-fixture@example.invalid';
            DB::table('staff_notification_emails')->insert([
                'staff_id' => $nurse->id, 'notification_email' => Crypt::encryptString($legacy),
                'destination_key' => StaffDestinations::digest($legacy), 'is_active' => true, 'verified_at' => now()->utc(),
                'verified_by' => $admin->id, 'created_by' => $admin->id, 'updated_by' => $admin->id,
            ]);
            foreach ([$researcher, $backup] as $target) {
                $this->stage($researcher, $target, $target->email);
            }
            $this->stage($admin, $nurse, $next);
            $this->assertSame($legacy, StaffDestinations::verifiedEmail($nurse->id)->address);
            $this->callAs($nurse, 'GET', self::PATH)->assertOk()->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.staff_id', $nurse->id)->assertJsonPath('data.0.can_manage', false)
                ->assertJsonPath('data.0.pending.email', $next);
            $this->callAs($nurse, 'PATCH', self::PATH.'/'.$backup->id)->assertForbidden();
            $this->callAs($nurse, 'POST', self::PATH.'/'.$nurse->id.'/confirm')->assertForbidden();
            $this->callAs($mixed, 'GET', self::PATH)->assertForbidden();
            $patient = PatientCredential::factory()->create();
            $this->callAs($patient, 'PATCH', self::PATH.'/'.$nurse->id)->assertForbidden();
            $this->callAs($researcher, 'PATCH', '/api/v1/research/synthetic-staff/email/'.$nurse->id)->assertNotFound();

            $pending = DB::table('staff_email_changes')->where('staff_id', $nurse->id)->first();
            $path = self::PATH.'/'.$nurse->id;
            $body = ['change_id' => $pending->id];
            $this->callAs($researcher, 'POST', $path.'/test', ['change_id' => (string) Str::uuid()])->assertConflict();
            $this->callAs($researcher, 'POST', $path.'/confirm', $body + [
                'reference' => (string) Str::uuid(), 'recipient_confirmed' => true,
            ])->assertConflict();

            $mailer = Mockery::mock();
            $mailbox = Mockery::mock();
            Mail::shouldReceive('mailer')->with('telenapas_gmail')->twice()->andReturn($mailer);
            $mailer->shouldReceive('to')->with($next)->twice()->andReturn($mailbox);
            $mailbox->shouldReceive('send')->once()->andThrow(new UnexpectedResponseException('PRIVATE SMTP fixture message', 550));
            $message = null;
            $mailbox->shouldReceive('send')->once()->andReturnUsing(function (SyntheticAlertEmail $value) use (&$message) {
                $message = $this->html($value);

                return Mockery::mock(SentMessage::class);
            });

            $this->callAs($researcher, 'POST', $path.'/test', $body)->assertStatus(503)
                ->assertExactJson(['outcome' => 'PERMANENT_REFUSAL', 'retry_after' => 60]);
            $failedRef = DB::table('staff_email_tests')->value('reference');
            $this->callAs($researcher, 'POST', $path.'/confirm', $body + [
                'reference' => $failedRef, 'recipient_confirmed' => true,
            ])->assertConflict();
            $this->callAs($admin, 'POST', $path.'/test', $body)->assertTooManyRequests()->assertHeader('Retry-After', '60');
            $this->travel(61)->seconds();
            $this->callAs($researcher, 'POST', $path.'/test', $body)->assertOk()->assertJsonPath('outcome', 'ACCEPTED');
            $reference = DB::table('staff_email_tests')->latest('id')->value('reference');
            $this->assertStringContainsString($reference, $message);
            $this->assertSame($legacy, StaffDestinations::verifiedEmail($nurse->id)->address);
            $this->callAs($admin, 'POST', $path.'/confirm', $body + ['reference' => $reference])->assertUnprocessable();
            $this->callAs($admin, 'POST', $path.'/confirm', $body + [
                'reference' => $failedRef, 'recipient_confirmed' => true,
            ])->assertConflict();
            $otherChange = DB::table('staff_email_changes')->where('staff_id', $backup->id)->value('id');
            $this->callAs($admin, 'POST', self::PATH.'/'.$backup->id.'/confirm', [
                'change_id' => $otherChange, 'reference' => $reference, 'recipient_confirmed' => true,
            ])->assertConflict();
            $participant = Participant::factory()->create();
            ParticipantAssignment::factory()->create([
                'responden_id' => $participant->id, 'pengguna_id' => $nurse->id, 'jenis' => 'PEMANTAU',
                'mulai_pada' => now()->subHour(),
            ]);
            $this->enableFixtureCollection();
            $oldCase = $this->stageCase($participant, 40);
            $this->assertDatabaseHas('synthetic_notification_deliveries', [
                'case_id' => $oldCase, 'recipient_hash' => StaffDestinations::digest($legacy), 'status' => 'PENDING',
            ]);

            $confirmation = $body + ['reference' => $reference, 'recipient_confirmed' => true];
            $this->callAs($admin, 'POST', $path.'/confirm', $confirmation)->assertOk();
            $this->callAs($admin, 'POST', $path.'/confirm', $confirmation)->assertConflict();
            $this->assertSame($next, StaffDestinations::verifiedEmail($nurse->id)->address);
            $this->assertSame('ADMIN_CONFIRMED', StaffDestinations::verifiedEmail($nurse->id)->activation_method);
            $this->assertDatabaseHas('staff_email_changes', ['id' => $pending->id, 'state' => 'ACTIVATED',
                'activation_method' => 'ADMIN_CONFIRMED', 'confirmed_by' => $admin->id, 'confirmed_reference' => $reference]);
            foreach (['test_requested', 'test_processed', 'receipt_confirmed', 'destination_activated', 'destination_replaced'] as $event) {
                $this->assertDatabaseHas('audit_log', ['aksi' => 'synthetic_directory.operational_email_'.$event]);
            }
            $this->assertDatabaseHas('synthetic_notification_deliveries', [
                'case_id' => $oldCase, 'status' => 'CANCELLED', 'failure_code' => 'DESTINATION_CHANGED',
            ]);
            $yellow = $this->stageCase($participant, 69);
            $red = $this->stageCase($participant, 70);
            foreach ([$yellow, $red] as $case) {
                $this->assertDatabaseHas('synthetic_notification_deliveries', [
                    'case_id' => $case, 'recipient_hash' => StaffDestinations::digest($next), 'status' => 'PENDING',
                ]);
            }
            $green = $this->stageCase($participant, 39);
            $this->assertDatabaseMissing('synthetic_notification_deliveries', ['case_id' => $green]);
            $this->callAs($admin, 'POST', $path.'/deactivate', ['destination' => $next, 'confirmed' => true])->assertOk();
            $this->assertNull(StaffDestinations::verifiedEmail($nurse->id));
            $this->assertDatabaseHas('synthetic_notification_deliveries', ['case_id' => $yellow, 'status' => 'CANCELLED']);
            $afterDeactivation = $this->stageCase($participant, 100);
            $this->assertDatabaseMissing('synthetic_notification_deliveries', ['case_id' => $afterDeactivation]);
        });
    }

    public function test_otp_resend_expiry_attempt_limit_and_activation(): void
    {
        $this->inFinal(function () {
            $admin = $this->staff('ADMIN_IT');
            $nurse = $this->staff('PERAWAT_CADANGAN');
            $this->stage($admin, $nurse, $nurse->email);
            $id = DB::table('staff_email_changes')->where('staff_id', $nurse->id)->value('id');
            $body = ['change_id' => $id];
            $path = self::PATH.'/'.$nurse->id;
            $codes = [];
            $mailer = Mockery::mock();
            $mailbox = Mockery::mock();
            Mail::shouldReceive('mailer')->with('telenapas_gmail')->times(4)->andReturn($mailer);
            $mailer->shouldReceive('to')->with($nurse->email)->times(4)->andReturn($mailbox);
            $mailbox->shouldReceive('send')->times(4)->andReturnUsing(function (SyntheticAlertEmail $message) use (&$codes) {
                $html = $this->html($message);
                $this->assertStringContainsString('60 menit', $html);
                preg_match('/\b[0-9]{6}\b/', $html, $matches);
                $codes[] = $matches[0];

                return Mockery::mock(SentMessage::class);
            });

            $this->callAs($admin, 'POST', $path.'/otp', $body)->assertOk();
            $this->callAs($admin, 'POST', $path.'/otp', $body)->assertTooManyRequests();
            $this->travel(61)->seconds();
            $this->callAs($admin, 'POST', $path.'/otp', $body)->assertOk();
            $this->assertNotSame($codes[0], $codes[1]);
            $this->callAs($admin, 'POST', $path.'/verify', $body + ['code' => $codes[0]])->assertUnprocessable();
            $this->travel(60)->minutes();
            $this->callAs($admin, 'POST', $path.'/verify', $body + ['code' => $codes[1]])->assertUnprocessable();
            $this->callAs($admin, 'POST', $path.'/otp', $body)->assertOk();
            $incorrect = $codes[2] === '123456' ? '654321' : '123456';
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $this->callAs($admin, 'POST', $path.'/verify', $body + ['code' => $incorrect])->assertUnprocessable();
            }
            $this->callAs($admin, 'POST', $path.'/verify', $body + ['code' => $codes[2]])->assertUnprocessable();
            $this->travel(61)->seconds();
            $this->callAs($admin, 'POST', $path.'/otp', $body)->assertOk();
            $this->callAs($admin, 'POST', $path.'/verify', $body + ['code' => $codes[3]])->assertOk();
            $this->callAs($admin, 'POST', $path.'/verify', $body + ['code' => $codes[3]])->assertConflict();
            $this->assertSame('OTP_VERIFIED', StaffDestinations::verifiedEmail($nurse->id)->activation_method);
        });
    }

    public function test_hourly_send_quota_is_shared_by_operators(): void
    {
        $this->inFinal(function () {
            $admin = $this->staff('ADMIN_IT');
            $researcher = $this->staff('PENELITI_UTAMA');
            $nurse = $this->staff('PERAWAT_PEMANTAU');
            $this->stage($admin, $nurse, $nurse->email);
            $change = DB::table('staff_email_changes')->where('staff_id', $nurse->id)->value('id');
            $path = self::PATH.'/'.$nurse->id.'/test';
            $mailer = Mockery::mock();
            $mailbox = Mockery::mock();
            Mail::shouldReceive('mailer')->with('telenapas_gmail')->times(5)->andReturn($mailer);
            $mailer->shouldReceive('to')->with($nurse->email)->times(5)->andReturn($mailbox);
            $mailbox->shouldReceive('send')->times(5)->andReturn(Mockery::mock(SentMessage::class));
            for ($i = 0; $i < 5; $i++) {
                $this->callAs($admin, 'POST', $path, ['change_id' => $change])->assertOk();
                $this->travel(61)->seconds();
            }
            $response = $this->callAs($researcher, 'POST', $path, ['change_id' => $change])
                ->assertTooManyRequests()->assertHeader('Retry-After');
            $this->assertGreaterThan(3000, (int) $response->headers->get('Retry-After'));
            $this->assertDatabaseCount('staff_email_tests', 5);
        });
    }

    private function enableFixtureCollection(): void
    {
        $proof = ['version' => '1.0', 'approval_reference' => 'FR-EMAIL-FIXTURE',
            'definition_sha256' => hash_file('sha256', resource_path('instruments/health-itues-v1.0.json')),
            'contract_sha256' => hash_file('sha256', resource_path('instruments/health-itues-response-v1.json'))];
        config(['research_final.collection' => true, 'research_final.health_itues_reference' => $proof['approval_reference'],
            'research_final.approved' => ['health-itues' => ResearchFinal::digest($proof),
                'daily' => str_repeat('a', 64), 'EDU-01' => str_repeat('b', 64), 'EDU-02' => str_repeat('c', 64)]]);
        DB::table('audit_log')->insert([
            'aksi' => ResearchFinal::ATTESTATION, 'entity_type' => 'research_final',
            'entity_id' => ResearchFinal::attestationId(), 'terjadi_pada' => now(),
        ]);
        $this->assertTrue(ResearchFinal::active());
    }

    private function stageCase(Participant $participant, int $vas): string
    {
        $now = CarbonImmutable::now('UTC');
        $level = ClinicalRuleV2::evaluate($vas);
        $case = app(SyntheticMonitoring::class)->insert($participant, [
            'date_wib' => $now->toDateString(), 'rule_version' => ClinicalRuleV2::VERSION, 'vas' => $vas,
        ], $level, ['ABSOLUTE_VAS'], $now);
        app(SyntheticAlertNotifications::class)->stage($case, $participant, $level);

        return $case;
    }

    private function inFinal(callable $test): void
    {
        if (! getenv('TELENAPAS_FINAL_DISPOSABLE_TESTS')) {
            $this->markTestSkipped('Requires the separate disposable Research Final MySQL instance.');
        }
        $this->assertSame(ResearchFinal::DATABASE, DB::connection()->getDatabaseName());
        $this->assertSame(0, DB::table('responden')->count());
        DB::beginTransaction();
        try {
            app()->instance('env', 'research-final');
            config([
                'app.debug' => false, 'research_final.enabled' => true, 'research_final.collection' => false,
                'research_final.mysql_uuid' => DB::selectOne('SELECT @@server_uuid AS id')->id,
                'telenapas_notifications.email' => true, 'telenapas_notifications.email_mode' => 'smtp',
                'telenapas_notifications.smtp_enabled' => true, 'telenapas_notifications.smtp_smoke_enabled' => false,
                'telenapas_notifications.verification_destinations' => [],
                'mail.mailers.telenapas_gmail.username' => 'sender@example.invalid',
                'mail.mailers.telenapas_gmail.password' => str_repeat('x', 16),
            ]);
            $this->assertTrue(ResearchFinal::enabled());
            $test();
        } finally {
            $this->travelBack();
            DB::rollBack();
        }
    }

    private function staff(string ...$roles): StaffUser
    {
        $staff = StaffUser::factory()->create();
        foreach ($roles as $role) {
            $staff->roles()->attach(ResearchRole::firstOrCreate(['kode' => $role]));
        }

        return $staff;
    }

    private function stage(StaffUser $actor, StaffUser $target, string $address): void
    {
        $this->callAs($actor, 'PATCH', self::PATH.'/'.$target->id, [
            'destination' => $address, 'recipient_authorized' => true,
        ])->assertOk();
    }

    private function callAs($actor, string $method, string $path, array $body = [])
    {
        Auth::forgetGuards();
        $token = $actor->createToken('operational-email-fixture', ['api'], now()->addHours(2));

        return $this->json($method, $path, $body, ['Authorization' => 'Bearer '.$token->plainTextToken]);
    }

    private function html(SyntheticAlertEmail $email): string
    {
        return (new \ReflectionProperty(SyntheticAlertEmail::class, 'html'))->getValue($email->build());
    }
}
