<?php

namespace App\Http\Controllers\Lexnet;

use App\Enums\AuditAction;
use App\Enums\ConfidentialityLevel;
use App\Enums\DocumentStatus;
use App\Enums\DocumentTypeEnum;
use App\Enums\LexnetFileKind;
use App\Enums\LexnetNotificationStatus;
use App\Enums\OcrStatus;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentVersion;
use App\Models\LegalCase;
use App\Models\LexnetNotification;
use App\Services\Security\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Vincula la notificación LexNET a un expediente y, opcionalmente,
 * promociona los archivos (escrito + anexos) al gestor documental
 * (`documents`). Los archivos promocionados se enlazan desde
 * `lexnet_notification_files.document_id`, sin duplicar el binario en
 * disco — referenciamos la misma ruta en `local_private`.
 *
 * El usuario debe poder ACTUALIZAR el expediente destino (delegamos en
 * `CasePolicy::update` para reusar la matriz contextual).
 */
class LinkToCaseController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Request $request, LexnetNotification $lexnet): RedirectResponse
    {
        Gate::authorize('link', $lexnet);

        $validated = $request->validate([
            'case_id' => ['required', 'integer', Rule::exists('cases', 'id')],
            'promote_files' => ['nullable', 'boolean'],
        ]);

        /** @var LegalCase $case */
        $case = LegalCase::query()->findOrFail($validated['case_id']);
        Gate::authorize('update', $case);

        DB::transaction(function () use ($lexnet, $case, $validated, $request) {
            $promotedDocuments = [];

            if (! empty($validated['promote_files'])) {
                $promotables = $lexnet->files()
                    ->whereIn('kind', [
                        LexnetFileKind::Escrito->value,
                        LexnetFileKind::Acuse->value,
                        LexnetFileKind::Anexo->value,
                    ])
                    // Filtramos archivos triviales: firmas internas,
                    // placeholders y resguardos que LexNET incluye con
                    // pocos cientos de bytes y que no aportan contenido
                    // al expediente. 1024 bytes deja fuera firmas .csig
                    // típicas (~176 B) sin perder PDFs reales.
                    ->where('size_bytes', '>=', 1024)
                    ->get()
                    // También descartamos por nombre los .csig/.p7s/.sig
                    // que se hayan clasificado erróneamente como Anexo.
                    ->reject(fn ($f) => $this->isSignatureFilename($f->original_filename));

                foreach ($promotables as $file) {
                    if ($file->document_id !== null) {
                        continue; // ya promocionado en una vinculación anterior.
                    }

                    $document = Document::create([
                        'case_id' => $case->id,
                        'uploaded_by' => $request->user()->getKey(),
                        'title' => mb_substr($file->original_filename, 0, 255),
                        'original_filename' => $file->original_filename,
                        'storage_disk' => $file->storage_disk,
                        'storage_path' => $file->storage_path,
                        'mime_type' => $file->mime_type,
                        'size_bytes' => $file->size_bytes,
                        'checksum' => $file->checksum,
                        'document_type' => DocumentTypeEnum::Resolucion->value,
                        'status' => DocumentStatus::Recibido->value,
                        'confidentiality_level' => ConfidentialityLevel::Normal->value,
                        'document_date' => $lexnet->issued_at?->toDateString(),
                        'ocr_status' => OcrStatus::Pending->value,
                        'current_version' => 1,
                        'metadata' => [
                            'source' => 'lexnet',
                            'lexnet_notification_id' => $lexnet->id,
                            'lexnet_external_id' => $lexnet->external_id,
                            'lexnet_file_kind' => $file->kind->value,
                        ],
                    ]);

                    DocumentVersion::create([
                        'document_id' => $document->id,
                        'version' => 1,
                        'uploaded_by' => $request->user()->getKey(),
                        'storage_disk' => $file->storage_disk,
                        'storage_path' => $file->storage_path,
                        'mime_type' => $file->mime_type,
                        'size_bytes' => $file->size_bytes,
                        'checksum' => $file->checksum,
                        'change_note' => 'Versión inicial (paquete LexNET).',
                    ]);

                    $file->update(['document_id' => $document->id]);
                    $promotedDocuments[] = $document->id;
                }
            }

            $lexnet->update([
                'case_id' => $case->id,
                'status' => LexnetNotificationStatus::Vinculada->value,
                'linked_by' => $request->user()->getKey(),
            ]);

            $this->audit->record(
                AuditAction::LexnetLinkedToCase,
                $lexnet,
                [],
                ['case_id' => $case->id],
                [
                    'lexnet_id' => $lexnet->id,
                    'case_number' => $case->number,
                    'promoted_documents' => $promotedDocuments,
                ],
                $request->user()->getKey(),
            );
        });

        return redirect()
            ->route('lexnet.show', $lexnet)
            ->with('status', 'Notificación vinculada al expediente.');
    }

    /**
     * Detecta nombres típicos de firmas digitales o resguardos de
     * LexNET que no deben promocionarse al gestor documental.
     */
    private function isSignatureFilename(string $filename): bool
    {
        $lower = mb_strtolower($filename);

        if (str_ends_with($lower, '.csig')
            || str_ends_with($lower, '.p7s')
            || str_ends_with($lower, '.p7m')
            || str_ends_with($lower, '.sig')
            || str_ends_with($lower, '.xades')
        ) {
            return true;
        }

        return str_contains($lower, 'firma')
            || str_contains($lower, 'sello')
            || str_contains($lower, 'resguardo');
    }
}
