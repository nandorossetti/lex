<?php

namespace App\Services\Documents;

/**
 * Resultado de un análisis documental.
 *
 *  - `text`           : OCR / transcripción.
 *  - `metadata`       : campos estructurados (fechas, importes, partes, etc.).
 *  - `suggestedType`  : valor de `DocumentTypeEnum` o null si la IA no lo sugiere.
 *  - `confidence`     : 0..1 (auto-reportado por el adaptador).
 */
final class DocumentAnalysisResult
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly string $text,
        public readonly array $metadata,
        public readonly ?string $suggestedType,
        public readonly float $confidence,
    ) {}

    public static function empty(): self
    {
        return new self('', [], null, 0.0);
    }
}
