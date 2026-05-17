<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\LegalCase;
use App\Services\Documents\DocumentAnalysisServiceInterface;
use App\Services\Documents\NullDocumentAnalyzer;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Preview de análisis IA sobre un archivo aún NO persistido.
 *
 * Se llama desde el formulario de subida para sugerir título, tipo
 * documental, fecha y resumen antes de que el usuario confirme. El
 * binario NO se guarda en disco aquí — vive en memoria durante la
 * petición y se descarta. Cuando el usuario pulse "Subir", el flujo
 * normal (`StoreController`) persistirá el archivo definitivo.
 *
 * El sistema de salvaguardas (filtros mime, art. 9, analyzer null)
 * se aplica igualmente: si el analyzer activo es Null devolvemos
 * payload vacío y el frontend simplemente no rellena nada.
 */
class AnalyzeUploadController extends Controller
{
    public function __construct(
        private readonly DocumentAnalysisServiceInterface $analyzer,
    ) {}

    public function __invoke(Request $request, LegalCase $case): JsonResponse
    {
        Gate::authorize('create', [Document::class, $case]);

        $maxKb = (int) (config('lex.documents.max_size_mb', 50) * 1024);

        $validated = $request->validate([
            'file' => [
                'required',
                'file',
                "max:$maxKb",
            ],
        ]);

        $file = $validated['file'];
        $mime = $file->getMimeType() ?: 'application/octet-stream';

        // Mimes que el job real omite — no tiene sentido pedir análisis
        // de archivos que el analyzer va a descartar.
        $skipMimes = (array) config('lex.documents.analyzer_skip_mimes', []);
        if (in_array($mime, $skipMimes, true)) {
            return response()->json([
                'ok' => false,
                'reason' => 'skip_mime',
                'message' => 'Este tipo de archivo no se procesa con IA.',
            ], 200);
        }

        if ($this->analyzer instanceof NullDocumentAnalyzer) {
            return response()->json([
                'ok' => false,
                'reason' => 'analyzer_disabled',
                'message' => 'El analizador IA está desactivado en este entorno.',
            ], 200);
        }

        try {
            $binary = file_get_contents($file->getRealPath()) ?: '';
            $result = $this->analyzer->analyzeBinary($binary, $mime);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'reason' => 'analyzer_error',
                'message' => 'No se pudo analizar el archivo: '.$e->getMessage(),
            ], 422);
        }

        $metadata = $result->metadata;
        $summary = is_string($metadata['summary'] ?? null) ? $metadata['summary'] : null;
        $iaTitle = is_string($metadata['title'] ?? null) && $metadata['title'] !== ''
            ? trim((string) $metadata['title'])
            : null;

        // Descartamos títulos que parecen identificadores burocráticos
        // (códigos LexNET, nombres de fichero, timestamps largos…).
        // Si el modelo "se ha colado" copiando el nombre del fichero,
        // caemos al fallback humano derivado del resumen.
        if ($iaTitle !== null && $this->looksLikeIdentifier($iaTitle)) {
            $iaTitle = null;
        }

        // Priorizamos la `document_date` que la IA elige
        // específicamente como "fecha principal del documento"
        // (factura emitida el…, sentencia dictada el…). Solo si la IA
        // no la devuelve, caemos a la primera entrada de `fechas` como
        // fallback heurístico — antes elegíamos la más antigua, lo que
        // hacía que una cita histórica de una ley quedara como fecha
        // del documento.
        $documentDate = null;
        $iaDocumentDate = is_string($metadata['document_date'] ?? null)
            ? (string) $metadata['document_date']
            : null;
        if ($iaDocumentDate !== null && $iaDocumentDate !== '') {
            $documentDate = $this->parseSpanishDate($iaDocumentDate);
        }

        if ($documentDate === null) {
            $fechas = is_array($metadata['fechas'] ?? null) ? $metadata['fechas'] : [];
            foreach ($fechas as $raw) {
                $candidate = is_string($raw) ? $raw : (string) ($raw['value'] ?? '');
                $parsed = $this->parseSpanishDate($candidate);
                if ($parsed !== null) {
                    $documentDate = $parsed;

                    break;
                }
            }
        }

        return response()->json([
            'ok' => true,
            'title' => $iaTitle ?? $this->titleFrom($summary, $file->getClientOriginalName()),
            'document_type' => $result->suggestedType,
            'status' => is_string($metadata['suggested_status'] ?? null)
                ? $metadata['suggested_status']
                : null,
            'document_date' => $documentDate?->toDateString(),
            'summary' => $summary,
            // Texto completo para que el form lo persista junto con el
            // resto al subir y no haya que volver a llamar al analyzer.
            'ocr_text' => $result->text,
            'metadata' => $metadata,
        ]);
    }

    /**
     * Parsea una fecha en español aceptando varios formatos comunes:
     *  - ISO (2026-04-22, 2026-04-22T12:00:00).
     *  - dd/mm/yyyy, dd-mm-yyyy, dd.mm.yyyy.
     *  - "22 de abril de 2026" / "22 abril 2026".
     */
    private function parseSpanishDate(string $value): ?CarbonImmutable
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        // 1. Intento directo (cubre ISO y muchos formatos comunes).
        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            // continuamos con los heurísticos.
        }

        // 2. dd/mm/yyyy, dd-mm-yyyy, dd.mm.yyyy.
        if (preg_match('/^(\d{1,2})[\/\-\.](\d{1,2})[\/\-\.](\d{2,4})$/', $value, $m) === 1) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            if ($year < 100) {
                $year += 2000;
            }
            try {
                return CarbonImmutable::create($year, $month, $day);
            } catch (Throwable) {
                return null;
            }
        }

        // 3. "22 de abril de 2026" / "22 abril 2026" / "abril de 2026".
        $months = [
            'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4,
            'mayo' => 5, 'junio' => 6, 'julio' => 7, 'agosto' => 8,
            'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10,
            'noviembre' => 11, 'diciembre' => 12,
        ];
        $normalized = mb_strtolower($value);
        $normalized = strtr($normalized, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
        ]);

        if (preg_match('/(\d{1,2})\s+(?:de\s+)?([a-z]+)\s+(?:de\s+)?(\d{4})/u', $normalized, $m) === 1) {
            $day = (int) $m[1];
            $monthName = $m[2];
            $year = (int) $m[3];
            $monthKey = strtr($monthName, [
                'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            ]);
            if (isset($months[$monthKey])) {
                try {
                    return CarbonImmutable::create($year, $months[$monthKey], $day);
                } catch (Throwable) {
                    return null;
                }
            }
        }

        return null;
    }

    /**
     * Detecta títulos que parecen identificadores burocráticos (nombre
     * de fichero LexNET, códigos largos con dígitos, timestamps…) que
     * no aportan valor como título humano. La heurística es defensiva:
     * preferimos rechazar y caer al fallback que dejar pasar basura.
     */
    private function looksLikeIdentifier(string $title): bool
    {
        // Largo > 80 chars: el prompt prohíbe títulos largos.
        if (mb_strlen($title) > 80) {
            return true;
        }

        // Guiones bajos o cadenas tipo `2026_0000158_DIP_…`.
        if (str_contains($title, '_')) {
            return true;
        }

        // Bloques de 6+ dígitos seguidos (timestamps, IDs internos).
        if (preg_match('/\d{6,}/', $title) === 1) {
            return true;
        }

        // Mayúsculas continuas largas (gritos administrativos típicos
        // del nombre LexNET, p.ej. "REMITIENDO OFICIO DC GESTIONES").
        if (preg_match('/[A-ZÁÉÍÓÚÑ]{6,}(?:\s+[A-ZÁÉÍÓÚÑ]{2,}){2,}/u', $title) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Genera un título corto a partir del resumen IA. Si no hay
     * resumen, cae al nombre del fichero sin extensión.
     */
    private function titleFrom(?string $summary, string $filename): string
    {
        if ($summary !== null && $summary !== '') {
            // Primera frase del resumen, truncada — buena heurística
            // para un título humano.
            $firstSentence = preg_split('/(?<=[.!?])\s+/u', $summary, 2)[0] ?? $summary;

            return mb_substr(trim($firstSentence), 0, 120);
        }

        $base = pathinfo($filename, PATHINFO_FILENAME);

        return mb_substr($base, 0, 255);
    }
}
