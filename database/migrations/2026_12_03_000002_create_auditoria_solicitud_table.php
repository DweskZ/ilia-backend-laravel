<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditoria_solicitud', function (Blueprint $table) {
            $table->id();
            $table->string('evento');
            $table->uuid('evento_id')->unique();
            $table->foreignId('solicitud_id')->constrained('solicitud')->cascadeOnDelete();
            $table->string('correlation_id', 64)->index();
            $table->timestamp('ocurrido_en');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria_solicitud');
    }
};
