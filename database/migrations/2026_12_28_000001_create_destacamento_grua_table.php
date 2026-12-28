<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('destacamento_grua', function (Blueprint $table) {
            $table->foreignId('destacamento_id')->constrained('destacamentos')->cascadeOnDelete();
            $table->foreignId('grua_id')->constrained('gruas')->cascadeOnDelete();
            $table->text('ubicacion_corralon')->nullable();
            $table->timestamps();

            $table->unique(['grua_id', 'destacamento_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('destacamento_grua');
    }
};
