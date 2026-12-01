<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['synthetic_v2_repeat_schedules' => 'due_at', 'synthetic_v2_contacts' => 'contacted_at'] as $name => $field) {
            Schema::create($name, function (Blueprint $table) use ($field) {
                $table->foreignUuid('case_id')->primary()->constrained('synthetic_monitoring_cases')->restrictOnDelete();
                $table->foreignId('actor_id')->constrained('pengguna')->restrictOnDelete();
                $table->dateTime($field);
            });
            foreach (['UPDATE', 'DELETE'] as $op) {
                DB::unprepared("CREATE TRIGGER {$name}_no_{$op} BEFORE {$op} ON {$name} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Immutable synthetic workflow record'");
            }
        }
        Schema::create('synthetic_whatsapp_outbox', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('case_id')->constrained('synthetic_monitoring_cases')->restrictOnDelete();
            $table->foreignId('recipient_id')->constrained('pengguna')->restrictOnDelete();
            $table->char('destination_key', 64);
            $table->unique(['case_id', 'destination_key']);
            $table->string('template', 40);
            $table->string('status', 16)->default('PENDING');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('provider_message_id', 100)->nullable()->unique();
            $table->dateTime('next_attempt_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        $tables = ['synthetic_whatsapp_outbox', 'synthetic_v2_repeat_schedules', 'synthetic_v2_contacts'];
        foreach ($tables as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Synthetic clinical workflow evidence must be retained.');
            }
        }
        foreach ($tables as $table) {
            Schema::dropIfExists($table);
        }
    }
};
