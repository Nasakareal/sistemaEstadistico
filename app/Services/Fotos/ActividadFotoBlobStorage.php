<?php

namespace App\Services\Fotos;

use App\Models\Actividad;
use App\Models\ActividadFoto;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActividadFotoBlobStorage
{
    private $client;
    private array $metrics = [
        'azure_head' => 0,
        'azure_get' => 0,
        'azure_put' => 0,
        'azure_metadata_put' => 0,
        'azure_bytes_uploaded' => 0,
        'azure_bytes_downloaded' => 0,
    ];

    private array $propertiesCache = [];

    public function usesAzure(): bool
    {
        return (bool) config('services.azure_storage.fotos_enabled', false);
    }

    public function exists(?string $path): bool
    {
        return $this->inspect($path) !== null;
    }

    /**
     * Devuelve propiedades suficientes para validar integridad sin descargar el
     * contenido. El resultado se memoriza durante una sola ejecucion artisan.
     */
    public function inspect(?string $path, bool $refresh = false): ?array
    {
        $path = $this->normalizeBlobPath($path);

        if ($path === '') {
            return null;
        }

        if (!$refresh && array_key_exists($path, $this->propertiesCache)) {
            return $this->propertiesCache[$path];
        }

        try {
            $this->metrics['azure_head']++;
            $result = $this->client()->getBlobProperties($this->container(), $path);
            $properties = $result->getProperties();
            $metadata = array_change_key_case((array) $result->getMetadata(), CASE_LOWER);

            return $this->propertiesCache[$path] = [
                'path' => $path,
                'size' => (int) $properties->getContentLength(),
                'content_md5' => (string) $properties->getContentMD5(),
                'sha256' => strtolower(trim((string) ($metadata['sha256'] ?? ''))),
                'metadata' => $metadata,
            ];
        } catch (\Throwable $e) {
            if (!$this->isNotFound($e)) {
                throw $e;
            }
        }

        return $this->propertiesCache[$path] = null;
    }

    /**
     * Valida tamaño y SHA-256. Para Blobs historicos sin metadata descarga una
     * sola vez el contenido y, si coincide, guarda la metadata para evitar GETs
     * posteriores. En dry-run repairMetadata debe ser false.
     */
    public function verifyIntegrity(
        string $path,
        string $expectedSha256,
        int $expectedSize,
        bool $repairMetadata = true
    ): array {
        $path = $this->normalizeBlobPath($path);
        $expectedSha256 = strtolower(trim($expectedSha256));
        $properties = $this->inspect($path);

        if ($properties === null) {
            return ['ok' => false, 'reason' => 'missing'];
        }

        if ((int) $properties['size'] !== $expectedSize) {
            return ['ok' => false, 'reason' => 'size_mismatch', 'actual_size' => $properties['size']];
        }

        if ($expectedSha256 !== '' && hash_equals($expectedSha256, (string) $properties['sha256'])) {
            return ['ok' => true, 'source' => 'metadata'];
        }

        if ($expectedSha256 === '') {
            return ['ok' => false, 'reason' => 'missing_expected_hash'];
        }

        $actualSha256 = $this->downloadSha256($path);
        if (!hash_equals($expectedSha256, $actualSha256)) {
            return ['ok' => false, 'reason' => 'sha256_mismatch', 'actual_sha256' => $actualSha256];
        }

        if ($repairMetadata) {
            $metadata = (array) ($properties['metadata'] ?? []);
            $metadata['sha256'] = $expectedSha256;
            $metadata['size'] = (string) $expectedSize;
            $this->metrics['azure_metadata_put']++;
            $this->client()->setBlobMetadata($this->container(), $path, $metadata);
            $properties['sha256'] = $expectedSha256;
            $properties['metadata'] = $metadata;
            $this->propertiesCache[$path] = $properties;
        }

        return ['ok' => true, 'source' => 'download'];
    }

    public function response(?string $blobPath, ?string $localPath, ?string $downloadName = null)
    {
        $blobPath = $this->normalizeBlobPath($blobPath);
        $localPath = $this->normalizeLocalPath($localPath);

        if ($this->usesAzure() && $blobPath !== '') {
            try {
                return $this->azureResponse($blobPath, $downloadName ?: basename($blobPath));
            } catch (\Throwable $e) {
                if (!$this->isNotFound($e)) {
                    throw $e;
                }
            }
        }

        if ($localPath !== '') {
            $disk = Storage::disk('public');

            if ($disk->exists($localPath)) {
                return $disk->response(
                    $localPath,
                    $downloadName ?: basename($localPath),
                    [
                        'Content-Type' => $this->mimeTypeForPath($localPath),
                        'Cache-Control' => 'public, max-age=86400',
                        'X-Content-Type-Options' => 'nosniff',
                    ],
                    'inline'
                );
            }
        }

        abort(404);
    }

    public function putPublicFile(string $sourcePath, string $targetPath, array $integrity = []): void
    {
        $sourcePath = $this->normalizeLocalPath($sourcePath);
        $targetPath = $this->normalizeBlobPath($targetPath);

        if ($sourcePath === '' || $targetPath === '') {
            throw new RuntimeException('Ruta de foto de actividad vacia.');
        }

        $disk = Storage::disk('public');

        if (!$disk->exists($sourcePath)) {
            throw new RuntimeException('No existe la foto local: ' . $sourcePath);
        }

        $stream = fopen($disk->path($sourcePath), 'rb');

        if ($stream === false) {
            throw new RuntimeException('No se pudo abrir la foto local: ' . $sourcePath);
        }

        try {
            $this->putStream($targetPath, $stream, $this->mimeTypeForPath($sourcePath), $integrity);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /** Descarga bajo demanda a cache local; nunca se usa para barridos masivos. */
    public function downloadToPublic(string $blobPath, string $targetPath): int
    {
        $blobPath = $this->normalizeBlobPath($blobPath);
        $targetPath = $this->normalizeLocalPath($targetPath);
        if ($blobPath === '' || $targetPath === '') {
            throw new RuntimeException('Ruta Blob/cache vacía.');
        }
        $this->metrics['azure_get']++;
        $blob = $this->client()->getBlob($this->container(), $blobPath);
        $stream = $blob->getContentStream();
        $properties = $blob->getProperties();
        try {
            if (!Storage::disk('public')->put($targetPath, $stream)) {
                throw new RuntimeException('No se pudo escribir cache local desde Azure.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
        $bytes = $properties
            ? (int) $properties->getContentLength()
            : (int) Storage::disk('public')->size($targetPath);
        $this->metrics['azure_bytes_downloaded'] += $bytes;
        return $bytes;
    }

    public function putStream(string $targetPath, $stream, string $contentType, array $integrity = []): void
    {
        $targetPath = $this->normalizeBlobPath($targetPath);

        if ($targetPath === '') {
            throw new RuntimeException('Ruta destino de Blob vacia.');
        }

        $optionsClass = '\\MicrosoftAzure\\Storage\\Blob\\Models\\CreateBlockBlobOptions';
        $options = new $optionsClass();
        $options->setContentType($contentType ?: 'application/octet-stream');

        $sha256 = strtolower(trim((string) ($integrity['sha256'] ?? '')));
        $size = max(0, (int) ($integrity['size'] ?? 0));
        $md5 = strtolower(trim((string) ($integrity['md5'] ?? '')));
        $metadata = [];

        if ($sha256 !== '') {
            $metadata['sha256'] = $sha256;
        }
        if ($size > 0) {
            $metadata['size'] = (string) $size;
        }
        if ($metadata) {
            $options->setMetadata($metadata);
        }
        if (strlen($md5) === 32 && ctype_xdigit($md5)) {
            $options->setContentMD5(base64_encode(hex2bin($md5)));
        }

        $this->metrics['azure_put']++;
        $this->metrics['azure_bytes_uploaded'] += $size;
        $this->client()->createBlockBlob($this->container(), $targetPath, $stream, $options);
        unset($this->propertiesCache[$targetPath]);
    }

    public function resetMetrics(): void
    {
        foreach ($this->metrics as $key => $value) {
            $this->metrics[$key] = 0;
        }
        $this->propertiesCache = [];
    }

    public function metrics(): array
    {
        return $this->metrics;
    }

    private function azureResponse(string $path, string $downloadName): StreamedResponse
    {
        $blob = $this->client()->getBlob($this->container(), $path);
        $properties = $blob->getProperties();
        $stream = $blob->getContentStream();

        $headers = [
            'Content-Type' => $properties && $properties->getContentType()
                ? $properties->getContentType()
                : $this->mimeTypeForPath($path),
            'Content-Disposition' => 'inline; filename="' . $this->safeDownloadName($downloadName) . '"',
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($properties && $properties->getContentLength()) {
            $headers['Content-Length'] = $properties->getContentLength();
        }

        return response()->stream(function () use ($stream) {
            fpassthru($stream);

            if (is_resource($stream)) {
                fclose($stream);
            }
        }, 200, $headers);
    }

    private function downloadSha256(string $path): string
    {
        $this->metrics['azure_get']++;
        $blob = $this->client()->getBlob($this->container(), $path);
        $stream = $blob->getContentStream();
        $context = hash_init('sha256');
        $bytes = 0;

        try {
            while (!feof($stream)) {
                $chunk = fread($stream, 1024 * 1024);
                if ($chunk === false) {
                    throw new RuntimeException('No se pudo leer el Blob para verificar SHA-256: ' . $path);
                }
                $bytes += strlen($chunk);
                hash_update($context, $chunk);
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $this->metrics['azure_bytes_downloaded'] += $bytes;

        return hash_final($context);
    }

    public function makeBlobPath(Actividad $actividad, ?ActividadFoto $foto, string $sourcePath, string $kind): string
    {
        $kind = $kind === 'thumbnail' ? 'thumbnails' : 'originales';
        $sourcePath = $this->normalizeLocalPath($sourcePath);
        $fecha = $actividad->fecha ?: $actividad->created_at;

        try {
            $year = $fecha ? $fecha->format('Y') : now('America/Mexico_City')->format('Y');
        } catch (\Throwable $e) {
            $year = now('America/Mexico_City')->format('Y');
        }

        $fotoId = $foto ? ('foto_' . $foto->id) : 'principal';
        $fileName = $this->sanitizeFileName(basename($sourcePath));

        return 'actividades/' . $kind . '/' . $year
            . '/actividad_' . $actividad->id
            . '/' . $fotoId . '_' . $fileName;
    }

    public function normalizeLocalPath(?string $path): string
    {
        $path = str_replace('\\', '/', trim((string) $path));
        $path = preg_replace('#^https?://[^/]+/storage/#i', '', (string) $path);
        $path = preg_replace('#^/?storage/#', '', (string) $path);
        $path = preg_replace('#^/?public/#', '', (string) $path);

        return ltrim((string) $path, '/');
    }

    public function normalizeBlobPath(?string $path): string
    {
        $path = str_replace('\\', '/', trim((string) $path));
        $path = preg_replace('#^https?://[^/]+/fotos/#i', '', (string) $path);

        if (Str::startsWith($path, 'fotos/actividades/')) {
            $path = substr($path, strlen('fotos/'));
        }

        return ltrim((string) $path, '/');
    }

    public function mimeTypeForPath(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
        ][$extension] ?? 'application/octet-stream';
    }

    private function client()
    {
        if ($this->client) {
            return $this->client;
        }

        $clientClass = '\\MicrosoftAzure\\Storage\\Blob\\BlobRestProxy';

        if (!class_exists($clientClass)) {
            throw new RuntimeException('Instala microsoft/azure-storage-blob para guardar fotos de actividades en Azure.');
        }

        $accountName = trim((string) config('services.azure_storage.account_name'));
        $accountKey = trim((string) config('services.azure_storage.account_key'));

        if ($accountName === '' || $accountKey === '' || Str::startsWith($accountKey, 'PEGA_AQUI')) {
            throw new RuntimeException('Configura AZURE_STORAGE_NAME y AZURE_STORAGE_KEY para guardar fotos de actividades en Azure.');
        }

        $this->client = $clientClass::createBlobService($this->connectionString($accountName, $accountKey));

        return $this->client;
    }

    private function container(): string
    {
        $container = trim((string) config('services.azure_storage.fotos_container', 'fotos'));

        if ($container === '') {
            throw new RuntimeException('Configura AZURE_STORAGE_FOTOS_CONTAINER para guardar fotos de actividades en Azure.');
        }

        return $container;
    }

    private function connectionString(string $accountName, string $accountKey): string
    {
        $blobUrl = rtrim(trim((string) config('services.azure_storage.url')), '/');
        $parts = [
            'DefaultEndpointsProtocol=https',
            'AccountName=' . $accountName,
            'AccountKey=' . $accountKey,
        ];

        $parts[] = $blobUrl !== ''
            ? 'BlobEndpoint=' . $blobUrl
            : 'EndpointSuffix=core.windows.net';

        return implode(';', $parts);
    }

    private function sanitizeFileName(string $name): string
    {
        $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
        $name = trim((string) $name, "._-\t\n\r\0\x0B");

        return $name !== '' ? substr($name, 0, 140) : 'foto.jpg';
    }

    private function safeDownloadName(string $name): string
    {
        $name = str_replace(['"', '\\'], '', $name);

        return $name !== '' ? $name : 'foto.jpg';
    }

    private function isNotFound(\Throwable $e): bool
    {
        $errorCode = method_exists($e, 'getErrorCode') ? (string) $e->getErrorCode() : '';

        return (int) $e->getCode() === 404
            || in_array($errorCode, ['BlobNotFound', 'ContainerNotFound'], true);
    }
}
