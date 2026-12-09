<?php

namespace App\Services\Siniestros;

use App\Models\Personal;
use App\Services\EstadoFuerzaService;
use App\Services\TurnoService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ListaAsistenciaService
{
    private const UNIDAD_SINIESTROS_ID = 1;
    private const DIRECTORIO = 'cortes/listas_asistencia_siniestros';

    protected TurnoService $turnoService;
    protected EstadoFuerzaService $estadoFuerzaService;

    public function __construct(TurnoService $turnoService, EstadoFuerzaService $estadoFuerzaService)
    {
        $this->turnoService = $turnoService;
        $this->estadoFuerzaService = $estadoFuerzaService;
    }

    public function generar(string $fecha): string
    {
        $datos = $this->construirDatos($fecha);
        $pdf = Pdf::loadView('admin.settings.estadisticas_siniestros.lista_asistencia.pdf', $datos)
            ->setPaper('letter', 'landscape')
            ->setOptions([
                'dpi' => 110,
                'defaultFont' => 'DejaVu Sans',
                'isRemoteEnabled' => false,
                'chroot' => base_path(),
            ]);

        $disk = Storage::disk('local');
        $disk->makeDirectory(self::DIRECTORIO);
        $ruta = $this->rutaRelativa($datos['fecha']->toDateString());
        $disk->put($ruta, $pdf->output());

        return $ruta;
    }

    public function construirDatos(string $fecha): array
    {
        try {
            $fechaServicio = Carbon::createFromFormat('Y-m-d', $fecha, 'America/Mexico_City')->startOfDay();
        } catch (\Throwable $e) {
            throw new RuntimeException('La fecha de servicio no es válida.');
        }

        if (!$fechaServicio || $fechaServicio->format('Y-m-d') !== $fecha) {
            throw new RuntimeException('La fecha de servicio no es válida.');
        }

        $momentoCentral = $fechaServicio->copy()->setTime(12, 0);
        $turnoActivo = $this->turnoService->turnoActivoEn($momentoCentral);

        if (!$turnoActivo) {
            throw new RuntimeException('No existe un turno operativo configurado para la fecha seleccionada.');
        }

        $personal = Personal::query()
            ->with([
                'turno:id,nombre,slug,tipo_rol,ciclo_inicio,trabajo_horas,descanso_horas',
                'incidencias.tipo:id,nombre',
                'user:id,name',
                'user.roles:id,name',
            ])
            ->where('unidad_id', self::UNIDAD_SINIESTROS_ID)
            ->whereRaw("UPPER(TRIM(COALESCE(estatus, ''))) = ?", ['ACTIVO'])
            ->where(function ($query) use ($fechaServicio) {
                $query->whereNull('fecha_baja')
                    ->orWhereDate('fecha_baja', '>', $fechaServicio->toDateString());
            })
            ->orderBy('ap_paterno')
            ->orderBy('ap_materno')
            ->orderBy('nombre')
            ->get();

        $operativo = $personal
            ->filter(fn (Personal $elemento) => $this->debeAparecerEnOperativo($elemento, $fechaServicio, (int) $turnoActivo->id))
            ->map(fn (Personal $elemento) => $this->fila($elemento, $fechaServicio, 'operativo'))
            ->sortBy(fn (array $fila) => $this->claveOrdenFila($fila), SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $licencias = $personal
            ->filter(fn (Personal $elemento) => $this->esTurnoLicencias($elemento))
            ->map(fn (Personal $elemento) => $this->fila($elemento, $fechaServicio, 'licencias'))
            ->sortBy('orden_nombre', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $filas = $operativo->concat($licencias)->values()->map(function (array $fila, int $indice) {
            $fila['numero'] = $indice + 1;
            return $fila;
        });

        $subdirector = $personal->first(fn (Personal $elemento) => $this->esSubdirectorFirmante($elemento));

        return [
            'fecha' => $fechaServicio,
            'fechaFin' => $fechaServicio->copy()->addDay(),
            'turno' => trim((string) ($turnoActivo->nombre ?? '')),
            'diaSemana' => $this->diaSemana($fechaServicio),
            'periodoTexto' => $this->periodoTexto($fechaServicio),
            'operativo' => $filas->where('seccion', 'operativo')->values(),
            'licencias' => $filas->where('seccion', 'licencias')->values(),
            'total' => $filas->count(),
            'firmaNombre' => $subdirector ? $subdirector->nombre_completo : 'JULIO ERNESTO BAUTISTA JIMENEZ',
            'firmaCargo' => 'SUBDIRECTOR DE ATENCIÓN A SINIESTROS',
            'logoSsp' => public_path('img/SSP_horizontal.png'),
            'logoGuardia' => public_path('img/guardiacivil.png'),
            'generadoEn' => now('America/Mexico_City'),
        ];
    }

    public function rutaRelativa(string $fecha): string
    {
        return self::DIRECTORIO . '/lista_asistencia_' . $fecha . '.pdf';
    }

    public function directorio(): string
    {
        return self::DIRECTORIO;
    }

    protected function debeAparecerEnOperativo(Personal $personal, Carbon $fecha, int $turnoActivoId): bool
    {
        if (
            $this->esTurnoLicencias($personal)
            || $this->esSubdirectorFirmante($personal)
            || $this->esTurnoAdministrativo($personal)
        ) {
            return false;
        }

        if (!$personal->turno) {
            return true;
        }

        $tipo = Str::upper(trim((string) $personal->turno->tipo_rol));

        if ($tipo === '24X24') {
            return (int) $personal->turno_id === $turnoActivoId;
        }

        if (in_array($tipo, ['RADIO_24X24', 'RADIO_12X36'], true)) {
            return $this->turnoService->turnoTrabajaEn($personal->turno, $fecha->copy()->setTime(8, 0))
                || $this->turnoService->turnoTrabajaEn($personal->turno, $fecha->copy()->setTime(20, 0));
        }

        return $this->turnoService->turnoTrabajaEn($personal->turno, $fecha->copy()->setTime(12, 0));
    }

    protected function fila(Personal $personal, Carbon $fecha, string $seccion): array
    {
        $tipoTurno = Str::upper(trim((string) optional($personal->turno)->tipo_rol));
        $estado = $tipoTurno === 'RADIO_12X36' || $tipoTurno === 'RADIO_24X24'
            ? $this->estadoRadio($personal, $fecha)
            : $this->estadoFuerzaService->estado($personal, $fecha->copy()->setTime(12, 0));

        if ($seccion === 'licencias') {
            $servicio = 'MÓDULO DE EXÁMENES DE MANEJO';
        } elseif (in_array($tipoTurno, ['RADIO_12X36', 'RADIO_24X24'], true)) {
            $servicio = 'BASE DE RADIO';
        } elseif ($this->tieneRol($personal, 'Jefe de Grupo')) {
            $servicio = 'COMANDANTE DE TURNO';
        } elseif (
            Str::contains(Str::upper(Str::ascii((string) $personal->puesto)), 'ADMINISTRATIVO')
            || Str::contains(Str::upper(Str::ascii((string) optional($personal->turno)->nombre)), 'ADMINISTRATIVO')
        ) {
            $servicio = 'ADMINISTRATIVO';
        } else {
            $servicio = 'DE RECORRIDO';
        }

        return [
            'numero' => 0,
            'personal_id' => (int) $personal->id,
            'grado' => Str::upper(trim((string) ($personal->grado ?: 'SIN GRADO'))),
            'nombre' => Str::upper($personal->nombre_completo),
            'orden_nombre' => Str::upper(Str::ascii(trim(implode(' ', array_filter([
                $personal->ap_paterno,
                $personal->ap_materno,
                $personal->nombre,
            ]))))),
            'servicio' => $servicio,
            'estado' => $estado,
            'novedad' => $estado === 'EN_SERVICIO' ? '' : $this->etiquetaEstado($estado),
            'seccion' => $seccion,
        ];
    }

    protected function estadoRadio(Personal $personal, Carbon $fecha): string
    {
        $estados = collect([
            $this->estadoFuerzaService->estado($personal, $fecha->copy()->setTime(8, 0)),
            $this->estadoFuerzaService->estado($personal, $fecha->copy()->setTime(20, 0)),
        ]);

        $incidencia = $estados->first(fn (string $estado) => !in_array($estado, ['EN_SERVICIO', 'FRANCO'], true));

        if ($incidencia) {
            return $incidencia;
        }

        return $estados->contains('EN_SERVICIO') ? 'EN_SERVICIO' : 'FRANCO';
    }

    protected function esTurnoLicencias(Personal $personal): bool
    {
        $nombre = Str::upper(Str::ascii(trim((string) optional($personal->turno)->nombre)));
        $slug = Str::upper(Str::ascii(trim((string) optional($personal->turno)->slug)));

        return Str::contains($nombre, 'LICENCIAS') || Str::contains($slug, 'LICENCIAS');
    }

    protected function esTurnoAdministrativo(Personal $personal): bool
    {
        $nombre = Str::upper(Str::ascii(trim((string) optional($personal->turno)->nombre)));
        $slug = Str::upper(Str::ascii(trim((string) optional($personal->turno)->slug)));

        return Str::contains($nombre, 'ADMINISTRATIVO') || Str::contains($slug, 'ADMINISTRATIVO');
    }

    protected function tieneRol(Personal $personal, string $rol): bool
    {
        $esperado = Str::upper(Str::ascii($rol));
        $roles = optional($personal->user)->roles;

        return $roles instanceof Collection && $roles->contains(
            fn ($actual) => Str::upper(Str::ascii((string) $actual->name)) === $esperado
        );
    }

    protected function esSubdirectorFirmante(Personal $personal): bool
    {
        return $this->tieneRol($personal, 'Subdirector')
            || Str::contains(Str::upper(Str::ascii((string) $personal->puesto)), 'SUBDIRECTOR');
    }

    protected function claveOrdenFila(array $fila): string
    {
        $prioridad = ($fila['servicio'] ?? '') === 'COMANDANTE DE TURNO' ? 0 : 1;

        return sprintf('%d-%s', $prioridad, (string) ($fila['orden_nombre'] ?? $fila['nombre'] ?? ''));
    }

    protected function etiquetaEstado(string $estado): string
    {
        return [
            'COMISIONADOS' => 'COMISIÓN',
            'CURSOS' => 'CURSO',
            'FALTANDO' => 'FALTA',
            'OTROS' => 'OTRA INCIDENCIA',
        ][$estado] ?? str_replace('_', ' ', $estado);
    }

    protected function diaSemana(Carbon $fecha): string
    {
        return [1 => 'LUNES', 2 => 'MARTES', 3 => 'MIÉRCOLES', 4 => 'JUEVES', 5 => 'VIERNES', 6 => 'SÁBADO', 7 => 'DOMINGO'][(int) $fecha->dayOfWeekIso];
    }

    protected function periodoTexto(Carbon $fecha): string
    {
        $meses = [1 => 'ENERO', 2 => 'FEBRERO', 3 => 'MARZO', 4 => 'ABRIL', 5 => 'MAYO', 6 => 'JUNIO', 7 => 'JULIO', 8 => 'AGOSTO', 9 => 'SEPTIEMBRE', 10 => 'OCTUBRE', 11 => 'NOVIEMBRE', 12 => 'DICIEMBRE'];
        $fin = $fecha->copy()->addDay();

        if ($fecha->month === $fin->month && $fecha->year === $fin->year) {
            return sprintf('DEL %02d AL %02d DE %s DE %d', $fecha->day, $fin->day, $meses[$fecha->month], $fecha->year);
        }

        return sprintf(
            'DEL %02d DE %s DE %d AL %02d DE %s DE %d',
            $fecha->day,
            $meses[$fecha->month],
            $fecha->year,
            $fin->day,
            $meses[$fin->month],
            $fin->year
        );
    }
}
