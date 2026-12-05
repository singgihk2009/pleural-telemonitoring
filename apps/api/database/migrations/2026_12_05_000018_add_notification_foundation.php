<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('synthetic_whatsapp_outbox', function (Blueprint $table) {
            $table->uuid('dispatch_generation')->nullable()->index();
        });
        Schema::create('synthetic_notification_events', function (Blueprint $table) {
            $table->foreignUuid('case_id')->primary()->constrained('synthetic_monitoring_cases')->restrictOnDelete();
            $table->dateTime('created_at');
        });
        Schema::create('synthetic_notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('case_id')->constrained('synthetic_notification_events', 'case_id')->restrictOnDelete();
            $table->foreignId('staff_id')->constrained('pengguna')->restrictOnDelete();
            $table->string('channel', 16);
            $table->string('status', 16);
            $table->timestamps();
            $table->unique(['case_id', 'staff_id', 'channel'], 'synthetic_notification_recipient_channel_unique');
            $table->index(['channel', 'status', 'id']);
        });
    }

    public function down(): void
    {
        if (DB::table('synthetic_notification_events')->exists()
            || DB::table('synthetic_whatsapp_outbox')->whereNotNull('dispatch_generation')->exists()) {
            throw new RuntimeException('Notification events and dispatch generations must be retained.');
        }
        Schema::dropIfExists('synthetic_notification_deliveries');
        Schema::dropIfExists('synthetic_notification_events');
        Schema::table('synthetic_whatsapp_outbox', function (Blueprint $table) {
            $table->dropIndex(['dispatch_generation']);
            $table->dropColumn('dispatch_generation');
        });
    }
};
