<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comunicacion_destinatarios', function (Blueprint $table) {
            $table->timestamp('archivado_at')
                ->nullable()
                ->after('enterado_at')
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('comunicacion_destinatarios', function (Blueprint $table) {
            $table->dropIndex(['archivado_at']);
            $table->dropColumn('archivado_at');
        });
    }
};
