<?php

namespace Tests\Unit;

use App\Notifications\SyntheticAlertEmail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SyntheticAlertEmailTest extends TestCase
{
    #[DataProvider('subjects')]
    public function test_templates_distinguish_alert_severity_and_connection_test(?string $level, string $subject): void
    {
        $mail = (new SyntheticAlertEmail('fixture@notifications.invalid', $level))->build();

        $this->assertSame($subject, $mail->subject);
    }

    public static function subjects(): array
    {
        return [
            ['KUNING', 'TeleNapas UAT — Alert kuning, perlu ditinjau'],
            ['MERAH', 'TeleNapas UAT — Alert merah, segera tinjau'],
            [null, 'TeleNapas — uji koneksi email'],
        ];
    }
}
