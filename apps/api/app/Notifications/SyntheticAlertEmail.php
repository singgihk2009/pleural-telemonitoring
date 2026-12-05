<?php

namespace App\Notifications;

use Illuminate\Mail\Mailable;
use Symfony\Component\Mime\Email;

final class SyntheticAlertEmail extends Mailable
{
    public function __construct(private readonly string $messageId, private readonly bool $smoke = false) {}

    public function build(): self
    {
        return $this->subject($this->smoke ? 'TeleNapas — uji koneksi email' : 'TeleNapas — pemberitahuan uji')
            ->html($this->smoke
                ? 'Ini adalah uji pengiriman TeleNapas yang diminta operator.'
                : 'Ada pemberitahuan uji TeleNapas. Buka dashboard yang biasa Anda gunakan untuk meninjaunya.')
            ->withSymfonyMessage(function (Email $email) {
                $email->getHeaders()->addIdHeader('Message-ID', $this->messageId);
            });
    }
}
