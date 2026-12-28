<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conduce_legalidad_operativos', function (Blueprint $table) {
            $table->foreignId('destacamento_id')->nullable()->constrained('destacamentos')->nullOnDelete();
        });

        DB::update(
            'UPDATE conduce_legalidad_operativos
             SET destacamento_id = (
                 SELECT destacamentos.id
                 FROM users
                 JOIN destacamentos ON destacamentos.id = users.destacamento_id
                 WHERE users.id = conduce_legalidad_operativos.created_by
                   AND users.unidad_id = ?
                   AND destacamentos.unidad_id = ?
             )
             WHERE unidad_id = ?',
            [4, 4, 4]
        );
    }

    public function down(): void
    {
        Schema::table('conduce_legalidad_operativos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('destacamento_id');
        });
    }
};
