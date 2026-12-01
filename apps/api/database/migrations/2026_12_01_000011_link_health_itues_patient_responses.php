<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('health_itues_responses', function (Blueprint $table) {
            $table->foreignUuid('responden_id')->nullable()->constrained('responden')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['responden_id', 'version'], 'health_itues_one_response_per_version');
        });
    }

    public function down(): void
    {
        if (DB::table('health_itues_responses')->whereNotNull('responden_id')->exists()) {
            throw new RuntimeException('Removing patient links would lose Health-ITUES provenance.');
        }
        Schema::table('health_itues_responses', function (Blueprint $table) {
            $table->dropForeign(['responden_id']);
            $table->dropUnique('health_itues_one_response_per_version');
            $table->dropColumn('responden_id');
        });
    }
};
