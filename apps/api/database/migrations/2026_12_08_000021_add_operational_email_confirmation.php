<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_notification_emails', function (Blueprint $table) {
            $table->string('activation_method', 24)->nullable();
        });
        Schema::create('staff_email_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('staff_id')->constrained('pengguna')->restrictOnDelete();
            $table->text('destination');
            $table->char('destination_key', 64);
            $table->foreignId('requested_by')->constrained('pengguna')->restrictOnDelete();
            $table->dateTime('requested_at');
            $table->string('state', 16)->default('PENDING');
            $table->string('otp_hash', 101)->nullable();
            $table->dateTime('otp_expires_at')->nullable();
            $table->unsignedTinyInteger('otp_attempts')->default(0);
            $table->string('activation_method', 24)->nullable();
            $table->uuid('confirmed_reference')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('pengguna')->restrictOnDelete();
            $table->dateTime('confirmed_at')->nullable();
            $table->index(['staff_id', 'state']);
        });
        Schema::create('staff_email_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('change_id')->constrained('staff_email_changes')->restrictOnDelete();
            $table->uuid('reference')->unique();
            $table->foreignId('requested_by')->constrained('pengguna')->restrictOnDelete();
            $table->dateTime('requested_at');
            $table->dateTime('completed_at')->nullable();
            $table->string('outcome', 32)->default('UNCERTAIN');
        });
    }

    public function down(): void
    {
        if (DB::table('staff_email_changes')->exists() || DB::table('staff_email_tests')->exists()) {
            throw new RuntimeException('Operational email evidence must be retained. Roll back the application only.');
        }
        Schema::dropIfExists('staff_email_tests');
        Schema::dropIfExists('staff_email_changes');
        Schema::table('staff_notification_emails', fn (Blueprint $table) => $table->dropColumn('activation_method'));
    }
};
