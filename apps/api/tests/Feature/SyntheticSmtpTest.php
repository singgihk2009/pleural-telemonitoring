<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\ParticipantAssignment;
use App\Models\ResearchRole;
use App\Models\StaffUser;
use App\Monitoring\ClinicalRuleV2;
use App\Monitoring\SyntheticMonitoring;
use App\Notifications\StaffDestinations;
use App\Notifications\SyntheticAlertEmail;
use App\Notifications\SyntheticAlertNotifications;
use Carbon\CarbonImmutable;
use Illuminate\Mail\SentMessage;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Tests\TestCase;

class SyntheticSmtpTest extends TestCase
{
    public function test_smtp_outbox_retries_explicit_rejections_and_quarantines_uncertain_claims(): void
    {
        $db = DB::connection();
        $schema = $db->getDatabaseName();
        if ($db->getDriverName() !== 'mysql' || ! str_ends_with($schema, '_test')) {
            $this->markTestSkipped('Use disposable MySQL.');
        }
        $environment = app()->environment();
        DB::beginTransaction();
        try {
            $now = CarbonImmutable::parse('2026-12-05T03:00:00Z');
            $this->travelTo($now);
            $participant = Participant::factory()->create([
                'kode' => 'SYN-UAT-SMTP', 'versi_consent' => 'SYNTHETIC-UAT', 'kelompok' => 'INTERVENSI',
            ]);
            $researcher = StaffUser::factory()->create(['email' => 'smtp-fixture@example.org']);
            $researcher->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PENELITI_UTAMA']));
            $nurse = StaffUser::factory()->create(['email' => 'unassigned-fixture@example.org']);
            $nurse->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PERAWAT_PEMANTAU']));
            $register = fn (StaffUser $staff, string $address) => DB::table('staff_notification_emails')->insert([
                'staff_id' => $staff->id, 'notification_email' => Crypt::encryptString($address),
                'destination_key' => StaffDestinations::digest($address), 'is_active' => true,
                'verified_at' => now(), 'verified_by' => $researcher->id, 'created_by' => $researcher->id, 'updated_by' => $researcher->id,
            ]);
            $register($researcher, $researcher->email);
            $register($nurse, $nurse->email);
            config([
                'assessment.synthetic_uat' => true, 'assessment.synthetic_monitoring' => true, 'assessment.synthetic_clinical_v2' => true,
                'telenapas_notifications.email' => true, 'telenapas_notifications.email_mode' => 'smtp',
                'telenapas_notifications.smtp_enabled' => true,
                'mail.mailers.telenapas_gmail.username' => 'sender-fixture@example.org',
                'mail.mailers.telenapas_gmail.password' => str_repeat('x', 16),
            ]);
            $worker = app(SyntheticAlertNotifications::class);
            $case = app(SyntheticMonitoring::class)->insert($participant, [
                'date_wib' => '2026-12-05', 'rule_version' => ClinicalRuleV2::VERSION, 'vas' => 70,
            ], 'MERAH', ['ABSOLUTE_VAS'], $now);

            $worker->stage($case, $participant, 'MERAH');
            $this->assertDatabaseCount('synthetic_notification_deliveries', 0);
            app()->instance('env', 'uat');
            $this->assertSame(0, $worker->drainEmail()); // Different database.
            $db->setDatabaseName('telenapas_synthetic_uat_test'); // PDO remains disposable.
            $this->artisan('telenapas:email-config-check')->assertExitCode(0);
            $this->artisan('telenapas:email-smoke '.$researcher->id.' --confirm')->expectsOutput('NOT_AUTHORIZED')->assertExitCode(1);
            $worker->stage($case, $participant, 'MERAH');
            $worker->stage($case, $participant, 'MERAH');
            $this->assertDatabaseCount('synthetic_notification_deliveries', 1);
            $delivery = DB::table('synthetic_notification_deliveries')->first();
            $this->assertSame($researcher->id, $delivery->staff_id);
            $this->assertSame('smtp', $delivery->mode);

            // Deliberately never instantiate a real mailer.
            $pending = Mockery::mock();
            $mailer = Mockery::mock();
            Mail::shouldReceive('mailer')->with('telenapas_gmail')->andReturn($mailer);
            $mailer->shouldReceive('to')->with($researcher->email)->andReturn($pending);
            $pending->shouldReceive('send')->with(Mockery::type(SyntheticAlertEmail::class))->once()
                ->andThrow(new TransportException('Connection could not be established with host "ssl://smtp.gmail.com:465": fixture'));
            $pending->shouldReceive('send')->with(Mockery::type(SyntheticAlertEmail::class))->once()
                ->andThrow(new UnexpectedResponseException('provider diagnostic must not leak', 451));
            $pending->shouldReceive('send')->with(Mockery::type(SyntheticAlertEmail::class))->once()
                ->andThrow(new TransportException('Connection timed out after DATA'));
            $pending->shouldReceive('send')->with(Mockery::type(SyntheticAlertEmail::class))->once()
                ->andReturn(Mockery::mock(SentMessage::class));
            $pending->shouldReceive('send')->with(Mockery::type(SyntheticAlertEmail::class))->once()
                ->andReturn(Mockery::mock(SentMessage::class));
            $this->assertSame(1, $worker->drainEmail());
            $snapshot = $worker->inspect($delivery->id);
            $this->assertSame('PENDING', $snapshot->status);
            $this->assertSame('CONNECTION_FAILED', $snapshot->failure_code);
            $this->assertSame($now->addSeconds(30)->toDateTimeString(), $snapshot->next_attempt_at);
            $this->assertSame(0, $worker->drainEmail());
            $this->travel(30)->seconds();
            $this->assertSame(1, $worker->drainEmail());
            $this->assertSame('TEMPORARY_REFUSAL', $worker->inspect($delivery->id)->failure_code);
            $this->assertSame(0, $worker->drainEmail());
            $this->travel(60)->seconds();
            $this->assertSame(1, $worker->drainEmail());
            $this->assertSame('UNCERTAIN', $worker->inspect($delivery->id)->status);
            $this->assertSame(0, $worker->drainEmail());
            $this->assertFalse($worker->retry($delivery->id, false));
            $this->assertTrue($worker->retry($delivery->id, true));
            $this->assertSame(1, $worker->drainEmail());
            $this->assertSame('ACCEPTED', $worker->inspect($delivery->id)->status);
            $this->assertFalse($worker->retry($delivery->id, true));

            DB::table('synthetic_notification_deliveries')->where('id', $delivery->id)->update([
                'status' => 'PROCESSING', 'claimed_at' => $now->subMinutes(5), 'claim_token' => '7cfba894-c532-4a31-a959-a0a9768d7f8d',
            ]);
            $this->assertSame(0, $worker->drainEmail());
            $this->assertSame('LEASE_EXPIRED', $worker->inspect($delivery->id)->failure_code);
            $this->assertSame('UNCERTAIN', $worker->inspect($delivery->id)->status);
            $this->assertTrue($worker->retry($delivery->id, true));
            DB::table('staff_notification_emails')->where('staff_id', $researcher->id)->update(['is_active' => false]);
            $this->assertSame(1, $worker->drainEmail());
            $this->assertSame('CANCELLED', $worker->inspect($delivery->id)->status);
            DB::table('staff_notification_emails')->where('staff_id', $researcher->id)->update(['is_active' => true]);
            config(['telenapas_notifications.smtp_smoke_enabled' => true]);
            $this->artisan('telenapas:email-smoke '.$researcher->id)->expectsOutput('NOT_AUTHORIZED')->assertExitCode(1);
            $this->artisan('telenapas:email-smoke '.$researcher->id.' --confirm')->expectsOutput('ACCEPTED')->assertExitCode(0);
            $this->assertDatabaseHas('audit_log', ['aksi' => 'synthetic_notification.smtp_smoke']);
            config(['telenapas_notifications.verification_destinations' => [$nurse->email]]);
            $token = $researcher->createToken('smtp-fixture', ['api'], now()->addHour())->plainTextToken;
            $path = '/api/v1/research/synthetic-staff/email/'.$nurse->id;
            $verification = Mockery::mock();
            $mailer->shouldReceive('to')->with($nurse->email)->once()->andReturn($verification);
            $code = null;
            $verification->shouldReceive('send')->once()->andReturnUsing(function (SyntheticAlertEmail $email) use (&$code) {
                $code = (new \ReflectionProperty($email, 'verificationCode'))->getValue($email);

                return Mockery::mock(SentMessage::class);
            });
            $this->postJson($path.'/challenge', [], ['Authorization' => 'Bearer '.$token])
                ->assertOk()->assertExactJson(['synthetic_uat' => true, 'data' => []]);
            $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);
            $this->postJson($path.'/challenge', [], ['Authorization' => 'Bearer '.$token])->assertTooManyRequests();
            $this->postJson($path.'/verify', ['code' => $code], ['Authorization' => 'Bearer '.$token])->assertOk();
            $this->assertDatabaseHas('audit_log', ['aksi' => 'synthetic_directory.email_challenge']);
            $secondCase = app(SyntheticMonitoring::class)->insert($participant, [
                'date_wib' => '2026-12-06', 'rule_version' => ClinicalRuleV2::VERSION, 'vas' => 40,
            ], 'KUNING', ['ABSOLUTE_VAS'], $now);
            $worker->stage($secondCase, $participant, 'KUNING');
            $secondId = DB::table('synthetic_notification_deliveries')->where('case_id', $secondCase)->value('id');
            config(['telenapas_notifications.smtp_enabled' => false]);
            $this->artisan('telenapas:email-config-check')->assertExitCode(1);
            foreach ([30, 60, 120, 240] as $delay) {
                $started = now()->utc();
                $this->assertSame(1, $worker->drainEmail());
                $this->assertSame($started->addSeconds($delay)->toDateTimeString(), $worker->inspect($secondId)->next_attempt_at);
                $this->travel($delay)->seconds();
            }
            $this->assertSame(1, $worker->drainEmail());
            $this->assertSame('FAILED', $worker->inspect($secondId)->status);
            $this->assertSame(5, $worker->inspect($secondId)->attempts);
            $this->assertSame(0, $worker->drainEmail());
            $this->assertTrue($worker->retry($secondId, false));
            config(['telenapas_notifications.smtp_enabled' => true]);
            $pending->shouldReceive('send')->with(Mockery::type(SyntheticAlertEmail::class))->once()
                ->andThrow(new TransportException('Failed to authenticate on SMTP server with username "sensitive fixture".', 535));
            $this->assertSame(1, $worker->drainEmail());
            $this->assertSame('AUTHENTICATION_FAILED', $worker->inspect($secondId)->failure_code);
            $this->assertSame('FAILED', $worker->inspect($secondId)->status);
            $this->assertSame(0, $worker->drainEmail());

            $backup = StaffUser::factory()->create(['email' => 'backup-fixture@example.org']);
            $backup->roles()->attach(ResearchRole::firstOrCreate(['kode' => 'PERAWAT_CADANGAN']));
            ParticipantAssignment::factory()->create(['responden_id' => $participant->id, 'pengguna_id' => $backup->id, 'jenis' => 'CADANGAN']);
            $register($backup, $backup->email);
            DB::table('staff_notification_emails')->where('staff_id', $researcher->id)->update(['is_active' => false, 'verified_at' => null]);
            DB::table('staff_notification_emails')->where('staff_id', $nurse->id)->update(['deleted_at' => now()]);
            $thirdCase = app(SyntheticMonitoring::class)->insert($participant, [
                'date_wib' => '2026-12-07', 'rule_version' => ClinicalRuleV2::VERSION, 'vas' => 70,
            ], 'MERAH', ['ABSOLUTE_VAS'], $now);
            $worker->stage($thirdCase, $participant, 'MERAH');
            $this->assertDatabaseHas('synthetic_notification_deliveries', ['case_id' => $thirdCase, 'staff_id' => $backup->id]);
            $this->assertDatabaseMissing('synthetic_notification_deliveries', ['case_id' => $thirdCase, 'staff_id' => $researcher->id]);
            $summary = DB::table('audit_log')->where('entity_id', $thirdCase)->where('aksi', 'synthetic_notification.recipients_evaluated')->value('metadata_redacted');
            $this->assertEquals(['outcome_code' => 'READY', 'purpose_code' => 'COUNTS_1_1_0'], json_decode($summary, true));
            $backupEmail = '/api/v1/research/synthetic-staff/email/'.$backup->id;
            $headers = ['Authorization' => 'Bearer '.$token];
            $this->patchJson($backupEmail, ['destination' => 'changed@example.org', 'active' => true], $headers)->assertOk();
            $this->assertDatabaseHas('synthetic_notification_deliveries', [
                'case_id' => $thirdCase, 'status' => 'CANCELLED', 'failure_code' => 'DESTINATION_CHANGED',
            ]);
            $this->assertNull(StaffDestinations::verifiedEmail($backup->id));
            $this->assertSame('backup-fixture@example.org', $backup->fresh()->email);
            $this->assertSame(0, $worker->drainEmail());

            DB::table('synthetic_notification_deliveries')->insert([
                'case_id' => $thirdCase, 'staff_id' => $researcher->id, 'channel' => 'email', 'mode' => 'array',
                'status' => 'PENDING', 'created_at' => $now, 'updated_at' => $now,
            ]);
            $arrayId = DB::table('synthetic_notification_deliveries')->where('mode', 'array')->value('id');
            $this->assertFalse($worker->retry($arrayId, true));
            $this->assertSame(0, $worker->drainEmail());
            $this->assertSame('PENDING', $worker->inspect($arrayId)->status);
            DB::table('staff_notification_emails')->update(['is_active' => false, 'deleted_at' => now()]);
            $noRecipientCase = app(SyntheticMonitoring::class)->insert($participant, [
                'date_wib' => '2026-12-08', 'rule_version' => ClinicalRuleV2::VERSION, 'vas' => 70,
            ], 'MERAH', ['ABSOLUTE_VAS'], $now);
            $worker->stage($noRecipientCase, $participant, 'MERAH');
            $this->assertDatabaseMissing('synthetic_notification_deliveries', ['case_id' => $noRecipientCase]);
            $summary = DB::table('audit_log')->where('entity_id', $noRecipientCase)->where('aksi', 'synthetic_notification.recipients_evaluated')->value('metadata_redacted');
            $this->assertEquals(['outcome_code' => 'NO_ELIGIBLE', 'purpose_code' => 'COUNTS_0_0_0'], json_decode($summary, true));
            $this->assertDatabaseHas('audit_log', ['aksi' => 'synthetic_notification.email_claim_expired', 'entity_id' => (string) $delivery->id]);
        } finally {
            $this->travelBack();
            app()->instance('env', $environment);
            $db->setDatabaseName($schema);
            DB::rollBack();
        }
    }
}
