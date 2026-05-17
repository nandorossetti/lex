<?php

namespace App\Services\Documents;

use App\Models\DocumentVersion;

/**
 * No-op: el job lo detecta y marca el documento como `skipped` sin tocar
 * red. Es el adaptador por defecto cuando `lex.documents.analyzer` ≠ 'claude'.
 */
class NullDocumentAnalyzer implements DocumentAnalysisServiceInterface
{
    public function analyze(DocumentVersion $version): DocumentAnalysisResult
    {
        return DocumentAnalysisResult::empty();
    }

    public function analyzeBinary(string $binary, string $mimeType): DocumentAnalysisResult
    {
        return DocumentAnalysisResult::empty();
    }
}
