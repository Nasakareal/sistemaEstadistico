# Pipeline incremental de fotos de actividades

## Despliegue Ubuntu

Ejecutar fuera de las 05:00 y con `ACTIVIDAD_FOTOS_CLEANUP_ENABLED=false`:

```bash
cd /var/www/sistemaEstadistico
php artisan config:clear
php artisan migrate:status
php artisan migrate --force --path=database/migrations/2026_12_13_010000_add_blob_pipeline_state_to_actividad_photos.php
php artisan migrate --force --path=database/migrations/2026_12_13_011000_add_blob_pipeline_indexes_to_actividad_photos.php
php artisan migrate --force --path=database/migrations/2026_12_13_012000_add_actividad_foto_consolidation_state.php
php artisan config:cache
php artisan schedule:list
```

La segunda migración solicita `ALGORITHM=INPLACE, LOCK=NONE`. Si MySQL no puede
crear los índices online, falla en vez de degradarse silenciosamente a un bloqueo
de escrituras. En tablas grandes debe ejecutarse en una ventana de baja actividad
y vigilar metadata locks, IOPS, espacio temporal y réplica.

Variables iniciales recomendadas:

```dotenv
ACTIVIDAD_FOTOS_PIPELINE_ENABLED=false
ACTIVIDAD_FOTOS_PIPELINE_LIMIT=50
ACTIVIDAD_FOTOS_PIPELINE_MAX_SECONDS=180
ACTIVIDAD_FOTOS_PIPELINE_MEMORY_MB=192
ACTIVIDAD_FOTOS_PIPELINE_LOCK_SECONDS=900
ACTIVIDAD_FOTOS_PIPELINE_CACHE_STORE=
ACTIVIDAD_FOTOS_PIPELINE_SCHEDULE_TIME=05:30
ACTIVIDAD_FOTOS_BACKOFF_BASE_MINUTES=15
ACTIVIDAD_FOTOS_BACKOFF_MAX_MINUTES=1440
ACTIVIDAD_FOTOS_CLEANUP_ENABLED=false
ACTIVIDAD_FOTOS_CLEANUP_LIMIT=25
ACTIVIDAD_FOTOS_CLEANUP_ZIP_LIMIT=5
ACTIVIDAD_FOTOS_PDF_CACHE_TTL_HOURS=48
ACTIVIDAD_FOTOS_PDF_CACHE_LIMIT=100
ACTIVIDAD_FOTOS_READ_MODE=hybrid
ACTIVIDAD_FOTOS_DUAL_WRITE_ENABLED=true
ACTIVIDAD_FOTOS_LEGACY_PIPELINE_ENABLED=true
ACTIVIDAD_FOTOS_LEGACY_ALIASES_ENABLED=true
ACTIVIDAD_FOTOS_CONSOLIDATION_LIMIT=50
ACTIVIDAD_FOTOS_VERIFICATION_ENABLED=false
ACTIVIDAD_FOTOS_VERIFICATION_LIMIT=20
ACTIVIDAD_FOTOS_VERIFICATION_MAX_OPERATIONS=20
ACTIVIDAD_FOTOS_VERIFICATION_MAX_DOWNLOAD_BYTES=20971520
ACTIVIDAD_FOTOS_VERIFICATION_REPAIR_METADATA=false
ACTIVIDAD_FOTOS_VERIFICATION_SCHEDULE_TIME=06:10
```

En una sola VM el cache `file` proporciona exclusión entre procesos del host. En
varias VM se debe configurar Redis y usar:

```dotenv
ACTIVIDAD_FOTOS_PIPELINE_CACHE_STORE=redis
```

## Canario sin eliminación local

Primero, sólo lectura (puede hacer HEAD/GET de Azure, pero no PUT ni MySQL):

```bash
php artisan actividades:fotos-migrar-blob --dry-run --limit=50 --max-seconds=300 --memory-mb=256 --mostrar=50
```

Después, migración/verificación de hasta 50 operaciones sin ejecutar limpieza:

```bash
php artisan actividades:fotos-migrar-blob --limit=50 --max-seconds=300 --memory-mb=256 --mostrar=50
```

No ejecutar el comando de limpieza durante el canario. Incluso si alguien añade
`--force`, el borrado permanece bloqueado mientras
`ACTIVIDAD_FOTOS_CLEANUP_ENABLED=false`.

## Consolidación por etapas

El comando no depende de las cifras observadas durante la auditoría. Clasifica
cada actividad dentro de una transacción y bloquea su fila antes de leer las
fotografías. Sin `--execute` no escribe nada:

```bash
php artisan actividades:fotos-consolidar --limit=50 --after-id=0 --json
php artisan actividades:fotos-consolidar --execute --limit=50 --after-id=0 --json
```

Continuar por lotes usando `last_id` del JSON. Las coincidencias múltiples y las
divergencias quedan en `manual_required`; nunca se elige automáticamente:

```bash
php artisan actividades:fotos-consolidar --execute --activity-id=123 --principal-photo-id=456 --json
php artisan actividades:fotos-consolidar --execute --activity-id=123 --import-legacy --json
```

`--import-legacy` copia sólo referencias y estados a `actividad_fotos`; reutiliza
la ruta Blob y no hace HEAD, GET, PUT ni elimina el archivo local.

Consultas de paridad:

```sql
SELECT estado, clasificacion, COUNT(*)
FROM actividad_foto_consolidaciones
GROUP BY estado, clasificacion;

SELECT COUNT(*) AS principales_duplicadas
FROM (
  SELECT actividad_id FROM actividad_fotos
  WHERE es_principal = 1
  GROUP BY actividad_id HAVING COUNT(*) > 1
) x;

SELECT COUNT(*) AS actividades_con_foto_sin_principal
FROM actividades a
WHERE EXISTS (SELECT 1 FROM actividad_fotos af WHERE af.actividad_id=a.id)
  AND NOT EXISTS (
    SELECT 1 FROM actividad_fotos af
    WHERE af.actividad_id=a.id AND af.es_principal=1
  );
```

Después de resolver todos los `manual_required`, mantener `hybrid` y escritura
dual al menos un ciclo funcional completo. Luego cambiar, en despliegues
separados y reversibles:

```dotenv
ACTIVIDAD_FOTOS_READ_MODE=canonical
ACTIVIDAD_FOTOS_DUAL_WRITE_ENABLED=false
ACTIVIDAD_FOTOS_LEGACY_PIPELINE_ENABLED=false
ACTIVIDAD_FOTOS_LEGACY_ALIASES_ENABLED=false
```

Cada cambio requiere `php artisan config:cache`. Las columnas legacy permanecen
físicamente y permiten volver inmediatamente a `READ_MODE=legacy`, activar
escritura dual y reactivar el pipeline legacy.

Antes de volver a `READ_MODE=legacy` después de haber desactivado escritura
dual, reconstruir los espejos de las actividades/fotos modificadas desde el
instante del corte. Sin `--execute` sólo informa:

```bash
php artisan actividades:fotos-sincronizar-legacy --since=2026-12-13T18:00:00-06:00 --limit=500
php artisan actividades:fotos-sincronizar-legacy --execute --since=2026-12-13T18:00:00-06:00 --limit=500
```

Continuar con `--after-id` usando `lastId`. Si no existe una marca temporal
confiable, omitir `--since` y recorrer todos los principales canónicos. Este
comando usa el mismo candado y orden de bloqueos que consolidación/pipeline.

## Verificación gradual de Azure

Los estados son distintos:

- `referenced`: existe una ruta persistida; no se consultó Azure.
- `exists`: un HEAD confirmó existencia/tamaño, pero no SHA-256.
- `verified`: tamaño y SHA-256 fueron verificados por metadata confiable o GET.

El despliegue deja la verificación deshabilitada. Los blobs históricos con ruta
quedan `referenced`; sólo los locales sin ruta Blob entran en la cola de subida.
Canario con un máximo estricto de operaciones y transferencia:

```bash
php artisan actividades:fotos-verificar-blob --dry-run --limit=50 --max-operations=50 --max-download-bytes=52428800
```

Habilitación controlada:

```dotenv
ACTIVIDAD_FOTOS_VERIFICATION_ENABLED=true
ACTIVIDAD_FOTOS_VERIFICATION_LIMIT=50
ACTIVIDAD_FOTOS_VERIFICATION_MAX_OPERATIONS=50
ACTIVIDAD_FOTOS_VERIFICATION_MAX_DOWNLOAD_BYTES=52428800
ACTIVIDAD_FOTOS_VERIFICATION_REPAIR_METADATA=false
```

Una referencia `exists` sólo se vuelve a considerar con
`--include-existence-checked`. Reparar metadata requiere simultáneamente la
variable `ACTIVIDAD_FOTOS_VERIFICATION_REPAIR_METADATA=true` y la opción
`--repair-metadata`. Ninguna referencia `referenced` o `exists` autoriza limpieza
local: la limpieza exige estado `verified`, hash, tamaño y una nueva comprobación
de integridad dentro del presupuesto operativo de esa ejecución.

## Validación

```bash
grep actividad_fotos_pipeline_metrics storage/logs/laravel.log | tail -20
php artisan schedule:list
```

```sql
SELECT foto_blob_estado, COUNT(*) FROM actividad_fotos GROUP BY foto_blob_estado;
SELECT foto_thumbnail_blob_estado, COUNT(*) FROM actividad_fotos GROUP BY foto_thumbnail_blob_estado;
SELECT foto_blob_estado, COUNT(*) FROM actividades GROUP BY foto_blob_estado;
SELECT COUNT(*) AS reintentos_vencidos
FROM actividad_fotos
WHERE foto_blob_estado = 'retry' AND foto_blob_reintentar_at <= NOW();
SHOW INDEX FROM actividad_fotos;
SHOW INDEX FROM actividades;
```

Comparar antes/después: duración, CPU, RSS, IOPS y load average entre 04:45–06:00;
filas examinadas/afectadas, bytes de binlog, `Threads_running` y slow queries;
HEAD/GET/PUT, metadata PUT y bytes transferidos en Azure; pendientes, reintentos,
errores, memoria pico y escrituras MySQL de cada `METRICAS_JSON`.

## Habilitación posterior de limpieza

Sólo tras varios canarios correctos:

```dotenv
ACTIVIDAD_FOTOS_CLEANUP_ENABLED=true
```

```bash
php artisan config:cache
php artisan actividades:fotos-limpiar-locales-blob --limit=50 --limpiar-zips --limpiar-cache-pdf --mostrar=50
```

El comando anterior sigue siendo reporte. Revisar resultados antes de una futura
ejecución con `--force`.

## Reversión

1. Establecer `ACTIVIDAD_FOTOS_PIPELINE_ENABLED=false`,
   `ACTIVIDAD_FOTOS_VERIFICATION_ENABLED=false` y
   `ACTIVIDAD_FOTOS_CLEANUP_ENABLED=false`, y ejecutar
   `php artisan config:cache`.
2. Para revertir el corte canónico sin perder datos, usar
   `ACTIVIDAD_FOTOS_READ_MODE=legacy`,
   `ACTIVIDAD_FOTOS_DUAL_WRITE_ENABLED=true`,
   `ACTIVIDAD_FOTOS_LEGACY_PIPELINE_ENABLED=true` y
   `ACTIVIDAD_FOTOS_LEGACY_ALIASES_ENABLED=true`.
3. Detener o retirar temporalmente la entrada del scheduler del pipeline.
4. Revertir el código de aplicación a la versión anterior, conservando las
   columnas e índices aditivos.
5. No ejecutar `migrate:rollback` durante una incidencia: eliminaría el estado de
   progreso y obligaría a reconstruirlo.
6. Los archivos locales no se borran con la configuración inicial; los uploads
   Blob son idempotentes y permanecen utilizables por la aplicación anterior.
