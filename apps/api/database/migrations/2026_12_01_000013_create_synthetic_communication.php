<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_inbox', function (Blueprint $table) {
            $table->char('id', 64)->primary();
            $table->foreignUuid('participant_id')->constrained('responden')->restrictOnDelete();
            $table->string('kind', 30);
            $table->dateTime('due_at');
            $table->dateTime('read_at')->nullable();
            $table->index(['participant_id', 'due_at']);
        });
        Schema::create('synthetic_incidents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('participant_id')->constrained('responden')->restrictOnDelete();
            $table->string('kind', 24);
            $table->date('date_wib');
            $table->string('place', 120);
            $table->string('reason', 320);
            $table->dateTime('received_at');
        });
        Schema::create('synthetic_escalations', function (Blueprint $table) {
            $table->foreignUuid('case_id')->primary()->constrained('synthetic_monitoring_cases')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('pengguna')->restrictOnDelete();
            $table->string('reason', 40);
            $table->dateTime('created_at');
        });
        foreach (['synthetic_incidents', 'synthetic_escalations'] as $table) {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                DB::unprepared("CREATE TRIGGER {$table}_no_{$operation} BEFORE {$operation} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Immutable synthetic communication record'");
            }
        }
    }

    public function down(): void
    {
        foreach (['synthetic_inbox', 'synthetic_incidents', 'synthetic_escalations'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException('Synthetic communication history must be retained.');
            }
        }
        Schema::dropIfExists('synthetic_escalations');
        Schema::dropIfExists('synthetic_incidents');
        Schema::dropIfExists('synthetic_inbox');
    }
};
