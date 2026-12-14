<?php

namespace Tests\Unit;

use App\Models\Actividad;
use App\Models\ActividadFoto;
use App\Http\Controllers\ActividadFotoArchivoController;
use App\Http\Controllers\Api\ActividadController as ApiActividadController;
use App\Http\Controllers\Api\FeedController as ApiFeedController;
use App\Http\Controllers\HomeController;
use App\Services\Fotos\ActividadFotoBlobStorage;
use App\Services\Fotos\ActividadFotoLocalDeletionService;
use App\Services\Fotos\ActividadFotoPipelineLock;
use App\Services\Fotos\ActividadFotoPrincipalService;
use App\Services\ActividadInformeService;
use App\Services\Fomento\Hojas\NovRelSheetService as FomentoNovRelSheetService;
use App\Services\Siniestros\Hojas\NovRelSheetService as SiniestrosNovRelSheetService;
use App\Services\VialidadesUrbanas\Hojas\NovRelSheetService as VialidadesNovRelSheetService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActividadFotoConsolidationBehaviorTest extends TestCase
{
    private string $diskRoot;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'actividad_consolidation_test',
            'database.connections.actividad_consolidation_test' => [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
                'foreign_key_constraints' => false,
            ],
            'actividad_fotos.consolidation.read_mode' => 'hybrid',
            'actividad_fotos.consolidation.dual_write_enabled' => true,
            'actividad_fotos.consolidation.limit' => 500,
            'actividad_fotos.verification.enabled' => true,
            'actividad_fotos.verification.repair_metadata' => false,
        ]);
        DB::purge('actividad_consolidation_test');
        DB::setDefaultConnection('actividad_consolidation_test');
        Cache::flush();
        $this->diskRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'actividad_consolidation_' . uniqid('', true);
        File::ensureDirectoryExists($this->diskRoot);
        config(['filesystems.disks.public.root' => $this->diskRoot]);
        Storage::forgetDisk('public');
        $this->createSchema();
    }

    protected function tearDown(): void
    {
        Storage::forgetDisk('public');
        if (isset($this->diskRoot) && is_dir($this->diskRoot)) File::deleteDirectory($this->diskRoot);
        parent::tearDown();
    }

    public function test_legacy_only_is_consolidated_once_and_reuses_blob_path(): void
    {
        $id = $this->activity([
            'foto_path' => 'actividades/legacy.jpg',
            'foto_blob_path' => 'actividades/originales/existente.jpg',
            'foto_hash' => str_repeat('a', 64),
        ]);

        $this->artisan("actividades:fotos-consolidar --execute --sin-lock --activity-id={$id}")->assertExitCode(0);
        $this->artisan("actividades:fotos-consolidar --execute --sin-lock --activity-id={$id}")->assertExitCode(0);

        $this->assertSame(1, DB::table('actividad_fotos')->where('actividad_id', $id)->count());
        $photo = DB::table('actividad_fotos')->where('actividad_id', $id)->first();
        $this->assertSame('actividades/originales/existente.jpg', $photo->foto_blob_path);
        $this->assertSame(1, (int) $photo->es_principal);
        $this->assertSame($id, (int) $photo->principal_actividad_id);
        $this->assertSame('resolved', DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->value('estado'));
    }

    public function test_multiple_matches_remain_unresolved_until_explicit_selection(): void
    {
        $hash = str_repeat('b', 64);
        $id = $this->activity(['foto_path' => 'legacy/doble.jpg', 'foto_hash' => $hash]);
        $first = $this->photo($id, ['foto_path' => 'normal/a.jpg', 'foto_hash' => $hash]);
        $this->photo($id, ['foto_path' => 'normal/b.jpg', 'foto_hash' => $hash]);

        $this->artisan("actividades:fotos-consolidar --execute --sin-lock --activity-id={$id}")->assertExitCode(0);
        $this->assertSame('manual_required', DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->value('estado'));
        $this->assertSame(0, DB::table('actividad_fotos')->where('es_principal', 1)->count());

        $this->artisan("actividades:fotos-consolidar --execute --sin-lock --activity-id={$id} --principal-photo-id={$first}")
            ->assertExitCode(0);
        $this->assertSame($first, (int) DB::table('actividad_fotos')->where('es_principal', 1)->value('id'));
        $this->assertSame('manual', DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->value('clasificacion'));
    }

    public function test_divergent_reference_is_not_imported_automatically(): void
    {
        $id = $this->activity(['foto_path' => 'legacy/unica.jpg', 'foto_hash' => str_repeat('c', 64)]);
        $this->photo($id, ['foto_path' => 'normal/otra.jpg', 'foto_hash' => str_repeat('d', 64)]);

        $this->artisan("actividades:fotos-consolidar --execute --sin-lock --activity-id={$id}")->assertExitCode(0);

        $this->assertSame(1, DB::table('actividad_fotos')->where('actividad_id', $id)->count());
        $this->assertSame('divergent', DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->value('clasificacion'));
        $this->assertSame('manual_required', DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->value('estado'));
    }

    public function test_shared_zip_never_identifies_one_photo_among_different_entries(): void
    {
        $id = $this->activity(['foto_archivo_zip_path' => 'archivo/historico-compartido.zip']);
        $first = $this->photo($id, [
            'foto_path' => 'normal/entrada-1.jpg', 'foto_hash' => str_repeat('1', 64),
            'foto_archivo_zip_path' => 'archivo/historico-compartido.zip',
        ]);
        $second = $this->photo($id, [
            'foto_path' => 'normal/entrada-2.jpg', 'foto_hash' => str_repeat('2', 64),
            'foto_archivo_zip_path' => 'archivo/historico-compartido.zip',
        ]);

        $this->artisan("actividades:fotos-consolidar --execute --sin-lock --activity-id={$id}")->assertExitCode(0);

        $audit = DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->first();
        $detail = json_decode($audit->detalle, true);
        $this->assertSame('divergent', $audit->clasificacion);
        $this->assertSame('manual_required', $audit->estado);
        $this->assertSame([], $detail['candidate_photo_ids']);
        $this->assertEqualsCanonicalizing([$first, $second], $detail['all_photo_ids']);
        $this->assertSame(0, DB::table('actividad_fotos')->where('actividad_id', $id)->where('es_principal', 1)->count());
    }

    public function test_matching_original_path_with_different_hash_is_contradictory(): void
    {
        $id = $this->activity([
            'foto_path' => 'actividades/misma-ruta.jpg',
            'foto_hash' => str_repeat('a', 64),
        ]);
        $photoId = $this->photo($id, [
            'foto_path' => 'actividades/misma-ruta.jpg',
            'foto_hash' => str_repeat('b', 64),
        ]);

        $this->artisan("actividades:fotos-consolidar --execute --sin-lock --activity-id={$id}")->assertExitCode(0);

        $audit = DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->first();
        $detail = json_decode($audit->detalle, true);
        $this->assertSame('manual_required', $audit->estado);
        $this->assertContains($photoId, $detail['contradictory_photo_ids']);
        $this->assertSame('actividades/misma-ruta.jpg', DB::table('actividades')->where('id', $id)->value('foto_path'));
        $this->assertSame(0, DB::table('actividad_fotos')->where('id', $photoId)->value('es_principal'));
    }

    public function test_thumbnail_match_is_only_auxiliary_and_deleted_photo_is_never_restored(): void
    {
        $id = $this->activity(['foto_thumbnail_path' => 'thumbs/compartida.jpg']);
        $photoId = $this->photo($id, [
            'foto_path' => 'normal/eliminada.jpg',
            'foto_thumbnail_path' => 'thumbs/compartida.jpg',
            'foto_eliminada_at' => now(),
        ]);
        $auxiliaryId = $this->photo($id, [
            'foto_path' => 'normal/activa.jpg',
            'foto_thumbnail_path' => 'thumbs/compartida.jpg',
        ]);

        $this->artisan("actividades:fotos-consolidar --execute --sin-lock --activity-id={$id}")->assertExitCode(0);

        $photo = DB::table('actividad_fotos')->find($photoId);
        $audit = DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->first();
        $detail = json_decode($audit->detalle, true);
        $this->assertNotNull($photo->foto_eliminada_at);
        $this->assertSame(0, (int) $photo->es_principal);
        $this->assertSame(0, (int) DB::table('actividad_fotos')->where('id', $auxiliaryId)->value('es_principal'));
        $this->assertContains($auxiliaryId, $detail['auxiliary_photo_ids']);
        $this->assertSame('manual_required', $audit->estado);
    }

    public function test_archived_match_remains_archived_when_selected(): void
    {
        $archivedAt = now()->subDay();
        $id = $this->activity([
            'foto_hash' => str_repeat('d', 64),
            'foto_archivada_at' => $archivedAt,
            'foto_archivo_zip_path' => 'archivo/actividad.zip',
        ]);
        $photoId = $this->photo($id, [
            'foto_hash' => str_repeat('d', 64),
            'foto_archivada_at' => $archivedAt,
            'foto_archivo_zip_path' => 'archivo/actividad.zip',
        ]);

        $this->artisan("actividades:fotos-consolidar --execute --sin-lock --activity-id={$id}")->assertExitCode(0);

        $photo = DB::table('actividad_fotos')->find($photoId);
        $this->assertNotNull($photo->foto_archivada_at);
        $this->assertSame(1, (int) $photo->es_principal);
        $this->assertSame('resolved', DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->value('estado'));
    }

    public function test_old_unique_match_is_moved_to_explicit_review_without_trusting_mirror(): void
    {
        $id = $this->activity([
            'foto_path' => 'normal/espejo-actual.jpg',
            'foto_hash' => str_repeat('c', 64),
        ]);
        $photoId = $this->photo($id, [
            'foto_path' => 'normal/espejo-actual.jpg',
            'foto_hash' => str_repeat('c', 64),
            'es_principal' => 1,
            'principal_actividad_id' => $id,
        ]);
        $originalFingerprint = str_repeat('f', 64);
        DB::table('actividad_foto_consolidaciones')->insert([
            'actividad_id' => $id, 'actividad_foto_id' => $photoId,
            'clasificacion' => 'unique_match', 'estado' => 'resolved',
            'origen_fingerprint' => $originalFingerprint, 'intentos' => 1,
            'detalle' => null, 'resuelto_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('actividades:fotos-consolidar --execute --recheck-resolved-unique --sin-lock --limit=10')
            ->assertExitCode(0);
        $audit = DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->first();
        $detail = json_decode($audit->detalle, true);
        $this->assertSame('unique_match_review', $audit->clasificacion);
        $this->assertSame('manual_required', $audit->estado);
        $this->assertSame($originalFingerprint, $audit->origen_fingerprint);
        $this->assertTrue($detail['requires_explicit_resolution']);
        $this->assertSame($photoId, (int) $audit->actividad_foto_id);

        $this->artisan('actividades:fotos-consolidar --execute --sin-lock --limit=10')->assertExitCode(0);
        $this->assertSame('manual_required', DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->value('estado'));

        $this->artisan("actividades:fotos-consolidar --execute --sin-lock --activity-id={$id} --import-legacy")
            ->assertExitCode(1);
        $this->assertSame(1, DB::table('actividad_fotos')->where('actividad_id', $id)->count());
        $this->assertSame('manual_required', DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->value('estado'));

        $this->artisan("actividades:fotos-consolidar --execute --sin-lock --activity-id={$id} --principal-photo-id={$photoId}")
            ->assertExitCode(0);
        $this->assertSame('resolved', DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->value('estado'));
    }

    public function test_pending_ambiguity_is_rechecked_without_rewriting_unchanged_audit(): void
    {
        $hash = str_repeat('9', 64);
        $id = $this->activity(['foto_path' => 'legacy/cambiante.jpg', 'foto_hash' => $hash]);
        $photoId = $this->photo($id, ['foto_path' => 'normal/distinta.jpg', 'foto_hash' => str_repeat('8', 64)]);
        $command = 'actividades:fotos-consolidar --execute --sin-lock --limit=10';

        $this->artisan($command)->assertExitCode(0);
        $attempts = (int) DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->value('intentos');
        $this->artisan($command)->assertExitCode(0);
        $this->assertSame($attempts, (int) DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->value('intentos'));

        DB::table('actividad_fotos')->where('id', $photoId)->update([
            'foto_path' => 'legacy/cambiante.jpg',
            'foto_hash' => $hash,
            'updated_at' => now(),
        ]);
        $this->artisan($command)->assertExitCode(0);

        $this->assertSame('resolved', DB::table('actividad_foto_consolidaciones')->where('actividad_id', $id)->value('estado'));
        $this->assertSame($photoId, (int) DB::table('actividad_fotos')->where('actividad_id', $id)->where('es_principal', 1)->value('id'));
    }

    public function test_manual_legacy_import_is_idempotent_after_retry(): void
    {
        $id = $this->activity(['foto_path' => 'legacy/manual.jpg', 'foto_hash' => str_repeat('e', 64)]);
        $this->photo($id, ['foto_path' => 'normal/other.jpg', 'foto_hash' => str_repeat('f', 64)]);

        $command = "actividades:fotos-consolidar --execute --sin-lock --activity-id={$id} --import-legacy";
        $this->artisan($command)->assertExitCode(0);
        $this->artisan($command)->assertExitCode(0);

        $this->assertSame(2, DB::table('actividad_fotos')->where('actividad_id', $id)->count());
        $this->assertSame(1, DB::table('actividad_fotos')->where('actividad_id', $id)->where('foto_path', 'legacy/manual.jpg')->count());
    }

    public function test_canonical_projection_preserves_legacy_contract_without_writing_parent(): void
    {
        config([
            'actividad_fotos.consolidation.read_mode' => 'canonical',
            'actividad_fotos.consolidation.dual_write_enabled' => false,
        ]);
        $id = $this->activity(['foto_path' => 'legacy/stale.jpg']);
        $photoId = $this->photo($id, [
            'foto_path' => 'normal/canonica.jpg', 'foto_blob_path' => 'blob/canonica.jpg',
            'es_principal' => 1, 'principal_actividad_id' => $id,
        ]);
        $activity = Actividad::query()->with('fotos')->findOrFail($id);
        $service = app(ActividadFotoPrincipalService::class);
        $projection = $service->legacyProjection($activity);

        $this->assertSame('normal/canonica.jpg', $projection['foto_path']);
        $this->assertSame('blob/canonica.jpg', $projection['foto_blob_path']);
        $this->assertFalse($service->syncLegacyMirror($activity, ActividadFoto::find($photoId)));
        $this->assertSame('legacy/stale.jpg', DB::table('actividades')->where('id', $id)->value('foto_path'));
    }

    public function test_shared_local_reference_is_not_deleted_with_one_activity(): void
    {
        Storage::disk('public')->put('actividades/shared.jpg', 'contenido');
        $a = $this->activity();
        $b = $this->activity();
        $photo = ActividadFoto::find($this->photo($a, ['foto_path' => 'actividades/shared.jpg']));
        $this->photo($b, ['foto_path' => 'actividades/shared.jpg']);

        $result = app(ActividadFotoLocalDeletionService::class)->deletePhoto($photo);

        $this->assertSame(1, $result['shared']);
        Storage::disk('public')->assertExists('actividades/shared.jpg');
    }

    public function test_verification_respects_operation_budget_and_never_uploads(): void
    {
        $blob = new BudgetActividadBlobStorage();
        $this->app->instance(ActividadFotoBlobStorage::class, $blob);
        $a = $this->activity();
        foreach (range(1, 3) as $n) {
            $hash = hash('sha256', "foto-{$n}");
            $this->photo($a, [
                'foto_path' => '', 'foto_blob_path' => "blob/{$n}.jpg", 'foto_hash' => $hash,
                'foto_blob_estado' => 'referenced',
            ]);
            $blob->properties["blob/{$n}.jpg"] = ['path' => "blob/{$n}.jpg", 'size' => 10, 'sha256' => $hash, 'metadata' => ['sha256' => $hash]];
        }

        $this->artisan('actividades:fotos-verificar-blob --sin-lock --limit=3 --max-operations=1 --max-download-bytes=0')
            ->assertExitCode(0);

        $this->assertSame(1, $blob->heads);
        $this->assertSame(1, DB::table('actividad_fotos')->where('foto_blob_estado', 'verified')->count());
        $this->assertSame(0, $blob->puts);
        $this->assertSame(0, $blob->gets);
    }

    public function test_verification_failure_uses_backoff_and_does_not_retry_immediately(): void
    {
        $blob = new BudgetActividadBlobStorage();
        $blob->throwOnInspect = true;
        $this->app->instance(ActividadFotoBlobStorage::class, $blob);
        $a = $this->activity();
        $photo = $this->photo($a, [
            'foto_blob_path' => 'blob/transient.jpg', 'foto_blob_estado' => 'referenced',
        ]);

        $command = 'actividades:fotos-verificar-blob --sin-lock --limit=1 --max-operations=2 --max-download-bytes=0';
        $this->artisan($command)->assertExitCode(1);
        $row = DB::table('actividad_fotos')->find($photo);
        $this->assertSame('retry', $row->foto_blob_estado);
        $this->assertNotNull($row->foto_blob_reintentar_at);
        $blob->throwOnInspect = false;
        $this->artisan($command)->assertExitCode(0);
        $this->assertSame(0, $blob->heads);
    }

    public function test_consolidation_uses_the_same_lock_as_blob_pipeline(): void
    {
        $id = $this->activity(['foto_path' => 'legacy/lock.jpg']);
        $lock = Cache::lock(ActividadFotoPipelineLock::KEY, 60);
        $this->assertTrue($lock->get());
        try {
            $this->artisan("actividades:fotos-consolidar --execute --activity-id={$id}")
                ->assertExitCode(1);
            $this->assertSame(0, DB::table('actividad_fotos')->count());
            $this->assertSame(0, DB::table('actividad_foto_consolidaciones')->count());
        } finally {
            $lock->release();
        }
    }

    public function test_legacy_read_mode_is_an_immediate_non_destructive_rollback(): void
    {
        config(['actividad_fotos.consolidation.read_mode' => 'legacy']);
        $id = $this->activity(['foto_path' => 'legacy/rollback.jpg']);
        $this->photo($id, [
            'foto_path' => 'normal/canonica.jpg', 'es_principal' => 1,
            'principal_actividad_id' => $id,
        ]);
        $activity = Actividad::query()->with('fotos')->findOrFail($id);

        $projection = app(ActividadFotoPrincipalService::class)->legacyProjection($activity);

        $this->assertSame('legacy/rollback.jpg', $projection['foto_path']);
        $this->assertSame(1, DB::table('actividad_fotos')->count());
    }

    public function test_rollback_mirror_rebuilds_changes_created_while_dual_write_was_disabled(): void
    {
        config([
            'actividad_fotos.consolidation.read_mode' => 'canonical',
            'actividad_fotos.consolidation.dual_write_enabled' => false,
        ]);
        $id = $this->activity(['foto_path' => 'legacy/anterior.jpg']);
        $photoId = $this->photo($id, [
            'foto_path' => 'normal/nueva.jpg',
            'foto_blob_path' => 'blob/nueva.jpg',
            'es_principal' => 1,
            'principal_actividad_id' => $id,
        ]);

        $this->artisan('actividades:fotos-sincronizar-legacy --sin-lock --limit=10')->assertExitCode(0);
        $this->assertSame('legacy/anterior.jpg', DB::table('actividades')->where('id', $id)->value('foto_path'));

        $this->artisan('actividades:fotos-sincronizar-legacy --execute --sin-lock --limit=10')->assertExitCode(0);
        $this->assertSame('normal/nueva.jpg', DB::table('actividades')->where('id', $id)->value('foto_path'));
        $this->assertSame('blob/nueva.jpg', DB::table('actividades')->where('id', $id)->value('foto_blob_path'));

        DB::table('actividad_fotos')->where('id', $photoId)->update([
            'foto_path' => 'normal/modificada.jpg',
            'updated_at' => now(),
        ]);
        $since = now()->subMinute()->toIso8601String();
        $this->artisan("actividades:fotos-sincronizar-legacy --execute --sin-lock --since={$since} --limit=10")
            ->assertExitCode(0);
        $this->assertSame('normal/modificada.jpg', DB::table('actividades')->where('id', $id)->value('foto_path'));
    }

    public function test_legacy_principal_url_serves_the_canonical_photo(): void
    {
        config(['actividad_fotos.consolidation.read_mode' => 'canonical']);
        $id = $this->activity(['foto_path' => 'legacy/stale.jpg']);
        $this->photo($id, [
            'foto_path' => 'normal/web.jpg', 'foto_blob_path' => 'blob/web.jpg',
            'foto_nombre_original' => 'web.jpg', 'es_principal' => 1,
            'principal_actividad_id' => $id,
        ]);
        $storage = new BudgetActividadBlobStorage();
        $this->app->instance(ActividadFotoBlobStorage::class, $storage);

        $response = app(ActividadFotoArchivoController::class)
            ->principal(Actividad::findOrFail($id), 'original');
        $this->assertSame(200, $response->status());
        $this->assertSame([
            'blob' => 'blob/web.jpg',
            'local' => 'normal/web.jpg',
            'name' => 'web.jpg',
        ], $response->getData(true));
    }

    public function test_mobile_serializer_keeps_old_top_level_fields_and_normalized_collection(): void
    {
        config(['actividad_fotos.consolidation.read_mode' => 'canonical']);
        $id = $this->activity(['foto_path' => 'legacy/stale-mobile.jpg']);
        $photoId = $this->photo($id, [
            'foto_path' => 'normal/mobile.jpg', 'foto_blob_path' => 'blob/mobile.jpg',
            'foto_thumbnail_path' => 'normal/mobile-thumb.jpg',
            'foto_nombre_original' => 'mobile.jpg', 'es_principal' => 1,
            'principal_actividad_id' => $id,
        ]);
        $activity = Actividad::query()->with('fotos')->findOrFail($id);
        $activity->setRelation('creador', null);
        $activity->setRelation('conduceLegalidadCaptura', null);
        $method = new \ReflectionMethod(ApiActividadController::class, 'withFotoUrls');
        $method->setAccessible(true);

        $payload = $method->invoke(app(ApiActividadController::class), $activity);

        $this->assertSame('normal/mobile.jpg', $payload['foto_path']);
        $this->assertSame('blob/mobile.jpg', $payload['foto_blob_path']);
        $this->assertStringContainsString("/actividad-fotos-principal/{$id}/original", $payload['foto_url']);
        $this->assertSame($photoId, (int) $payload['fotos'][0]['id']);
        $this->assertStringContainsString("/actividad-fotos/{$photoId}/original", $payload['fotos'][0]['foto_url']);
    }

    public function test_excel_consumers_use_canonical_photos_without_legacy_duplicate(): void
    {
        config(['actividad_fotos.consolidation.read_mode' => 'canonical']);
        $activity = new Actividad([
            'foto_path' => 'legacy/stale.xlsx.jpg',
            'foto_thumbnail_path' => 'legacy/stale-thumb.xlsx.jpg',
        ]);
        $activity->id = 77;
        $photo = new ActividadFoto([
            'foto_path' => 'normal/excel.jpg',
            'foto_thumbnail_path' => 'normal/excel-thumb.jpg',
        ]);
        $activity->setRelation('fotos', collect([$photo]));
        $grouped = collect([77 => collect([$photo])]);

        $fomento = new \ReflectionMethod(FomentoNovRelSheetService::class, 'rutasFotosActividad');
        $fomento->setAccessible(true);
        $siniestros = new \ReflectionMethod(SiniestrosNovRelSheetService::class, 'rutasFotosActividad');
        $siniestros->setAccessible(true);
        $vialidades = new \ReflectionMethod(VialidadesNovRelSheetService::class, 'rutasFotosActividad');
        $vialidades->setAccessible(true);

        $this->assertSame(['normal/excel-thumb.jpg'], $fomento->invoke(app(FomentoNovRelSheetService::class), $activity, $grouped));
        $this->assertSame(['normal/excel-thumb.jpg'], $siniestros->invoke(app(SiniestrosNovRelSheetService::class), $activity, $grouped));
        $this->assertSame(['normal/excel-thumb.jpg'], $vialidades->invoke(app(VialidadesNovRelSheetService::class), $activity));
    }

    public function test_pdf_blob_fallback_is_downloaded_once_and_then_uses_cache(): void
    {
        $storage = new BudgetActividadBlobStorage();
        $this->app->instance(ActividadFotoBlobStorage::class, $storage);
        $method = new \ReflectionMethod(ActividadInformeService::class, 'cacheBlobForPdf');
        $method->setAccessible(true);

        $first = $method->invoke(app(ActividadInformeService::class), 'blob/documental.jpg');
        $second = $method->invoke(app(ActividadInformeService::class), 'blob/documental.jpg');

        $this->assertSame($first, $second);
        $this->assertSame(1, $storage->gets);
        Storage::disk('public')->assertExists($first);
    }

    public function test_web_and_mobile_feeds_select_the_canonical_principal_without_n_plus_one(): void
    {
        config(['actividad_fotos.consolidation.read_mode' => 'canonical']);
        $id = $this->activity(['foto_path' => 'legacy/feed-stale.jpg']);
        $this->photo($id, ['foto_path' => 'normal/no-principal.jpg', 'orden' => 0]);
        $this->photo($id, [
            'foto_path' => 'normal/feed-principal.jpg', 'orden' => 5,
            'es_principal' => 1, 'principal_actividad_id' => $id,
        ]);

        foreach ([HomeController::class, ApiFeedController::class] as $controller) {
            $method = new \ReflectionMethod($controller, 'actividadFeedFotoPathSql');
            $method->setAccessible(true);
            $sql = $method->invoke(app($controller));
            $value = DB::table('actividades as a')->where('a.id', $id)->value(DB::raw("{$sql}"));
            $this->assertSame('normal/feed-principal.jpg', $value);
        }
    }

    private function createSchema(): void
    {
        Schema::create('actividades', function (Blueprint $table) {
            $table->id(); $table->date('fecha')->nullable();
            $table->unsignedBigInteger('created_by')->nullable(); $table->unsignedBigInteger('updated_by')->nullable();
            $this->photoColumns($table); $table->timestamps();
        });
        Schema::create('actividad_fotos', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('actividad_id');
            $this->photoColumns($table); $table->unsignedInteger('orden')->default(0);
            $table->boolean('es_principal')->default(false); $table->unsignedBigInteger('principal_actividad_id')->nullable()->unique();
            $table->unsignedBigInteger('created_by')->nullable(); $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::create('actividad_foto_consolidaciones', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('actividad_id')->unique(); $table->unsignedBigInteger('actividad_foto_id')->nullable();
            $table->string('clasificacion'); $table->string('estado'); $table->string('origen_fingerprint', 64);
            $table->unsignedInteger('intentos')->default(0); $table->text('ultimo_error')->nullable(); $table->json('detalle')->nullable();
            $table->dateTime('resuelto_at')->nullable(); $table->timestamps();
        });
    }

    private function photoColumns(Blueprint $table): void
    {
        $table->string('foto_path')->nullable(); $table->string('foto_blob_path')->nullable();
        $table->string('foto_nombre_original')->nullable(); $table->string('foto_hash')->nullable();
        $table->string('foto_thumbnail_path')->nullable(); $table->string('foto_thumbnail_blob_path')->nullable();
        $table->dateTime('foto_blob_copiada_at')->nullable(); $table->string('foto_archivo_zip_path')->nullable();
        $table->dateTime('foto_archivada_at')->nullable(); $table->dateTime('foto_eliminada_at')->nullable();
        foreach (['foto', 'foto_thumbnail'] as $prefix) {
            $table->string($prefix . '_blob_estado')->default('referenced');
            $table->string($prefix . '_blob_sha256')->nullable(); $table->unsignedBigInteger($prefix . '_blob_size')->nullable();
            $table->dateTime($prefix . '_blob_verificada_at')->nullable(); $table->unsignedInteger($prefix . '_blob_intentos')->default(0);
            $table->dateTime($prefix . '_blob_reintentar_at')->nullable(); $table->text($prefix . '_blob_ultimo_error')->nullable();
            $table->string($prefix . '_local_estado')->default('pending'); $table->dateTime($prefix . '_local_eliminada_at')->nullable();
        }
        $table->string('foto_zip_local_estado')->default('pending'); $table->dateTime('foto_zip_local_eliminada_at')->nullable();
    }

    private function activity(array $values = []): int
    {
        return DB::table('actividades')->insertGetId(array_merge([
            'fecha' => '2026-12-13', 'foto_path' => null, 'foto_blob_estado' => 'referenced',
            'foto_thumbnail_blob_estado' => 'referenced', 'foto_local_estado' => 'pending',
            'foto_thumbnail_local_estado' => 'pending', 'foto_blob_intentos' => 0,
            'foto_thumbnail_blob_intentos' => 0, 'foto_zip_local_estado' => 'pending',
            'created_at' => now(), 'updated_at' => now(),
        ], $values));
    }

    private function photo(int $activityId, array $values = []): int
    {
        return DB::table('actividad_fotos')->insertGetId(array_merge([
            'actividad_id' => $activityId, 'foto_path' => '', 'foto_blob_estado' => 'referenced',
            'foto_thumbnail_blob_estado' => 'referenced', 'foto_local_estado' => 'pending',
            'foto_thumbnail_local_estado' => 'pending', 'foto_blob_intentos' => 0,
            'foto_thumbnail_blob_intentos' => 0, 'foto_zip_local_estado' => 'pending',
            'orden' => 0, 'es_principal' => 0, 'principal_actividad_id' => null,
            'created_at' => now(), 'updated_at' => now(),
        ], $values));
    }
}

class BudgetActividadBlobStorage extends ActividadFotoBlobStorage
{
    public array $properties = [];
    public int $heads = 0;
    public int $gets = 0;
    public int $puts = 0;
    public bool $throwOnInspect = false;

    public function resetMetrics(): void { $this->heads = $this->gets = $this->puts = 0; }
    public function usesAzure(): bool { return true; }
    public function metrics(): array { return ['azure_head' => $this->heads, 'azure_get' => $this->gets, 'azure_put' => $this->puts, 'azure_metadata_put' => 0, 'azure_bytes_downloaded' => 0]; }
    public function inspect(?string $path, bool $refresh = false): ?array { $this->heads++; if ($this->throwOnInspect) throw new \RuntimeException('transient'); return $this->properties[(string) $path] ?? null; }
    public function verifyIntegrity(string $path, string $expectedSha256, int $expectedSize, bool $repairMetadata = true): array { $this->gets++; return ['ok' => true, 'source' => 'fake']; }
    public function response(?string $blobPath, ?string $localPath, ?string $downloadName = null) { return response()->json(['blob' => $blobPath, 'local' => $localPath, 'name' => $downloadName]); }
    public function downloadToPublic(string $blobPath, string $targetPath): int { $this->gets++; Storage::disk('public')->put($targetPath, 'imagen-cache'); return 12; }
}
