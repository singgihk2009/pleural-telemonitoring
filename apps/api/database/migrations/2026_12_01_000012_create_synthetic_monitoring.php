<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_monitoring_cases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('participant_id')->constrained('responden')->restrictOnDelete();
            $table->foreignUuid('entry_id')->nullable()->unique()->constrained('entri_harian')->restrictOnDelete();
            $table->date('absence_anchor')->nullable();
            $table->unique(['participant_id', 'absence_anchor']);
            $table->date('date_wib');
            $table->string('instrument_version', 40)->nullable();
            $table->string('rule_version', 40);
            $table->string('level', 24);
            $table->json('rules');
            $table->unsignedTinyInteger('baseline')->nullable();
            $table->unsignedTinyInteger('vas')->nullable();
            $table->smallInteger('delta')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('deadline_at')->nullable();
            $table->dateTime('repeat_at')->nullable();
        });
        Schema::create('synthetic_monitoring_events', function (Blueprint $table) {
            $table->foreignUuid('case_id')->constrained('synthetic_monitoring_cases')->restrictOnDelete();
            $table->unsignedTinyInteger('step');
            $table->foreignId('actor_id')->constrained('pengguna')->restrictOnDelete();
            $table->dateTime('created_at');
            $table->primary(['case_id', 'step']);
        });
        Schema::create('synthetic_monitoring_repeats', function (Blueprint $table) {
            $table->foreignUuid('case_id')->primary()->constrained('synthetic_monitoring_cases')->restrictOnDelete();
            $table->uuid('submission_id')->unique();
            $table->unsignedTinyInteger('vas');
            $table->smallInteger('delta')->nullable();
            $table->string('level', 24);
            $table->json('rules');
            $table->dateTime('received_at');
        });
        foreach (['cases', 'events', 'repeats'] as $suffix) {
            foreach (['UPDATE', 'DELETE'] as $op) {
                $table = 'synthetic_monitoring_'.$suffix;
                DB::unprepared("CREATE TRIGGER {$table}_no_{$op} BEFORE {$op} ON {$table} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Immutable synthetic monitoring record'");
            }
        }
    }

    public function down(): void
    {
        if (DB::table('synthetic_monitoring_cases')->exists()) {
            throw new RuntimeException('Synthetic monitoring history must be retained.');
        }
        Schema::dropIfExists('synthetic_monitoring_repeats');
        Schema::dropIfExists('synthetic_monitoring_events');
        Schema::dropIfExists('synthetic_monitoring_cases');
    }
};
