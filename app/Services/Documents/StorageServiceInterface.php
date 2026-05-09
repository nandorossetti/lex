<?php

namespace App\Services\Documents;

use App\Models\Document;
use App\Models\LegalCase;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Contrato para el almacenamiento documental (CLAUDE.md sec. 14).
 *
 * Desacopla controlador/Action del disco concreto: en MVP es `local_private`
 * pero se puede sustituir por S3 en operación sin tocar código de dominio.
 */
interface StorageServiceInterface
{
    /**
     * Persiste el fichero subido y devuelve su metadata.
     *
     * El path canónico es:
     *   cases/{year}/{caseId}/documents/{uuid}/v{n}.{ext}
     */
    public function store(UploadedFile $file, LegalCase $case, string $documentUuid, int $version): StoredFile;

    /**
     * Devuelve un StreamedResponse forzando descarga (Content-Disposition:
     * attachment) con un nombre humano legible.
     */
    public function streamResponse(Document $document): StreamedResponse;

    /**
     * Elimina TODAS las versiones del documento (todo el directorio
     * `cases/Y/caseId/documents/uuid/`).
     */
    public function delete(Document $document): void;
}
