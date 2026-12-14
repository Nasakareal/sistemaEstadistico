<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $stateColumns = [
            'foto_blob_estado', 'foto_blob_sha256', 'foto_blob_size', 'foto_blob_verificada_at',
            'foto_blob_intentos', 'foto_blob_reintentar_at', 'foto_blob_ultimo_error',
            'foto_local_estado', 'foto_local_eliminada_at', 'foto_thumbnail_blob_estado',
            'foto_thumbnail_blob_sha256', 'foto_thumbnail_blob_size', 'foto_thumbnail_blob_verificada_at',
            'foto_thumbnail_blob_intentos', 'foto_thumbnail_blob_reintentar_at',
            'foto_thumbnail_blob_ultimo_error', 'foto_thumbnail_local_estado',
            'foto_thumbnail_local_eliminada_at', 'foto_zip_local_estado', 'foto_zip_local_eliminada_at',
        ];
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET SESSION lock_wait_timeout = 15');
            DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
        }
        foreach (['actividades', 'actividad_fotos'] as $tableName) {
            $existing = collect($stateColumns)->filter(fn ($column) => Schema::hasColumn($tableName, $column))->count();
            if ($existing !== 0 && $existing !== count($stateColumns)) {
                throw new RuntimeException("{$tableName} tiene un conjunto parcial de columnas del pipeline; requiere revisión manual.");
            }
            if ($existing === 0 && DB::connection()->getDriverName() === 'mysql') {
                // MySQL 8.0.46 puede añadir estas columnas al final mediante
                // INSTANT. MySQL sólo permite LOCK=DEFAULT con este algoritmo;
                // ante cualquier incompatibilidad falla sin reconstruir tabla.
                DB::statement("ALTER TABLE `{$tableName}`
                    ADD COLUMN foto_blob_estado VARCHAR(20) NOT NULL DEFAULT 'referenced',
                    ADD COLUMN foto_blob_sha256 CHAR(64) NULL,
                    ADD COLUMN foto_blob_size BIGINT UNSIGNED NULL,
                    ADD COLUMN foto_blob_verificada_at TIMESTAMP NULL,
                    ADD COLUMN foto_blob_intentos INT UNSIGNED NOT NULL DEFAULT 0,
                    ADD COLUMN foto_blob_reintentar_at TIMESTAMP NULL,
                    ADD COLUMN foto_blob_ultimo_error TEXT NULL,
                    ADD COLUMN foto_local_estado VARCHAR(20) NOT NULL DEFAULT 'pending',
                    ADD COLUMN foto_local_eliminada_at TIMESTAMP NULL,
                    ADD COLUMN foto_thumbnail_blob_estado VARCHAR(20) NOT NULL DEFAULT 'referenced',
                    ADD COLUMN foto_thumbnail_blob_sha256 CHAR(64) NULL,
                    ADD COLUMN foto_thumbnail_blob_size BIGINT UNSIGNED NULL,
                    ADD COLUMN foto_thumbnail_blob_verificada_at TIMESTAMP NULL,
                    ADD COLUMN foto_thumbnail_blob_intentos INT UNSIGNED NOT NULL DEFAULT 0,
                    ADD COLUMN foto_thumbnail_blob_reintentar_at TIMESTAMP NULL,
                    ADD COLUMN foto_thumbnail_blob_ultimo_error TEXT NULL,
                    ADD COLUMN foto_thumbnail_local_estado VARCHAR(20) NOT NULL DEFAULT 'pending',
                    ADD COLUMN foto_thumbnail_local_eliminada_at TIMESTAMP NULL,
                    ADD COLUMN foto_zip_local_estado VARCHAR(20) NOT NULL DEFAULT 'pending',
                    ADD COLUMN foto_zip_local_eliminada_at TIMESTAMP NULL,
                    ALGORITHM=INSTANT");
            } elseif ($existing === 0) {
                Schema::table($tableName, function (Blueprint $table) {
                // Los blobs historicos no deben provocar una verificacion masiva
                // al desplegar. Se consideran referenciados hasta que la cola de
                // verificacion gradual compruebe existencia/integridad.
                $table->string('foto_blob_estado', 20)->default('referenced');
                $table->char('foto_blob_sha256', 64)->nullable();
                $table->unsignedBigInteger('foto_blob_size')->nullable();
                $table->timestamp('foto_blob_verificada_at')->nullable();
                $table->unsignedInteger('foto_blob_intentos')->default(0);
                $table->timestamp('foto_blob_reintentar_at')->nullable();
                $table->text('foto_blob_ultimo_error')->nullable();
                $table->string('foto_local_estado', 20)->default('pending');
                $table->timestamp('foto_local_eliminada_at')->nullable();

                $table->string('foto_thumbnail_blob_estado', 20)->default('referenced');
                $table->char('foto_thumbnail_blob_sha256', 64)->nullable();
                $table->unsignedBigInteger('foto_thumbnail_blob_size')->nullable();
                $table->timestamp('foto_thumbnail_blob_verificada_at')->nullable();
                $table->unsignedInteger('foto_thumbnail_blob_intentos')->default(0);
                $table->timestamp('foto_thumbnail_blob_reintentar_at')->nullable();
                $table->text('foto_thumbnail_blob_ultimo_error')->nullable();
                $table->string('foto_thumbnail_local_estado', 20)->default('pending');
                $table->timestamp('foto_thumbnail_local_eliminada_at')->nullable();

                $table->string('foto_zip_local_estado', 20)->default('pending');
                $table->timestamp('foto_zip_local_eliminada_at')->nullable();
                });
            }

            // Sólo los archivos locales sin destino Blob son trabajo de subida.
            // En producción este conjunto es pequeño (517 originales y 360
            // miniaturas al momento de la auditoría).
            DB::table($tableName)
                ->whereNotNull('foto_path')
                ->where('foto_path', '<>', '')
                ->where(function ($query) {
                    $query->whereNull('foto_blob_path')->orWhere('foto_blob_path', '');
                })
                ->update(['foto_blob_estado' => 'pending']);

            DB::table($tableName)
                ->whereNotNull('foto_thumbnail_path')
                ->where('foto_thumbnail_path', '<>', '')
                ->where(function ($query) {
                    $query->whereNull('foto_thumbnail_blob_path')->orWhere('foto_thumbnail_blob_path', '');
                })
                ->update(['foto_thumbnail_blob_estado' => 'pending']);
        }
    }

    public function down(): void
    {
        $columns = [
            'foto_blob_estado', 'foto_blob_sha256', 'foto_blob_size',
            'foto_blob_verificada_at', 'foto_blob_intentos', 'foto_blob_reintentar_at',
            'foto_blob_ultimo_error', 'foto_local_estado', 'foto_local_eliminada_at',
            'foto_thumbnail_blob_estado', 'foto_thumbnail_blob_sha256',
            'foto_thumbnail_blob_size', 'foto_thumbnail_blob_verificada_at',
            'foto_thumbnail_blob_intentos', 'foto_thumbnail_blob_reintentar_at',
            'foto_thumbnail_blob_ultimo_error', 'foto_thumbnail_local_estado',
            'foto_thumbnail_local_eliminada_at', 'foto_zip_local_estado',
            'foto_zip_local_eliminada_at',
        ];

        foreach (['actividades', 'actividad_fotos'] as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn($columns));
        }
    }
};
