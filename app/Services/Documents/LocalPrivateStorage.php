<?php

namespace App\Services\Documents;

use App\Enums\DocumentTypeEnum;
use App\Models\Document;
use App\Models\LegalCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Mime\MimeTypes;

/**
 * Adaptador por defecto del almacenamiento documental.
 *
 * - Disco `local_private` (visibilidad privada estricta, ADR-0006).
 * - Path canónico: `cases/{Y}/{caseId}/documents/{uuid}/v{n}.{ext}`.
 * - Calcula sha256 y size durante el almacenamiento (una sola pasada).
 * - La descarga fuerza `attachment` + `Cache-Control: no-store`.
 */
class LocalPrivateStorage implements StorageServiceInterface
{
    private const DISK = 'local_private';

    public function store(UploadedFile $file, LegalCase $case, string $documentUuid, int $version): StoredFile
    {
        $year = (int) now()->format('Y');
        $extension = $this->resolveExtension($file);

        $path = sprintf(
            'cases/%d/%d/documents/%s/v%d.%s',
            $year,
            $case->id,
            $documentUuid,
            $version,
            $extension,
        );

        // Leer el binario desde el path real del UploadedFile (funciona tanto
        // con UploadedFile reales como con Storage::fake-style fakes que
        // crean archivos en disco temporal).
        $contents = (string) file_get_contents($file->getRealPath());
        $checksum = hash('sha256', $contents);
        $size = strlen($contents);
        $mime = (string) $file->getMimeType();

        Storage::disk(self::DISK)->put($path, $contents);

        return new StoredFile(
            disk: self::DISK,
            path: $path,
            mime: $mime,
            size: $size,
            checksum: $checksum,
        );
    }

    public function streamResponse(Document $document): StreamedResponse
    {
        $disk = Storage::disk($document->storage_disk);
        $path = (string) $document->storage_path;

        $displayName = $this->displayName($document);

        $response = new StreamedResponse(function () use ($disk, $path): void {
            $stream = $disk->readStream($path);
            if ($stream === null) {
                return;
            }
            fpassthru($stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        });

        $response->headers->set('Content-Type', $document->mime_type ?: 'application/octet-stream');
        $response->headers->set(
            'Content-Disposition',
            $response->headers->makeDisposition(
                ResponseHeaderBag::DISPOSITION_ATTACHMENT,
                $displayName,
            ),
        );
        $response->headers->set('Content-Length', (string) $document->size_bytes);
        $response->headers->set('Cache-Control', 'no-store, max-age=0, must-revalidate');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    public function delete(Document $document): void
    {
        $directory = $this->documentDirectory($document);
        if ($directory === null) {
            return;
        }

        Storage::disk($document->storage_disk)->deleteDirectory($directory);
    }

    /**
     * Deriva la extensión del fichero subido. Preferimos el mime real
     * (más fiable que el nombre original) y caemos a la extensión declarada
     * si MimeTypes no encuentra mapping.
     */
    private function resolveExtension(UploadedFile $file): string
    {
        $mime = (string) $file->getMimeType();
        if ($mime !== '') {
            $candidates = MimeTypes::getDefault()->getExtensions($mime);
            if (! empty($candidates)) {
                return strtolower($candidates[0]);
            }
        }

        $clientExt = $file->getClientOriginalExtension();
        if ($clientExt !== '') {
            return strtolower($clientExt);
        }

        return 'bin';
    }

    /**
     * Nombre legible para la descarga: `{numero_caso}_{tipo}_{fecha}.{ext}`.
     */
    private function displayName(Document $document): string
    {
        $case = $document->case;
        $caseSlug = $case?->number ?? ('caso-'.$document->case_id);

        $type = $document->document_type instanceof DocumentTypeEnum
            ? $document->document_type->value
            : (string) $document->document_type;

        $date = $document->document_date?->format('Y-m-d') ?? now()->format('Y-m-d');

        $ext = pathinfo((string) $document->storage_path, PATHINFO_EXTENSION) ?: 'bin';

        // Sanitización mínima del slug del caso (evita / y .. en el nombre).
        $caseSlug = preg_replace('#[^A-Za-z0-9._-]+#', '-', $caseSlug) ?: 'caso';

        return sprintf('%s_%s_%s.%s', $caseSlug, $type, $date, $ext);
    }

    /**
     * Devuelve el directorio raíz del documento (sin sufijo de versión)
     * extrayéndolo del `storage_path` actual, o null si no se puede inferir.
     */
    private function documentDirectory(Document $document): ?string
    {
        $path = (string) $document->storage_path;
        if ($path === '') {
            return null;
        }

        // El path canónico siempre termina en `/v{n}.{ext}`. Si no encaja,
        // como fallback eliminamos el último segmento.
        $directory = preg_replace('#/v\d+\.[^/]+$#i', '', $path);
        if ($directory === null || $directory === $path) {
            $directory = dirname($path);
        }

        return $directory ?: null;
    }
}
