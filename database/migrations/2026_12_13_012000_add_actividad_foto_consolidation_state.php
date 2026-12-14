<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columnCount = collect(['es_principal', 'principal_actividad_id'])
            ->filter(fn ($column) => Schema::hasColumn('actividad_fotos', $column))->count();
        if ($columnCount === 1) {
            throw new RuntimeException('actividad_fotos tiene columnas parciales de consolidación; requiere revisión manual.');
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET SESSION lock_wait_timeout = 15');
            DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
            if ($columnCount === 0) {
                DB::statement("ALTER TABLE actividad_fotos
                    ADD COLUMN es_principal TINYINT(1) NOT NULL DEFAULT 0 AFTER orden,
                    ADD COLUMN principal_actividad_id BIGINT UNSIGNED NULL AFTER es_principal,
                    ALGORITHM=INSTANT");
            }
            $indexCount = DB::table('information_schema.statistics')
                ->whereRaw('table_schema = DATABASE()')
                ->where('table_name', 'actividad_fotos')
                ->whereIn('index_name', ['af_principal_lookup_idx', 'af_one_principal_uq'])
                ->distinct()->count('index_name');
            if ($indexCount !== 0 && $indexCount !== 2) {
                throw new RuntimeException('actividad_fotos tiene índices parciales de consolidación; requiere revisión manual.');
            }
            if ($indexCount === 0) {
                DB::statement("ALTER TABLE actividad_fotos
                    ADD INDEX af_principal_lookup_idx (actividad_id, foto_eliminada_at, es_principal, orden, id),
                    ADD UNIQUE INDEX af_one_principal_uq (principal_actividad_id),
                    ALGORITHM=INPLACE, LOCK=NONE");
            }
        } elseif ($columnCount === 0) {
            Schema::table('actividad_fotos', function (Blueprint $table) {
                $table->boolean('es_principal')->default(false)->after('orden');
                // NULL para no principales; actividad_id para la principal. El
                // índice UNIQUE permite muchos NULL y como máximo una principal.
                $table->unsignedBigInteger('principal_actividad_id')->nullable()->after('es_principal');
                $table->index(['actividad_id', 'foto_eliminada_at', 'es_principal', 'orden', 'id'], 'af_principal_lookup_idx');
                $table->unique('principal_actividad_id', 'af_one_principal_uq');
            });
        }

        if (!Schema::hasTable('actividad_foto_consolidaciones')) {
            Schema::create('actividad_foto_consolidaciones', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actividad_id')->unique();
            $table->unsignedBigInteger('actividad_foto_id')->nullable();
            $table->string('clasificacion', 32);
            $table->string('estado', 24);
            $table->char('origen_fingerprint', 64);
            $table->unsignedInteger('intentos')->default(0);
            $table->text('ultimo_error')->nullable();
            $table->json('detalle')->nullable();
            $table->timestamp('resuelto_at')->nullable();
            $table->timestamps();
            $table->index(['estado', 'actividad_id'], 'afc_estado_actividad_idx');
            $table->foreign('actividad_id')->references('id')->on('actividades')->cascadeOnDelete();
            $table->foreign('actividad_foto_id')->references('id')->on('actividad_fotos')->nullOnDelete();
            });
        }

        // No se marca ninguna principal automáticamente en una migración DDL.
        // El comando auditable clasifica y resuelve cada actividad por lotes.
    }

    public function down(): void
    {
        Schema::dropIfExists('actividad_foto_consolidaciones');
        Schema::table('actividad_fotos', function (Blueprint $table) {
            $table->dropUnique('af_one_principal_uq');
            $table->dropIndex('af_principal_lookup_idx');
            $table->dropColumn(['principal_actividad_id', 'es_principal']);
        });
    }
};
