<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET SESSION lock_wait_timeout = 15');
            DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
            $names = ['af_blob_queue_idx', 'af_thumb_queue_idx', 'af_blob_clean_idx', 'af_thumb_clean_idx',
                'af_zip_queue_idx', 'af_zip_path_idx', 'af_local_path_idx', 'af_thumb_local_path_idx'];
            $existing = DB::table('information_schema.statistics')
                ->whereRaw('table_schema = DATABASE()')
                ->where('table_name', 'actividad_fotos')->whereIn('index_name', $names)
                ->distinct()->count('index_name');
            if ($existing === count($names)) return;
            if ($existing !== 0) {
                throw new RuntimeException('actividad_fotos tiene índices parciales del pipeline; requiere revisión manual.');
            }
            // InnoDB construye cada grupo de índices en una sola pasada y sin
            // bloquear DML. Si el motor no soporta LOCK=NONE la migración falla
            // de forma segura, en vez de degradar silenciosamente a un table lock.
            DB::statement("ALTER TABLE actividad_fotos
                ADD INDEX af_blob_queue_idx (foto_blob_estado, foto_blob_reintentar_at, id),
                ADD INDEX af_thumb_queue_idx (foto_thumbnail_blob_estado, foto_thumbnail_blob_reintentar_at, id),
                ADD INDEX af_blob_clean_idx (foto_blob_estado, foto_local_estado, id),
                ADD INDEX af_thumb_clean_idx (foto_thumbnail_blob_estado, foto_thumbnail_local_estado, id),
                ADD INDEX af_zip_queue_idx (foto_zip_local_estado, id),
                ADD INDEX af_zip_path_idx (foto_archivo_zip_path),
                ADD INDEX af_local_path_idx (foto_path),
                ADD INDEX af_thumb_local_path_idx (foto_thumbnail_path),
                ALGORITHM=INPLACE, LOCK=NONE");
            return;
        }

        Schema::table('actividad_fotos', function (Blueprint $table) {
            $table->index(['foto_blob_estado', 'foto_blob_reintentar_at', 'id'], 'af_blob_queue_idx');
            $table->index(['foto_thumbnail_blob_estado', 'foto_thumbnail_blob_reintentar_at', 'id'], 'af_thumb_queue_idx');
            $table->index(['foto_blob_estado', 'foto_local_estado', 'id'], 'af_blob_clean_idx');
            $table->index(['foto_thumbnail_blob_estado', 'foto_thumbnail_local_estado', 'id'], 'af_thumb_clean_idx');
            $table->index(['foto_zip_local_estado', 'id'], 'af_zip_queue_idx');
            $table->index('foto_archivo_zip_path', 'af_zip_path_idx');
            $table->index('foto_path', 'af_local_path_idx');
            $table->index('foto_thumbnail_path', 'af_thumb_local_path_idx');
        });

    }

    public function down(): void
    {
        Schema::table('actividad_fotos', function (Blueprint $table) {
            foreach (['af_blob_queue_idx', 'af_thumb_queue_idx', 'af_blob_clean_idx', 'af_thumb_clean_idx', 'af_zip_queue_idx', 'af_zip_path_idx', 'af_local_path_idx', 'af_thumb_local_path_idx'] as $index) {
                $table->dropIndex($index);
            }
        });

    }
};
