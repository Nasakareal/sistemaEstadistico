<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ComunicacionesArchiveTest extends TestCase
{
    public function test_la_limpieza_es_por_destinatario_y_no_borra_el_comunicado(): void
    {
        $controller = $this->source('app/Http/Controllers/ComunicacionController.php');

        $this->assertStringContainsString('public function destroyRecibida(', $controller);
        $this->assertStringContainsString('public function vaciarRecibidas(', $controller);
        $this->assertStringContainsString("'archivado_at' => \$ahora", $controller);
        $this->assertStringNotContainsString('$comunicacion->delete()', $controller);
    }

    public function test_no_permite_ocultar_ordenes_pendientes_de_enterado(): void
    {
        $controller = $this->source('app/Http/Controllers/ComunicacionController.php');

        $this->assertStringContainsString(
            '$comunicacion->requiere_enterado && is_null($registro->enterado_at)',
            $controller
        );
        $this->assertStringContainsString('Primero debes confirmar de enterado', $controller);
        $this->assertStringContainsString("->whereNull('enterado_at')", $controller);
    }

    public function test_bandejas_y_contadores_ignoran_las_comunicaciones_archivadas(): void
    {
        foreach ([
            'app/Http/Controllers/ComunicacionController.php',
            'app/Http/Controllers/Api/ComunicacionController.php',
        ] as $path) {
            $controller = $this->source($path);

            $this->assertStringContainsString("->whereNull('archivado_at')", $controller, $path);
        }
    }

    public function test_la_bandeja_muestra_eliminar_y_limpiar_recibidos(): void
    {
        $routes = $this->source('routes/web.php');
        $view = $this->source('resources/views/comunicaciones/index.blade.php');
        $messenger = $this->source('resources/views/comunicaciones/partials/messenger.blade.php');

        $this->assertStringContainsString("name('comunicaciones.destroy')", $routes);
        $this->assertStringContainsString("name('comunicaciones.recibidas.destroy')", $routes);
        $this->assertStringContainsString("route('comunicaciones.destroy'", $view);
        $this->assertStringContainsString("route('comunicaciones.recibidas.destroy')", $view);
        $this->assertStringContainsString('Limpiar recibidos', $view);
        $this->assertStringContainsString('id="svMessengerClear"', $messenger);
        $this->assertStringContainsString("limpiar: @json(route('comunicaciones.recibidas.destroy'))", $messenger);
    }

    private function source(string $path): string
    {
        $fullPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);

        $this->assertFileExists($fullPath);

        return (string) file_get_contents($fullPath);
    }
}
