<?php

namespace App\Notifications;

use Illuminate\Mail\Mailable;
use Symfony\Component\Mime\Email;

final class SyntheticAlertEmail extends Mailable
{
    public function __construct(private readonly string $messageId, private readonly ?string $level = null, private readonly ?string $verificationCode = null, private readonly bool $researchFinal = false, private readonly bool $canReviewDashboard = false, private readonly ?string $testReference = null, private readonly int $verificationMinutes = 10) {}

    public function build(): self
    {
        [$subject, $content] = match ($this->level) {
            'KUNING' => [
                'TeleNapas UAT — Alert kuning, perlu ditinjau',
                'Ada alert kuning dalam simulasi TeleNapas. Buka dashboard dan tinjau sesuai alur monitoring.',
            ],
            'MERAH' => [
                'TeleNapas UAT — Alert merah, segera tinjau',
                'Ada alert merah dalam simulasi TeleNapas. Segera buka dashboard dan ikuti alur respons prioritas.',
            ],
            default => [
                'TeleNapas — uji koneksi email',
                'Ini adalah uji pengiriman TeleNapas yang diminta operator.',
            ],
        };

        if ($this->researchFinal) {
            $subject = str_replace('TeleNapas UAT', 'TeleNapas', $subject);
            $content = str_replace('dalam simulasi TeleNapas', 'pada TeleNapas', $content);
            if (! $this->canReviewDashboard) {
                $content = match ($this->level) {
                    'KUNING' => 'Ada alert kuning pada TeleNapas. Hubungi peneliti penanggung jawab melalui kanal koordinasi resmi tim penelitian dan ikuti prosedur pemantauan yang berlaku.',
                    'MERAH' => 'Ada alert merah pada TeleNapas. Segera hubungi peneliti penanggung jawab melalui kanal koordinasi resmi tim penelitian dan ikuti prosedur respons prioritas yang berlaku.',
                    default => $content,
                };
            }
        }

        if ($this->verificationCode !== null) {
            $subject = $this->researchFinal ? 'TeleNapas — Verifikasi alamat notifikasi' : 'TeleNapas — Verifikasi alamat uji';
            $content = 'Kode verifikasi TeleNapas Anda: '.e($this->verificationCode).'. Berlaku '.$this->verificationMinutes.' menit.';
        }

        if ($this->testReference !== null) {
            $content .= ' Referensi: '.e($this->testReference).'. Konfirmasikan penerimaan melalui kanal resmi tim penelitian.';
        }

        return $this->subject($subject)->html($content)
            ->withSymfonyMessage(function (Email $email) {
                $email->getHeaders()->addIdHeader('Message-ID', $this->messageId);
            });
    }
}
