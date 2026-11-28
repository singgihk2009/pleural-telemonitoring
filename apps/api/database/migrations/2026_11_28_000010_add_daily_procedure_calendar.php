<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('responden', function (Blueprint $table) {
            $table->date('tanggal_tindakan')->nullable();
            $table->unique(['id', 'tanggal_tindakan'], 'responden_procedure_identity');
        });
        Schema::table('entri_harian', function (Blueprint $table) {
            $table->date('tanggal_tindakan')->nullable();
            $table->foreign(['responden_id', 'tanggal_tindakan'], 'entry_procedure_identity')
                ->references(['id', 'tanggal_tindakan'])->on('responden')->restrictOnDelete()->restrictOnUpdate();
        });
        // NULL is reserved for entries recorded using the historical discharge-date calendar.
        DB::statement('ALTER TABLE entri_harian MODIFY COLUMN hari_ke INT GENERATED ALWAYS AS (DATEDIFF(tanggal_wib, COALESCE(tanggal_tindakan, tanggal_pulang))) STORED');
    }

    public function down(): void
    {
        if (DB::table('entri_harian')->whereNotNull('tanggal_tindakan')->exists()
            || DB::table('responden')->whereNotNull('tanggal_tindakan')->exists()) {
            throw new RuntimeException('Removing recorded procedure dates would discard calendar provenance.');
        }
        DB::statement('ALTER TABLE entri_harian MODIFY COLUMN hari_ke INT GENERATED ALWAYS AS (DATEDIFF(tanggal_wib, tanggal_pulang)) STORED');
        Schema::table('entri_harian', function (Blueprint $table) {
            $table->dropForeign('entry_procedure_identity');
            $table->dropColumn('tanggal_tindakan');
        });
        Schema::table('responden', function (Blueprint $table) {
            $table->dropUnique('responden_procedure_identity');
            $table->dropColumn('tanggal_tindakan');
        });
    }
};
