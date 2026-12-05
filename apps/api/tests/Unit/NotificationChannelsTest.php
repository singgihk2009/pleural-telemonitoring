<?php

namespace Tests\Unit;

use App\Notifications\NotificationChannels;
use Tests\TestCase;

class NotificationChannelsTest extends TestCase
{
    public function test_whatsapp_requires_both_the_channel_flag_and_explicit_activation_generation(): void
    {
        $generation = '3d1bf027-7f66-4bc7-966f-d77f194c3351';
        config(['telenapas_notifications.whatsapp' => false, 'telenapas_notifications.whatsapp_generation' => $generation]);
        $this->assertNull(NotificationChannels::whatsappGeneration());
        config(['telenapas_notifications.whatsapp' => true, 'telenapas_notifications.whatsapp_generation' => 'not-a-generation']);
        $this->assertNull(NotificationChannels::whatsappGeneration());
        config(['telenapas_notifications.whatsapp_generation' => $generation]);
        $this->assertSame($generation, NotificationChannels::whatsappGeneration());
    }
}
