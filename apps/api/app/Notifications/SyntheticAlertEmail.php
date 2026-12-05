<?php

namespace App\Notifications;

use Illuminate\Mail\Mailable;

final class SyntheticAlertEmail extends Mailable
{
    public function build(): self
    {
        return $this->subject('TeleNapas — pemberitahuan uji')
            ->html('Ada pemberitahuan uji TeleNapas. Masuk ke dashboard yang biasa Anda gunakan untuk meninjaunya.');
    }
}
