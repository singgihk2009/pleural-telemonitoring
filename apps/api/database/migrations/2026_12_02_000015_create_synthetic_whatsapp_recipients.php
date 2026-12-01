<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('synthetic_whatsapp_recipients', function (Blueprint $table) {
            $table->foreignId('staff_id')->primary()->constrained('pengguna')->restrictOnDelete();
            $table->text('phone_encrypted');
            $table->char('phone_digest', 64)->unique();
            $table->boolean('enabled');
            $table->boolean('verified');
            $table->boolean('consent');
            $table->json('levels');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('synthetic_whatsapp_recipients')->exists()) {
            throw new RuntimeException('Synthetic recipient evidence must be retained.');
        }
        Schema::dropIfExists('synthetic_whatsapp_recipients');
    }
};
