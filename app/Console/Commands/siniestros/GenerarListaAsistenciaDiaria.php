<?php

namespace App\Console\Commands\siniestros;

use App\Services\Siniestros\ListaAsistenciaService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class GenerarListaAsistenciaDiaria extends Command
{
    protected $signature = 'siniestros:generar-lista-asistencia {--fecha= : Fecha de servicio YYYY-MM-DD}';
    protected $description = 'Genera la lista de asistencia de Siniestros para el día siguiente';

    public function handle(ListaAsistenciaService $service): int
    {
        $tz = 'America/Mexico_City';
        $fecha = $this->option('fecha')
            ? Carbon::parse((string) $this->option('fecha'), $tz)->toDateString()
            : now($tz)->addDay()->toDateString();

        $ruta = $service->generar($fecha);
        $this->info('Lista de asistencia generada: ' . $ruta);

        return Command::SUCCESS;
    }
}
