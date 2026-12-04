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
            $table->text('synthetic_profile_encrypted')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('responden')->whereNotNull('synthetic_profile_encrypted')->exists()) {
            throw new RuntimeException('Respondent profiles must be retained.');
        }
        Schema::table('responden', function (Blueprint $table) {
            $table->dropColumn('synthetic_profile_encrypted');
        });
    }
};
