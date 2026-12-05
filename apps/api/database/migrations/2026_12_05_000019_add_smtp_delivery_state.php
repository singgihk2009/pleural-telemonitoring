<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('synthetic_notification_deliveries', function (Blueprint $table) {
            $table->string('mode', 8)->default('array');
            $table->char('recipient_hash', 64)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('claimed_at')->nullable();
            $table->uuid('claim_token')->nullable();
            $table->string('failure_code', 32)->nullable();
            $table->index(['channel', 'mode', 'status', 'next_attempt_at'], 'synthetic_email_work');
        });
    }

    public function down(): void
    {
        if (DB::table('synthetic_notification_deliveries')->where('mode', 'smtp')->orWhere('attempts', '>', 0)->exists()) {
            throw new RuntimeException('Notification delivery evidence must be retained.');
        }
        Schema::table('synthetic_notification_deliveries', function (Blueprint $table) {
            $table->dropIndex('synthetic_email_work');
            $table->dropColumn(['mode', 'recipient_hash', 'attempts', 'next_attempt_at', 'claimed_at', 'claim_token', 'failure_code']);
        });
    }
};
