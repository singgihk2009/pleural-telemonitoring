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
            $table->dateTime('provider_status_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('synthetic_whatsapp_outbox')->whereNotNull('provider_status_at')->exists()) {
            throw new RuntimeException('Synthetic provider evidence must be retained.');
        }
        Schema::table('synthetic_whatsapp_outbox', function (Blueprint $table) {
            $table->dropColumn('provider_status_at');
        });
    }
};
