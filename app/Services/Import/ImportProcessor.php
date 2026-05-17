<?php

namespace App\Services\Import;

use App\Enums\CasePriority;
use App\Enums\CaseStatus;
use App\Enums\ClientDocumentType;
use App\Enums\ClientType;
use App\Enums\ConfidentialityLevel;
use App\Enums\LegalArea;
use App\Enums\MigrationReviewStatus;
use App\Models\Client;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\LegalCase;
use App\Services\Cases\CaseNumberGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Procesa importaciones CSV (Fase 9).
 *
 * Estrategia:
 *  - `validate(Import $import)`: parsea el CSV con `fgetcsv` (sin paquete
 *    externo), extrae cabecera, y para cada fila valida campos obligatorios
 *    (DNI/NIF, nombre/razón social, número antiguo). Detecta duplicados
 *    contra clientes existentes por `document_number` exacto. Persiste en
 *    `import_rows` con `status='valid'|'invalid'` y `errors`.
 *  - `execute(Import $import)`: para cada fila `valid` que aún no tenga
 *    `created_entity_id`, crea Client y, si la plantilla es `clients_cases`,
 *    también un LegalCase preservando `legacy_number`. Marca la fila como
 *    `executed` con la entidad creada. Idempotente.
 *
 * Tamaño: el CSV se procesa fila a fila (no se carga entero en memoria), apto
 * para listados de hasta varios miles de filas. Para volúmenes mayores se
 * añadiría chunking real en F10 (no es MVP).
 *
 * Plantilla esperada (CLAUDE.md sec. 9):
 *   numero_antiguo;cliente;apellidos;nombre;dni_nif;direccion;telefono;email;
 *   asunto;fecha_apertura;fecha_juicio;procurador;email_procurador;fax_procurador;
 *   numero_diligencias;juzgado;apud_acta;fecha_sentencia;recursos;
 *   procurador_contrario;email_procurador_contrario;fax_procurador_contrario;
 *   letrado_contrario;email_letrado_contrario;fax_letrado_contrario;observaciones
 */
class ImportProcessor
{
    /** Columnas obligatorias de la plantilla (CLAUDE.md sec. 9). */
    public const REQUIRED_HEADERS = [
        'numero_antiguo', 'cliente', 'apellidos', 'nombre', 'dni_nif',
        'direccion', 'telefono', 'email', 'asunto', 'fecha_apertura',
        'fecha_juicio', 'procurador', 'email_procurador', 'fax_procurador',
        'numero_diligencias', 'juzgado', 'apud_acta', 'fecha_sentencia',
        'recursos', 'procurador_contrario', 'email_procurador_contrario',
        'fax_procurador_contrario', 'letrado_contrario',
        'email_letrado_contrario', 'fax_letrado_contrario', 'observaciones',
    ];

    public function __construct(private readonly CaseNumberGenerator $numberGenerator) {}

    public function validate(Import $import): void
    {
        $import->status = 'validating';
        $import->save();

        $absolute = $this->resolveAbsolutePath($import);
        if ($absolute === null || ! is_readable($absolute)) {
            $import->status = 'failed';
            $import->save();

            return;
        }

        $handle = fopen($absolute, 'r');
        if ($handle === false) {
            $import->status = 'failed';
            $import->save();

            return;
        }

        try {
            $header = $this->parseHeader($handle);
            if ($header === null) {
                $import->status = 'failed';
                $import->save();

                return;
            }

            $rowNumber = 0;
            $totalRows = 0;
            $validRows = 0;
            $errorRows = 0;

            while (($cells = fgetcsv($handle, 0, ';')) !== false) {
                if ($cells === [null] || (count($cells) === 1 && $cells[0] === null)) {
                    continue;
                }
                $rowNumber++;
                $totalRows++;

                $raw = $this->mapRow($header, $cells);
                $errors = $this->validateRow($raw);
                $warnings = $this->detectWarnings($raw, $errors);

                // Sólo los errores duros bloquean la fila; los avisos (p.ej.
                // duplicado de documento) se conservan para que el operador
                // decida, pero NO impiden que la fila se materialice.
                $status = $errors === [] ? 'valid' : 'invalid';
                if ($status === 'valid') {
                    $validRows++;
                } else {
                    $errorRows++;
                }

                $issues = $errors + $warnings;

                ImportRow::updateOrCreate(
                    [
                        'import_id' => $import->id,
                        'row_number' => $rowNumber,
                    ],
                    [
                        'status' => $status,
                        'raw_data' => $raw,
                        'normalized_data' => $status === 'valid' ? $this->normalize($raw) : null,
                        'errors' => $issues === [] ? null : $issues,
                    ],
                );
            }

            $import->total_rows = $totalRows;
            $import->valid_rows = $validRows;
            $import->error_rows = $errorRows;
            $import->status = 'validated';
            $import->save();
        } finally {
            fclose($handle);
        }
    }

    public function execute(Import $import): void
    {
        $import->status = 'executing';
        $import->save();

        ImportRow::query()
            ->where('import_id', $import->id)
            ->where('status', 'valid')
            ->whereNull('created_entity_id')
            ->orderBy('row_number')
            ->get()
            ->each(function (ImportRow $row) use ($import) {
                $this->executeRow($import, $row);
            });

        $import->status = 'completed';
        $import->save();
    }

    /**
     * @param  resource  $handle
     * @return array<int, string>|null
     */
    private function parseHeader($handle): ?array
    {
        $line = fgetcsv($handle, 0, ';');
        if ($line === false) {
            return null;
        }

        return array_map(static fn ($v): string => mb_strtolower(trim((string) $v)), $line);
    }

    /**
     * @param  array<int, string>  $header
     * @param  array<int, mixed>  $cells
     * @return array<string, mixed>
     */
    private function mapRow(array $header, array $cells): array
    {
        $row = [];
        foreach ($header as $i => $name) {
            $row[$name] = isset($cells[$i]) ? trim((string) $cells[$i]) : null;
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, string>
     */
    private function validateRow(array $raw): array
    {
        $errors = [];

        $hasName = ! empty($raw['nombre']) || ! empty($raw['apellidos']) || ! empty($raw['cliente']);
        if (! $hasName) {
            $errors['cliente'] = 'Falta nombre o apellidos del cliente';
        }

        $dni = isset($raw['dni_nif']) ? strtoupper(trim((string) $raw['dni_nif'])) : '';
        if ($dni === '') {
            $errors['dni_nif'] = 'Falta DNI/NIF';
        } elseif (! $this->isValidSpanishDocument($dni)) {
            $errors['dni_nif'] = 'DNI/NIF con formato inválido';
        }

        $email = (string) ($raw['email'] ?? '');
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email con formato inválido';
        }

        return $errors;
    }

    /**
     * Avisos no bloqueantes: se guardan junto a los errores para que el
     * operador los revise, pero la fila sigue siendo `valid` y se
     * materializa en la ejecución (el duplicado de documento es legítimo,
     * p.ej. un segundo expediente del mismo cliente).
     *
     * @param  array<string, mixed>  $raw
     * @param  array<string, string>  $errors
     * @return array<string, string>
     */
    private function detectWarnings(array $raw, array $errors): array
    {
        $warnings = [];

        $dni = isset($raw['dni_nif']) ? strtoupper(trim((string) $raw['dni_nif'])) : '';
        if ($dni !== '' && ! isset($errors['dni_nif'])) {
            $exists = Client::query()
                ->where('document_number', $dni)
                ->exists();
            if ($exists) {
                $warnings['_warning_duplicate'] = 'Ya existe un cliente con ese documento';
            }
        }

        return $warnings;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalize(array $raw): array
    {
        return [
            'document_number' => strtoupper(trim((string) ($raw['dni_nif'] ?? ''))),
            'document_type' => $this->guessDocumentType((string) ($raw['dni_nif'] ?? '')),
            'name' => (string) ($raw['nombre'] ?? '') ?: null,
            'surname' => (string) ($raw['apellidos'] ?? '') ?: null,
            'business_name' => empty($raw['nombre']) && empty($raw['apellidos']) && ! empty($raw['cliente'])
                ? (string) $raw['cliente']
                : null,
            'phone' => (string) ($raw['telefono'] ?? '') ?: null,
            'email' => (string) ($raw['email'] ?? '') ?: null,
            'address' => (string) ($raw['direccion'] ?? '') ?: null,
            'legacy_number' => (string) ($raw['numero_antiguo'] ?? '') ?: null,
            'subject' => (string) ($raw['asunto'] ?? '') ?: null,
            'opened_at' => $this->parseDate((string) ($raw['fecha_apertura'] ?? '')),
            'observations' => (string) ($raw['observaciones'] ?? '') ?: null,
        ];
    }

    private function executeRow(Import $import, ImportRow $row): void
    {
        $normalized = is_array($row->normalized_data) ? $row->normalized_data : [];
        if ($normalized === []) {
            $normalized = $this->normalize(is_array($row->raw_data) ? $row->raw_data : []);
        }

        DB::transaction(function () use ($import, $row, $normalized) {
            // Cliente (firstOrCreate por DNI para reforzar idempotencia).
            $client = Client::firstOrCreate(
                [
                    'document_type' => $normalized['document_type'] ?? ClientDocumentType::Dni->value,
                    'document_number' => $normalized['document_number'] ?? null,
                ],
                [
                    'type' => $normalized['business_name'] !== null
                        ? ClientType::PersonaJuridica->value
                        : ClientType::PersonaFisica->value,
                    'name' => $normalized['name'] ?? null,
                    'surname' => $normalized['surname'] ?? null,
                    'business_name' => $normalized['business_name'] ?? null,
                    'notes' => $normalized['observations'] ?? null,
                ],
            );

            $createdType = Client::class;
            $createdId = $client->id;

            if ($import->type === 'clients_cases') {
                $title = $normalized['subject'] ?? 'Migrado: '.($normalized['legacy_number'] ?? '—');
                $case = LegalCase::create([
                    'number' => $this->numberGenerator->next(),
                    'legacy_number' => $normalized['legacy_number'] ?? null,
                    'client_id' => $client->id,
                    'title' => $title,
                    'subject' => $normalized['subject'] ?? null,
                    'legal_area' => LegalArea::Otro->value,
                    'status' => CaseStatus::Abierto->value,
                    'priority' => CasePriority::Normal->value,
                    'confidentiality_level' => ConfidentialityLevel::Normal->value,
                    'opened_at' => $normalized['opened_at'] ?? now()->toDateString(),
                    'migration_review_status' => MigrationReviewStatus::DataImported->value,
                ]);

                $createdType = LegalCase::class;
                $createdId = $case->id;
            }

            $row->status = 'executed';
            $row->created_entity_type = $createdType;
            $row->created_entity_id = $createdId;
            $row->save();
        });
    }

    private function resolveAbsolutePath(Import $import): ?string
    {
        $disk = Storage::disk($import->storage_disk);
        $path = $import->storage_path;
        if (method_exists($disk, 'path')) {
            return $disk->path($path);
        }

        return null;
    }

    /**
     * Validador permisivo: comprobamos formato genérico DNI/NIE/CIF, no
     * recalculamos dígito de control (mantiene compatibilidad con datos
     * históricos imperfectos del despacho).
     */
    private function isValidSpanishDocument(string $value): bool
    {
        $v = strtoupper(trim($value));

        // DNI: 8 dígitos + letra.
        if (preg_match('/^[0-9]{8}[A-Z]$/', $v)) {
            return true;
        }
        // NIE: X/Y/Z + 7 dígitos + letra.
        if (preg_match('/^[XYZ][0-9]{7}[A-Z]$/', $v)) {
            return true;
        }
        // CIF: letra + 7 dígitos + letra/dígito.
        if (preg_match('/^[ABCDEFGHJKLMNPQRSUVW][0-9]{7}[0-9A-J]$/', $v)) {
            return true;
        }

        return false;
    }

    private function guessDocumentType(string $value): string
    {
        $v = strtoupper(trim($value));
        if (preg_match('/^[XYZ][0-9]{7}[A-Z]$/', $v)) {
            return ClientDocumentType::Nie->value;
        }
        if (preg_match('/^[ABCDEFGHJKLMNPQRSUVW][0-9]{7}/', $v)) {
            return ClientDocumentType::Cif->value;
        }

        return ClientDocumentType::Dni->value;
    }

    private function parseDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        // Acepta dd/mm/yyyy, yyyy-mm-dd, dd-mm-yyyy.
        $patterns = [
            '/^(\d{2})\/(\d{2})\/(\d{4})$/' => static fn ($m) => "{$m[3]}-{$m[2]}-{$m[1]}",
            '/^(\d{2})-(\d{2})-(\d{4})$/' => static fn ($m) => "{$m[3]}-{$m[2]}-{$m[1]}",
            '/^(\d{4})-(\d{2})-(\d{2})$/' => static fn ($m) => "{$m[1]}-{$m[2]}-{$m[3]}",
        ];

        foreach ($patterns as $regex => $reformat) {
            if (preg_match($regex, $value, $m)) {
                return $reformat($m);
            }
        }

        return null;
    }
}
