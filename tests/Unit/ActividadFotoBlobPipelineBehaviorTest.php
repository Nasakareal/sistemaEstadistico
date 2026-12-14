<?php

namespace Tests\Unit;

use App\Services\Fotos\ActividadFotoBlobStorage;
use App\Services\Fotos\ActividadFotoPipelineLock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActividadFotoBlobPipelineBehaviorTest extends TestCase
{
    private FakeActividadFotoBlobStorage $blob;
    private string $publicDiskRoot;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'actividad_blob_test',
            'database.connections.actividad_blob_test' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
                'foreign_key_constraints' => false,
            ],
            'actividad_fotos.cleanup.enabled' => false,
            'actividad_fotos.pipeline.backoff_base_minutes' => 15,
            'actividad_fotos.pipeline.backoff_max_minutes' => 60,
        ]);
        DB::purge('actividad_blob_test');
        DB::setDefaultConnection('actividad_blob_test');
        Cache::flush();
        $this->publicDiskRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'actividad_blob_' . uniqid('', true);
        File::ensureDirectoryExists($this->publicDiskRoot);
        config(['filesystems.disks.public.root' => $this->publicDiskRoot]);
        Storage::forgetDisk('public');
        $this->createSchema();
        $this->blob = new FakeActividadFotoBlobStorage();
        $this->app->instance(ActividadFotoBlobStorage::class, $this->blob);
    }

    protected function tearDown(): void
    {
        Storage::forgetDisk('public');
        if (isset($this->publicDiskRoot) && is_dir($this->publicDiskRoot)) {
            File::deleteDirectory($this->publicDiskRoot);
        }
        parent::tearDown();
    }

    public function test_segunda_ejecucion_no_consulta_azure_ni_escribe_mysql(): void
    {
        Storage::disk('public')->put('actividades/a.jpg', 'contenido-seguro');
        $activityId = $this->insertActivity(['foto_path' => 'actividades/a.jpg']);
        DB::table('actividad_fotos')->insert($this->photoRow($activityId, ['foto_path' => 'actividades/a.jpg']));

        $this->artisan('actividades:fotos-migrar-blob --limit=4 --mostrar=0')->assertExitCode(0);
        $photo = DB::table('actividad_fotos')->first();
        $activity = DB::table('actividades')->find($activityId);
        $firstUpdatedAt = $photo->updated_at;
        $firstCopiedAt = $photo->foto_blob_copiada_at;

        $this->assertSame('verified', $photo->foto_blob_estado);
        $this->assertSame('verified', $activity->foto_blob_estado);
        $this->assertSame(1, $this->blob->puts);
        $callsAfterFirstRun = $this->blob->verifications;

        $this->artisan('actividades:fotos-migrar-blob --limit=4 --mostrar=0')->assertExitCode(0);
        $photoAfter = DB::table('actividad_fotos')->first();

        $this->assertSame($callsAfterFirstRun, $this->blob->verifications);
        $this->assertSame(1, $this->blob->puts);
        $this->assertSame($firstUpdatedAt, $photoAfter->updated_at);
        $this->assertSame($firstCopiedAt, $photoAfter->foto_blob_copiada_at);
    }

    public function test_recupera_upload_previo_sin_volver_a_subir(): void
    {
        $content = 'upload-que-termino-antes-del-save';
        Storage::disk('public')->put('actividades/recovery.jpg', $content);
        $activityId = $this->insertActivity();
        $photoId = DB::table('actividad_fotos')->insertGetId($this->photoRow($activityId, [
            'foto_path' => 'actividades/recovery.jpg',
        ]));
        $target = "actividades/originales/2026/actividad_{$activityId}/foto_{$photoId}_recovery.jpg";
        $this->blob->seed($target, $content);

        $this->artisan('actividades:fotos-migrar-blob --limit=4 --mostrar=0')->assertExitCode(0);
        $photo = DB::table('actividad_fotos')->find($photoId);

        $this->assertSame('verified', $photo->foto_blob_estado);
        $this->assertSame($target, $photo->foto_blob_path);
        $this->assertSame(0, $this->blob->puts);
    }

    public function test_procesa_miniatura_y_registro_legacy_en_colas_independientes(): void
    {
        Storage::disk('public')->put('actividades/thumb.jpg', 'miniatura');
        Storage::disk('public')->put('actividades/legacy.jpg', 'legacy');
        $mainId = $this->insertActivity([
            'foto_thumbnail_path' => 'actividades/thumb.jpg',
        ]);
        DB::table('actividad_fotos')->insert($this->photoRow($mainId, [
            'foto_thumbnail_path' => 'actividades/thumb.jpg',
        ]));
        $legacyId = $this->insertActivity(['foto_path' => 'actividades/legacy.jpg']);

        $this->artisan('actividades:fotos-migrar-blob --limit=8 --mostrar=0')->assertExitCode(0);

        $this->assertSame('verified', DB::table('actividad_fotos')->value('foto_thumbnail_blob_estado'));
        $this->assertSame('verified', DB::table('actividades')->where('id', $mainId)->value('foto_thumbnail_blob_estado'));
        $this->assertSame('verified', DB::table('actividades')->where('id', $legacyId)->value('foto_blob_estado'));
        $this->assertSame(2, $this->blob->puts);
    }

    public function test_fallo_programa_backoff_y_no_se_reintenta_inmediatamente(): void
    {
        Storage::disk('public')->put('actividades/falla.jpg', 'contenido');
        $activityId = $this->insertActivity();
        DB::table('actividad_fotos')->insert($this->photoRow($activityId, ['foto_path' => 'actividades/falla.jpg']));
        $this->blob->failVerification = true;

        $this->artisan('actividades:fotos-migrar-blob --limit=4 --mostrar=0')->assertExitCode(1);
        $photo = DB::table('actividad_fotos')->first();
        $calls = $this->blob->verifications;

        $this->assertSame('retry', $photo->foto_blob_estado);
        $this->assertNotNull($photo->foto_blob_reintentar_at);
        $this->artisan('actividades:fotos-migrar-blob --limit=4 --mostrar=0')->assertExitCode(0);
        $this->assertSame($calls, $this->blob->verifications);
    }

    public function test_edicion_concurrente_no_recibe_estado_blob_de_la_version_anterior(): void
    {
        config(['actividad_fotos.consolidation.legacy_pipeline_enabled' => false]);
        Storage::disk('public')->put('actividades/anterior.jpg', 'version-anterior');
        $activityId = $this->insertActivity(['foto_path' => 'actividades/anterior.jpg']);
        $photoId = DB::table('actividad_fotos')->insertGetId($this->photoRow($activityId, [
            'foto_path' => 'actividades/anterior.jpg',
        ]));
        $this->blob->onVerified = function () use ($photoId) {
            DB::table('actividad_fotos')->where('id', $photoId)->update([
                'foto_path' => 'actividades/nueva.jpg',
                'foto_blob_path' => null,
                'foto_blob_estado' => 'pending',
                'updated_at' => now(),
            ]);
        };

        $this->artisan('actividades:fotos-migrar-blob --limit=4 --mostrar=0')->assertExitCode(0);

        $photo = DB::table('actividad_fotos')->find($photoId);
        $this->assertSame('actividades/nueva.jpg', $photo->foto_path);
        $this->assertNull($photo->foto_blob_path);
        $this->assertSame('pending', $photo->foto_blob_estado);
        $this->assertNull(DB::table('actividades')->where('id', $activityId)->value('foto_blob_path'));
    }

    public function test_referencia_compartida_no_verificada_bloquea_el_borrado(): void
    {
        config(['actividad_fotos.cleanup.enabled' => true]);
        $content = 'archivo-compartido';
        Storage::disk('public')->put('actividades/shared.jpg', $content);
        $activityId = $this->insertActivity();
        $sha = hash('sha256', $content);
        $size = strlen($content);
        $this->blob->seed('blob/shared-ok.jpg', $content);
        DB::table('actividad_fotos')->insert($this->photoRow($activityId, [
            'foto_path' => 'actividades/shared.jpg', 'foto_blob_path' => 'blob/shared-ok.jpg',
            'foto_blob_estado' => 'verified', 'foto_blob_sha256' => $sha, 'foto_blob_size' => $size,
        ]));
        DB::table('actividad_fotos')->insert($this->photoRow($activityId, [
            'foto_path' => 'actividades/shared.jpg', 'foto_blob_estado' => 'pending',
        ]));

        $this->artisan('actividades:fotos-limpiar-locales-blob --force --limit=4 --mostrar=0')->assertExitCode(0);

        Storage::disk('public')->assertExists('actividades/shared.jpg');
        $this->assertSame(0, DB::table('actividad_fotos')->where('foto_local_estado', 'deleted')->count());
    }

    public function test_borra_solo_cuando_todas_las_referencias_y_el_blob_coinciden(): void
    {
        config(['actividad_fotos.cleanup.enabled' => true]);
        $content = 'archivo-validado';
        Storage::disk('public')->put('actividades/valid.jpg', $content);
        $activityId = $this->insertActivity();
        $sha = hash('sha256', $content);
        $size = strlen($content);
        $this->blob->seed('blob/valid.jpg', $content);
        DB::table('actividad_fotos')->insert($this->photoRow($activityId, [
            'foto_path' => 'actividades/valid.jpg', 'foto_blob_path' => 'blob/valid.jpg',
            'foto_blob_estado' => 'verified', 'foto_blob_sha256' => $sha, 'foto_blob_size' => $size,
        ]));

        $this->artisan('actividades:fotos-limpiar-locales-blob --force --limit=4 --mostrar=0')->assertExitCode(0);

        Storage::disk('public')->assertMissing('actividades/valid.jpg');
        $this->assertSame('deleted', DB::table('actividad_fotos')->value('foto_local_estado'));
    }

    public function test_force_no_borra_si_la_bandera_de_entorno_esta_desactivada(): void
    {
        $content = 'aun-no-autorizado';
        Storage::disk('public')->put('actividades/disabled.jpg', $content);
        $activityId = $this->insertActivity();
        $sha = hash('sha256', $content);
        $this->blob->seed('blob/disabled.jpg', $content);
        DB::table('actividad_fotos')->insert($this->photoRow($activityId, [
            'foto_path' => 'actividades/disabled.jpg', 'foto_blob_path' => 'blob/disabled.jpg',
            'foto_blob_estado' => 'verified', 'foto_blob_sha256' => $sha, 'foto_blob_size' => strlen($content),
        ]));

        $this->artisan('actividades:fotos-limpiar-locales-blob --force --limit=4 --mostrar=0')->assertExitCode(0);
        Storage::disk('public')->assertExists('actividades/disabled.jpg');
    }

    public function test_candado_compartido_impide_una_segunda_ejecucion(): void
    {
        Storage::disk('public')->put('actividades/lock.jpg', 'contenido');
        $activityId = $this->insertActivity();
        DB::table('actividad_fotos')->insert($this->photoRow($activityId, ['foto_path' => 'actividades/lock.jpg']));
        $lock = Cache::lock(ActividadFotoPipelineLock::KEY, 60);
        $this->assertTrue($lock->get());
        try {
            $this->artisan('actividades:fotos-migrar-blob --limit=4 --mostrar=0')->assertExitCode(1);
            $this->assertSame(0, $this->blob->verifications);
        } finally {
            $lock->release();
        }
    }

    public function test_zip_historico_se_borra_solo_si_entrada_y_blob_tienen_el_mismo_hash(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('ZipArchive no disponible.');
        }
        config(['actividad_fotos.cleanup.enabled' => true]);
        $content = 'original-contenido-en-zip';
        $activityId = $this->insertActivity();
        $photoId = DB::table('actividad_fotos')->insertGetId($this->photoRow($activityId, [
            'foto_path' => 'actividades/original-ausente.jpg',
            'foto_blob_path' => 'blob/from-zip.jpg',
            'foto_blob_estado' => 'verified',
            'foto_blob_sha256' => hash('sha256', $content),
            'foto_blob_size' => strlen($content),
            'foto_archivo_zip_path' => 'actividades_archivadas/lote.zip',
        ]));
        $this->blob->seed('blob/from-zip.jpg', $content);
        Storage::disk('public')->makeDirectory('actividades_archivadas');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open(Storage::disk('public')->path('actividades_archivadas/lote.zip'), \ZipArchive::CREATE) === true);
        $zip->addFromString("actividad_{$activityId}/foto_{$photoId}_original.jpg", $content);
        $zip->close();

        $this->artisan('actividades:fotos-limpiar-locales-blob --force --limpiar-zips --limit=4 --mostrar=0')
            ->assertExitCode(0);

        Storage::disk('public')->assertMissing('actividades_archivadas/lote.zip');
        $this->assertSame('deleted', DB::table('actividad_fotos')->where('id', $photoId)->value('foto_zip_local_estado'));
    }

    public function test_cache_pdf_solo_elimina_archivos_vencidos_y_respeta_limite_incremental(): void
    {
        config([
            'actividad_fotos.cleanup.enabled' => true,
            'actividad_fotos.cleanup.pdf_cache_ttl_hours' => 48,
            'actividad_fotos.cleanup.pdf_cache_limit' => 1,
        ]);
        Storage::disk('public')->put('actividades/pdf_cache/old-1.pdf', 'viejo');
        Storage::disk('public')->put('actividades/pdf_cache/old-2.pdf', 'viejo');
        Storage::disk('public')->put('actividades/pdf_cache/fresh.pdf', 'nuevo');
        touch(Storage::disk('public')->path('actividades/pdf_cache/old-1.pdf'), now()->subDays(3)->timestamp);
        touch(Storage::disk('public')->path('actividades/pdf_cache/old-2.pdf'), now()->subDays(3)->timestamp);

        $this->artisan('actividades:fotos-limpiar-locales-blob --force --limpiar-cache-pdf --limit=4 --mostrar=0')
            ->assertExitCode(0);

        Storage::disk('public')->assertExists('actividades/pdf_cache/fresh.pdf');
        $remainingOld = (int) Storage::disk('public')->exists('actividades/pdf_cache/old-1.pdf')
            + (int) Storage::disk('public')->exists('actividades/pdf_cache/old-2.pdf');
        $this->assertSame(1, $remainingOld);
    }

    private function createSchema(): void
    {
        Schema::create('actividades', function (Blueprint $table) {
            $table->id();
            $table->date('fecha')->nullable();
            $this->photoColumns($table);
            $table->timestamps();
        });
        Schema::create('actividad_fotos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('actividad_id');
            $this->photoColumns($table);
            $table->timestamps();
        });
    }

    private function photoColumns(Blueprint $table): void
    {
        $table->string('foto_path')->nullable();
        $table->string('foto_blob_path')->nullable();
        $table->dateTime('foto_blob_copiada_at')->nullable();
        $table->string('foto_archivo_zip_path')->nullable();
        $table->dateTime('foto_eliminada_at')->nullable();
        $table->string('foto_blob_estado')->default('pending');
        $table->string('foto_blob_sha256')->nullable();
        $table->unsignedBigInteger('foto_blob_size')->nullable();
        $table->dateTime('foto_blob_verificada_at')->nullable();
        $table->unsignedInteger('foto_blob_intentos')->default(0);
        $table->dateTime('foto_blob_reintentar_at')->nullable();
        $table->text('foto_blob_ultimo_error')->nullable();
        $table->string('foto_local_estado')->default('pending');
        $table->dateTime('foto_local_eliminada_at')->nullable();
        $table->string('foto_thumbnail_path')->nullable();
        $table->string('foto_thumbnail_blob_path')->nullable();
        $table->string('foto_thumbnail_blob_estado')->default('pending');
        $table->string('foto_thumbnail_blob_sha256')->nullable();
        $table->unsignedBigInteger('foto_thumbnail_blob_size')->nullable();
        $table->dateTime('foto_thumbnail_blob_verificada_at')->nullable();
        $table->unsignedInteger('foto_thumbnail_blob_intentos')->default(0);
        $table->dateTime('foto_thumbnail_blob_reintentar_at')->nullable();
        $table->text('foto_thumbnail_blob_ultimo_error')->nullable();
        $table->string('foto_thumbnail_local_estado')->default('pending');
        $table->dateTime('foto_thumbnail_local_eliminada_at')->nullable();
        $table->string('foto_zip_local_estado')->default('pending');
        $table->dateTime('foto_zip_local_eliminada_at')->nullable();
    }

    private function insertActivity(array $overrides = []): int
    {
        return DB::table('actividades')->insertGetId(array_merge([
            'fecha' => '2026-12-13', 'foto_path' => null, 'foto_blob_estado' => 'pending',
            'foto_local_estado' => 'pending', 'foto_thumbnail_blob_estado' => 'pending',
            'foto_thumbnail_local_estado' => 'pending', 'foto_blob_intentos' => 0,
            'foto_thumbnail_blob_intentos' => 0, 'foto_zip_local_estado' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    private function photoRow(int $activityId, array $overrides = []): array
    {
        return array_merge([
            'actividad_id' => $activityId, 'foto_path' => null, 'foto_blob_estado' => 'pending',
            'foto_local_estado' => 'pending', 'foto_thumbnail_blob_estado' => 'pending',
            'foto_thumbnail_local_estado' => 'pending', 'foto_blob_intentos' => 0,
            'foto_thumbnail_blob_intentos' => 0, 'foto_zip_local_estado' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ], $overrides);
    }
}

class FakeActividadFotoBlobStorage extends ActividadFotoBlobStorage
{
    public array $blobs = [];
    public int $puts = 0;
    public int $verifications = 0;
    public bool $failVerification = false;
    public $onVerified = null;

    public function usesAzure(): bool
    {
        return true;
    }

    public function resetMetrics(): void
    {
    }

    public function metrics(): array
    {
        return ['azure_head' => $this->verifications, 'azure_put' => $this->puts];
    }

    public function seed(string $path, string $content): void
    {
        $this->blobs[$path] = $content;
    }

    public function verifyIntegrity(string $path, string $expectedSha256, int $expectedSize, bool $repairMetadata = true): array
    {
        $this->verifications++;
        if ($this->failVerification) {
            throw new \RuntimeException('fallo transitorio simulado');
        }
        if (!array_key_exists($path, $this->blobs)) {
            return ['ok' => false, 'reason' => 'missing'];
        }
        $content = $this->blobs[$path];
        if (strlen($content) !== $expectedSize) {
            return ['ok' => false, 'reason' => 'size_mismatch'];
        }
        if (!hash_equals(hash('sha256', $content), $expectedSha256)) {
            return ['ok' => false, 'reason' => 'sha256_mismatch'];
        }
        if ($this->onVerified) {
            $callback = $this->onVerified;
            $this->onVerified = null;
            $callback();
        }
        return ['ok' => true, 'source' => 'fake'];
    }

    public function putPublicFile(string $sourcePath, string $targetPath, array $integrity = []): void
    {
        $this->puts++;
        $this->blobs[$targetPath] = Storage::disk('public')->get($sourcePath);
    }

    public function putStream(string $targetPath, $stream, string $contentType, array $integrity = []): void
    {
        $this->puts++;
        $this->blobs[$targetPath] = stream_get_contents($stream);
    }
}
