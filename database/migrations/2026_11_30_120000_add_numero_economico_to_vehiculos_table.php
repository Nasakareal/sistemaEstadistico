<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('vehiculos', 'numero_economico')) {
            Schema::table('vehiculos', function (Blueprint $table): void {
                $table->string('numero_economico', 50)->nullable()->after('placas');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vehiculos', 'numero_economico')) {
            Schema::table('vehiculos', function (Blueprint $table): void {
                $table->dropColumn('numero_economico');
            });
        }
    }
};
