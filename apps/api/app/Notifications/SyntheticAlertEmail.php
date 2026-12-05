<?php

namespace App\Notifications;

use Illuminate\Mail\Mailable;
use Symfony\Component\Mime\Email;

final class SyntheticAlertEmail extends Mailable
{
    public function __construct(private readonly string $messageId, private readonly ?string $level = null) {}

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

        return $this->subject($subject)->html($content)
            ->withSymfonyMessage(function (Email $email) {
                $email->getHeaders()->addIdHeader('Message-ID', $this->messageId);
            });
    }
}
