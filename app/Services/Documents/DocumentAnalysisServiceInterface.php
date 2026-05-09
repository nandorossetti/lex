<?php

namespace App\Services\Documents;

use App\Models\DocumentVersion;

/**
 * Contrato del adaptador de análisis documental (CLAUDE.md sec. 14).
 *
 * Implementaciones registradas:
 *  - `ClaudeDocumentAnalyzer` — Anthropic Haiku 4.5 (ADR-0007).
 *  - `NullDocumentAnalyzer`   — modo gratuito por defecto, no-op.
 */
interface DocumentAnalysisServiceInterface
{
    public function analyze(DocumentVersion $version): DocumentAnalysisResult;
}
