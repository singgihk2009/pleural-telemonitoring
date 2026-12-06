<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_notification_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->unique()->constrained('pengguna')->restrictOnDelete();
            $table->text('notification_email');
            $table->char('destination_key', 64)->unique();
            $table->boolean('is_active')->default(false);
            $table->dateTime('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('pengguna')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('pengguna')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('pengguna')->restrictOnDelete();
            $table->string('challenge_hash')->nullable();
            $table->dateTime('challenge_expires_at')->nullable();
            $table->unsignedTinyInteger('challenge_attempts')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('staff_contact_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staff_id')->unique()->constrained('pengguna')->restrictOnDelete();
            $table->text('phone_encrypted');
            $table->char('destination_key', 64)->unique();
            $table->boolean('is_active')->default(false);
            $table->dateTime('verified_at')->nullable();
            $table->unsignedSmallInteger('priority')->default(10);
            $table->string('availability', 120)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::table('synthetic_notification_deliveries', function (Blueprint $table) {
            $table->foreignId('notification_email_id')->nullable()->constrained('staff_notification_emails')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('staff_notification_emails')->exists() || DB::table('staff_contact_numbers')->exists()
            || DB::table('synthetic_notification_deliveries')->whereNotNull('notification_email_id')->exists()) {
            throw new RuntimeException('Staff notification and contact evidence must be retained.');
        }
        Schema::table('synthetic_notification_deliveries', fn (Blueprint $table) => $table->dropConstrainedForeignId('notification_email_id'));
        Schema::dropIfExists('staff_contact_numbers');
        Schema::dropIfExists('staff_notification_emails');
    }
};
