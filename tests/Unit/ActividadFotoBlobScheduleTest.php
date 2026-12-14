<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ActividadFotoBlobScheduleTest extends TestCase
{
    public function test_scheduler_usa_un_solo_orquestador_y_no_habilita_borrado_por_argumento(): void
    {
        $kernel = file_get_contents(__DIR__ . '/../../app/Console/Kernel.php');

        $this->assertStringContainsString('actividades:fotos-procesar-blob', $kernel);
        $this->assertStringContainsString('actividad_fotos.pipeline.schedule_time', $kernel);
        $this->assertStringNotContainsString('actividades:fotos-limpiar-locales-blob --force', $kernel);
    }

    public function test_comando_de_limpieza_exige_integridad_y_doble_autorizacion(): void
    {
        $command = file_get_contents(
            __DIR__ . '/../../app/Console/Commands/LimpiarFotosActividadesLocalesBlob.php'
        );

        $this->assertStringContainsString('allReferencesValid', $command);
        $this->assertStringContainsString('verifyIntegrity', $command);
        $this->assertStringContainsString("config('actividad_fotos.cleanup.enabled'", $command);
        $this->assertStringContainsString('$disk->delete($path)', $command);
    }

    public function test_directorios_de_miniaturas_permiten_limpieza_por_el_scheduler(): void
    {
        $service = file_get_contents(__DIR__ . '/../../app/Services/ImageThumbnailService.php');

        $this->assertStringContainsString('@chmod($disk->path($targetDirectory), 02775);', $service);
        $this->assertStringContainsString('@chmod($disk->path($targetPath), 0664);', $service);
    }
}
