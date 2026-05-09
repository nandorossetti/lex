<?php

namespace App\Services\Documents;

/**
 * DTO de respuesta de `StorageServiceInterface::store`.
 *
 * Captura los metadatos calculados durante el almacenamiento para que la
 * Action no tenga que volver a leer el fichero.
 */
final class StoredFile
{
    public function __construct(
        public readonly string $disk,
        public readonly string $path,
        public readonly string $mime,
        public readonly int $size,
        public readonly string $checksum,
    ) {}
}
