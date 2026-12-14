<?php

namespace App\Console\Commands;

use App\Services\Fotos\ActividadFotoPipelineLock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class ProcesarFotosActividadesBlob extends Command
{
    protected $signature = 'actividades:fotos-procesar-blob
        {--limit= : Maximo de operaciones de migracion}
        {--max-seconds= : Tiempo maximo por fase}
        {--memory-mb= : Memoria maxima aproximada}
        {--mostrar=30 : Maximo de rutas a mostrar por fase}';

    protected $description = 'Orquesta migración y limpieza bajo un único candado compartido.';

    public function handle(ActividadFotoPipelineLock $pipelineLock): int
    {
        $lock = $pipelineLock->acquire();
        if ($lock === null) {
            $this->warn('Pipeline de fotos ocupado; se omite esta ejecución.');
            return self::SUCCESS;
        }

        try {
            $common = ['--sin-lock' => true, '--mostrar' => (int) $this->option('mostrar')];
            foreach (['limit' => '--limit', 'max-seconds' => '--max-seconds', 'memory-mb' => '--memory-mb'] as $option => $argument) {
                if ($this->option($option) !== null) {
                    $common[$argument] = (int) $this->option($option);
                }
            }

            $migrationExit = Artisan::call('actividades:fotos-migrar-blob', $common);
            $this->output->write(Artisan::output());

            $cleanupExit = self::SUCCESS;
            if ((bool) config('actividad_fotos.cleanup.enabled', false)) {
                $cleanupArgs = array_merge($common, [
                    '--force' => true,
                    '--limpiar-zips' => true,
                    '--limpiar-cache-pdf' => true,
                    '--limit' => (int) config('actividad_fotos.cleanup.limit', 500),
                ]);
                $cleanupExit = Artisan::call('actividades:fotos-limpiar-locales-blob', $cleanupArgs);
                $this->output->write(Artisan::output());
            } else {
                $this->info('Limpieza omitida: ACTIVIDAD_FOTOS_CLEANUP_ENABLED=false.');
            }

            return $migrationExit === self::SUCCESS && $cleanupExit === self::SUCCESS
                ? self::SUCCESS
                : self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
