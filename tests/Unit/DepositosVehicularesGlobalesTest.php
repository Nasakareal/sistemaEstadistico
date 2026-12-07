<?php

namespace Tests\Unit;

use App\Http\Controllers\DepositosVehicularesReporteController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ReflectionMethod;
use Tests\TestCase;

class DepositosVehicularesGlobalesTest extends TestCase
{
    public function test_los_tres_submenus_enlazan_el_reporte_global(): void
    {
        $views = [
            resource_path('views/admin/settings/estadisticas_siniestros/index.blade.php') => 'siniestros',
            resource_path('views/admin/settings/estadisticas_delegaciones/index.blade.php') => 'delegaciones',
            resource_path('views/admin/settings/estadisticas_vialidad/index.blade.php') => 'vialidades-urbanas',
        ];

        foreach ($views as $path => $section) {
            $view = (string) file_get_contents($path);

            $this->assertStringContainsString('Depósitos Vehiculares', $view);
            $this->assertStringContainsString('estadisticas_globales.depositos_vehiculares.index', $view);
            $this->assertStringContainsString("'seccion' => '{$section}'", $view);
        }

        $menu = (string) file_get_contents(config_path('adminlte.php'));
        foreach (['siniestros', 'delegaciones', 'vialidades-urbanas'] as $section) {
            $this->assertStringContainsString(
                "estadisticas-globales/depositos-vehiculares?seccion={$section}",
                $menu
            );
        }
    }

    public function test_el_reporte_incluye_vista_excel_y_descarga_con_formato_de_remolques(): void
    {
        $view = (string) file_get_contents(
            resource_path('views/admin/settings/estadisticas/depositos_vehiculares.blade.php')
        );
        $controller = (string) file_get_contents(
            app_path('Http/Controllers/DepositosVehicularesReporteController.php')
        );
        $script = (string) file_get_contents(public_path('js/estadisticas-excel-view.js'));

        $this->assertStringContainsString('id="btn_vista_excel"', $view);
        $this->assertStringContainsString("'excelMode' => 'depositos'", $view);
        $this->assertStringContainsString("mode: 'depositos'", $view);
        $this->assertStringContainsString('estadisticas-excel-view.css', $view);
        $this->assertStringContainsString('estadisticas-excel-view.js', $view);

        $this->assertStringContainsString('public function vistaExcel', $controller);
        $this->assertStringContainsString("mergeCells('E5:H5')", $controller);
        $this->assertStringContainsString('Lugar de donde se retira', $controller);
        $this->assertStringContainsString('Tipo de conducta', $controller);

        $this->assertStringContainsString('function buildDeposits', $script);
        $this->assertStringContainsString("options.mode === 'depositos'", $script);
        $this->assertStringContainsString("options.previewPath || 'vista-excel'", $script);
    }

    public function test_el_controlador_admite_los_permisos_de_los_tres_submenus(): void
    {
        $controller = (string) file_get_contents(
            app_path('Http/Controllers/DepositosVehicularesReporteController.php')
        );

        foreach ([
            'menu-estadisticas-siniestros',
            'menu-estadisticas-delegaciones',
            'menu-vialidades-urbanas',
            'menu-estadisticas-actividades-vialidades',
        ] as $ability) {
            $this->assertStringContainsString($ability, $controller);
        }
    }

    public function test_el_excel_generado_conserva_los_grupos_y_datos_del_machote(): void
    {
        $conexionOriginal = DB::getDefaultConnection();
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => false,
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        try {
            $pdo = DB::connection()->getPdo();
            $pdo->sqliteCreateFunction('CONCAT_WS', function ($separator, ...$values) {
                return implode($separator, array_values(array_filter($values, fn ($value) => $value !== null && $value !== '')));
            }, -1);
            $pdo->sqliteCreateFunction('CONCAT', fn (...$values) => implode('', $values), -1);

            $schema = DB::connection()->getSchemaBuilder();
            $schema->create('vehiculos', function (Blueprint $table) {
                $table->id();
                $table->string('tipo')->nullable();
                $table->string('marca')->nullable();
                $table->string('linea')->nullable();
                $table->string('modelo')->nullable();
                $table->string('color')->nullable();
                $table->string('placas')->nullable();
                $table->string('serie')->nullable();
                $table->string('numero_inventario_grua')->nullable();
                $table->unsignedBigInteger('grua_id')->nullable();
                $table->dateTime('fecha_inventario_grua')->nullable();
                $table->string('corralon')->nullable();
                $table->string('situacion_conductor')->nullable();
            });
            $schema->create('hecho_vehiculo', function (Blueprint $table) {
                $table->unsignedBigInteger('vehiculo_id');
                $table->unsignedBigInteger('hecho_id');
            });
            $schema->create('actividad_vehiculo', function (Blueprint $table) {
                $table->unsignedBigInteger('vehiculo_id');
                $table->unsignedBigInteger('actividad_id');
            });
            $schema->create('liberaciones', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vehiculo_id');
                $table->unsignedBigInteger('hecho_id')->nullable();
                $table->string('folio_anual')->nullable();
                $table->date('fecha_liberacion')->nullable();
            });
            $schema->create('hechos', function (Blueprint $table) {
                $table->id();
                $table->dateTime('created_at')->nullable();
                $table->unsignedBigInteger('unidad_org_id')->nullable();
                $table->string('municipio')->nullable();
                $table->string('calle')->nullable();
                $table->string('colonia')->nullable();
                $table->string('folio_c5i')->nullable();
                $table->string('tipo_hecho')->nullable();
            });
            $schema->create('actividades', function (Blueprint $table) {
                $table->id();
                $table->dateTime('created_at')->nullable();
                $table->unsignedBigInteger('unidad_org_id')->nullable();
                $table->string('municipio')->nullable();
                $table->string('lugar')->nullable();
                $table->string('folio_c5i')->nullable();
            });
            $schema->create('gruas', function (Blueprint $table) {
                $table->id();
                $table->string('nombre')->nullable();
            });
            $schema->create('unidades', function (Blueprint $table) {
                $table->id();
                $table->string('nombre');
            });
            $schema->create('conduce_legalidad_operativos', function (Blueprint $table) {
                $table->id();
            });
            $schema->create('conduce_legalidad_capturas', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('actividad_id')->nullable();
                $table->unsignedBigInteger('operativo_id');
                $table->unsignedBigInteger('folio_numero')->nullable();
                $table->unsignedBigInteger('unidad_id')->nullable();
                $table->unsignedBigInteger('licencia_punto_infraccion_id')->nullable();
                $table->string('infraccion_codigo')->nullable();
                $table->text('fundamento_legal')->nullable();
            });
            $schema->create('licencia_punto_infracciones', function (Blueprint $table) {
                $table->id();
                $table->string('nombre')->nullable();
                $table->string('articulo')->nullable();
                $table->string('fraccion')->nullable();
                $table->string('inciso')->nullable();
                $table->text('fundamento_legal')->nullable();
            });
            $schema->create('conduce_legalidad_captura_fundamentos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('captura_id');
                $table->unsignedBigInteger('licencia_punto_infraccion_id')->nullable();
                $table->string('infraccion_codigo')->nullable();
                $table->text('fundamento_legal')->nullable();
            });

            DB::table('unidades')->insert(['id' => 1, 'nombre' => 'Unidad Siniestros']);
            DB::table('gruas')->insert(['id' => 1, 'nombre' => 'Depósito Central']);
            DB::table('hechos')->insert([
                'id' => 10,
                'created_at' => '2026-12-01 09:30:00',
                'unidad_org_id' => 1,
                'municipio' => 'Morelia',
                'calle' => 'Av. Madero',
                'colonia' => 'Centro',
                'folio_c5i' => 'H-001',
                'tipo_hecho' => 'COLISIÓN POR ALCANCE',
            ]);
            DB::table('vehiculos')->insert([
                'id' => 20,
                'tipo' => 'AUTOMÓVIL',
                'marca' => 'NISSAN',
                'linea' => 'VERSA',
                'modelo' => '2024',
                'color' => 'BLANCO',
                'placas' => 'ABC-123',
                'serie' => 'SERIE-PRUEBA',
                'numero_inventario_grua' => 'INV-77',
                'grua_id' => 1,
                'fecha_inventario_grua' => '2026-12-01 10:00:00',
                'corralon' => 'Dato anterior',
                'situacion_conductor' => 'PRESENTE',
            ]);
            DB::table('hecho_vehiculo')->insert(['vehiculo_id' => 20, 'hecho_id' => 10]);
            DB::table('liberaciones')->insert([
                'id' => 30,
                'vehiculo_id' => 20,
                'hecho_id' => 10,
                'folio_anual' => 'LIB-30',
                'fecha_liberacion' => '2026-12-03',
            ]);
            DB::table('actividades')->insert([
                'id' => 40,
                'created_at' => '2026-12-02 11:00:00',
                'unidad_org_id' => 1,
                'municipio' => 'Morelia',
                'lugar' => 'Libramiento Norte',
                'folio_c5i' => 'C5I-NO-MOSTRAR',
            ]);
            DB::table('vehiculos')->insert([
                'id' => 21,
                'tipo' => 'MOTOCICLETA',
                'marca' => 'ITALIKA',
                'linea' => 'FT150',
                'modelo' => '2025',
                'color' => 'NEGRO',
                'placas' => 'MOTO-1',
                'serie' => 'SERIE-CL',
                'numero_inventario_grua' => 'INV-CL',
                'fecha_inventario_grua' => '2026-12-02 11:10:00',
                'corralon' => 'Depósito Central',
                'situacion_conductor' => 'PRESENTE',
            ]);
            DB::table('actividad_vehiculo')->insert(['vehiculo_id' => 21, 'actividad_id' => 40]);
            DB::table('conduce_legalidad_operativos')->insert(['id' => 12]);
            DB::table('conduce_legalidad_capturas')->insert([
                'id' => 123,
                'actividad_id' => 40,
                'operativo_id' => 12,
                'folio_numero' => 123,
                'unidad_id' => 1,
                'licencia_punto_infraccion_id' => 100,
                'infraccion_codigo' => 'ART440_FVI',
                'fundamento_legal' => 'Ley de Movilidad y Seguridad Vial',
            ]);
            DB::table('licencia_punto_infracciones')->insert([
                [
                    'id' => 100,
                    'nombre' => 'Circular por vías de acceso controlado',
                    'articulo' => '440',
                    'fraccion' => 'VI',
                    'inciso' => null,
                    'fundamento_legal' => 'Ley de Movilidad y Seguridad Vial',
                ],
                [
                    'id' => 101,
                    'nombre' => 'Conducción peligrosa',
                    'articulo' => '333',
                    'fraccion' => null,
                    'inciso' => null,
                    'fundamento_legal' => 'Reglamento de la Ley de Movilidad',
                ],
            ]);
            DB::table('conduce_legalidad_captura_fundamentos')->insert([
                [
                    'captura_id' => 123,
                    'licencia_punto_infraccion_id' => 100,
                    'infraccion_codigo' => 'ART440_FVI',
                    'fundamento_legal' => 'Ley de Movilidad y Seguridad Vial',
                ],
                [
                    'captura_id' => 123,
                    'licencia_punto_infraccion_id' => 101,
                    'infraccion_codigo' => 'ART333',
                    'fundamento_legal' => 'Reglamento de la Ley de Movilidad',
                ],
            ]);

            $method = new ReflectionMethod(DepositosVehicularesReporteController::class, 'crearExcel');
            $method->setAccessible(true);
            $workbook = $method->invoke(new DepositosVehicularesReporteController(), Request::create('/'));
            $sheet = $workbook->getActiveSheet();

            $this->assertSame('Depósitos', $sheet->getTitle());
            $this->assertContains('A2:R2', array_keys($sheet->getMergeCells()));
            $this->assertContains('E5:H5', array_keys($sheet->getMergeCells()));
            $this->assertContains('P5:R5', array_keys($sheet->getMergeCells()));
            $this->assertSame('IDENTIFICACIÓN', $sheet->getCell('A5')->getValue());
            $this->assertSame('VEHÍCULO', $sheet->getCell('E5')->getValue());
            $this->assertSame('10', $sheet->getCell('C7')->getValue());
            $this->assertSame('INV-77', $sheet->getCell('D7')->getValue());
            $this->assertSame('SINIESTROS', $sheet->getCell('J7')->getValue());
            $this->assertSame('COLISIÓN POR ALCANCE', $sheet->getCell('K7')->getValue());
            $this->assertSame('Unidad Siniestros', $sheet->getCell('L7')->getValue());
            $this->assertSame('Depósito Central', $sheet->getCell('M7')->getValue());
            $this->assertSame('LIBERADO', $sheet->getCell('O7')->getValue());
            $this->assertSame('CL-12-123', $sheet->getCell('C8')->getValue());
            $this->assertSame('CONDUCE CON LEGALIDAD', $sheet->getCell('J8')->getValue());
            $this->assertStringContainsString('Circular por vías de acceso controlado', $sheet->getCell('P8')->getValue());
            $this->assertStringContainsString('ART.440', $sheet->getCell('Q8')->getValue());
            $this->assertStringContainsString('Ley de Movilidad y Seguridad Vial', $sheet->getCell('R8')->getValue());
            $this->assertSame(2, $sheet->getCell('A8')->getValue());
            $this->assertNull($sheet->getCell('A9')->getValue());
            $this->assertSame('A7', $sheet->getFreezePane());

            $archivo = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('depositos_excel_', true) . '.xlsx';
            (new Xlsx($workbook))->save($archivo);
            $reabierto = IOFactory::load($archivo);
            $this->assertSame('10', $reabierto->getActiveSheet()->getCell('C7')->getValue());
            $this->assertSame('CL-12-123', $reabierto->getActiveSheet()->getCell('C8')->getValue());
            $this->assertSame('A7', $reabierto->getActiveSheet()->getFreezePane());
            $reabierto->disconnectWorksheets();
            unlink($archivo);

            $workbook->disconnectWorksheets();
        } finally {
            DB::disconnect('sqlite');
            DB::purge('sqlite');
            DB::setDefaultConnection($conexionOriginal);
            config(['database.default' => $conexionOriginal]);
        }
    }
}
