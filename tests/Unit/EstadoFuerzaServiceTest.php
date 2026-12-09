<?php

namespace Tests\Unit;

use App\Models\IncidenciaTipo;
use App\Models\Personal;
use App\Models\PersonalIncidencia;
use App\Models\Turno;
use App\Services\EstadoFuerzaService;
use Carbon\Carbon;
use Tests\TestCase;

class EstadoFuerzaServiceTest extends TestCase
{
    public function test_instructor_turno_descansa_en_fin_de_semana_sin_incidencia_servicio(): void
    {
        $personal = $this->personalInstructor(collect());

        $estado = (new EstadoFuerzaService())->estado(
            $personal,
            Carbon::parse('2026-05-30 09:00:00', 'America/Mexico_City')
        );

        $this->assertSame('FRANCO', $estado);
    }

    public function test_incidencia_servicio_activa_al_instructor_en_fin_de_semana(): void
    {
        $tipoServicio = new IncidenciaTipo([
            'clave' => 'SERVICIO',
            'nombre' => 'SERVICIO',
            'activo' => true,
        ]);

        $incidencia = new PersonalIncidencia([
            'fecha_inicio' => '2026-05-30',
            'fecha_fin' => null,
            'activo' => true,
        ]);
        $incidencia->setRelation('tipo', $tipoServicio);

        $personal = $this->personalInstructor(collect([$incidencia]));

        $estado = (new EstadoFuerzaService())->estado(
            $personal,
            Carbon::parse('2026-05-30 09:00:00', 'America/Mexico_City')
        );

        $this->assertSame('EN_SERVICIO', $estado);
    }

    public function test_ignora_vacaciones_desactivadas_aunque_su_fecha_siga_abierta(): void
    {
        $vacaciones = $this->incidencia(10, 'VACACIONES', '2026-12-01', null, false);
        $personal = $this->personalInstructor(collect([$vacaciones]));

        $estado = (new EstadoFuerzaService())->estado(
            $personal,
            Carbon::parse('2026-12-09 12:00:00', 'America/Mexico_City')
        );

        $this->assertSame('EN_SERVICIO', $estado);
    }

    public function test_usa_la_incidencia_vigente_mas_reciente_si_hay_registros_traslapados(): void
    {
        $servicioAnterior = $this->incidencia(10, 'SERVICIO', '2026-11-01', null, true);
        $vacacionesActuales = $this->incidencia(11, 'VACACIONES', '2026-12-08', '2026-12-15', true);
        $personal = $this->personalInstructor(collect([$servicioAnterior, $vacacionesActuales]));

        $estado = (new EstadoFuerzaService())->estado(
            $personal,
            Carbon::parse('2026-12-09 12:00:00', 'America/Mexico_City')
        );

        $this->assertSame('VACACIONES', $estado);
    }

    public function test_una_correccion_reciente_de_servicio_reemplaza_vacaciones_anteriores(): void
    {
        $vacacionesAnteriores = $this->incidencia(10, 'VACACIONES', '2026-12-01', null, true);
        $servicioActual = $this->incidencia(11, 'SERVICIO', '2026-12-09', null, true);
        $personal = $this->personalInstructor(collect([$vacacionesAnteriores, $servicioActual]));

        $estado = (new EstadoFuerzaService())->estado(
            $personal,
            Carbon::parse('2026-12-09 12:00:00', 'America/Mexico_City')
        );

        $this->assertSame('EN_SERVICIO', $estado);
    }

    public function test_relevos_radio_12x36_cubren_manana_y_noche(): void
    {
        $service = new EstadoFuerzaService();
        $radioManana = $this->personalRadio('Radio-B Mañana', 'radio-b-manana', '2026-02-24 07:00:00');
        $radioNoche = $this->personalRadio('Radio-B Noche', 'radio-b-noche', '2026-02-24 19:00:00');

        $this->assertSame(
            'EN_SERVICIO',
            $service->estado($radioManana, Carbon::parse('2026-04-03 12:00:00', 'America/Mexico_City'))
        );
        $this->assertSame(
            'FRANCO',
            $service->estado($radioManana, Carbon::parse('2026-04-03 20:00:00', 'America/Mexico_City'))
        );
        $this->assertSame(
            'FRANCO',
            $service->estado($radioNoche, Carbon::parse('2026-04-03 12:00:00', 'America/Mexico_City'))
        );
        $this->assertSame(
            'EN_SERVICIO',
            $service->estado($radioNoche, Carbon::parse('2026-04-03 20:00:00', 'America/Mexico_City'))
        );
    }

    private function personalRadio(string $nombre, string $slug, string $inicio): Personal
    {
        $personal = new Personal(['estatus' => 'ACTIVO']);
        $personal->setRelation('turno', new Turno([
            'nombre' => $nombre,
            'slug' => $slug,
            'tipo_rol' => 'RADIO_12X36',
            'ciclo_inicio' => $inicio,
            'trabajo_horas' => 12,
            'descanso_horas' => 36,
            'activo' => true,
        ]));
        $personal->setRelation('incidencias', collect());

        return $personal;
    }

    private function personalInstructor($incidencias): Personal
    {
        $personal = new Personal([
            'estatus' => 'ACTIVO',
        ]);

        $personal->setRelation('turno', new Turno([
            'nombre' => 'Instructor',
            'slug' => 'instructor',
            'tipo_rol' => 'LUN_VIE',
            'activo' => true,
        ]));

        $personal->setRelation('incidencias', $incidencias);

        return $personal;
    }

    private function incidencia(
        int $id,
        string $tipoNombre,
        string $inicio,
        ?string $fin,
        bool $activo
    ): PersonalIncidencia {
        $tipo = new IncidenciaTipo([
            'clave' => $tipoNombre,
            'nombre' => $tipoNombre,
            'activo' => true,
        ]);

        $incidencia = new PersonalIncidencia([
            'fecha_inicio' => $inicio,
            'fecha_fin' => $fin,
            'activo' => $activo,
        ]);
        $incidencia->setAttribute('id', $id);
        $incidencia->setRelation('tipo', $tipo);

        return $incidencia;
    }
}
