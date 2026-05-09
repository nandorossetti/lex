<?php

namespace App\Http\Controllers\Documents;

use App\Enums\AuditAction;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\User;
use App\Services\Documents\StorageServiceInterface;
use App\Services\Security\AuditLogger;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descarga del binario del documento (CLAUDE.md sec. 12).
 *
 *  - Si la policy `download` falla → registra `document.access_denied`
 *    con el rol que ha intentado el acceso ANTES de devolver 403.
 *  - Si la policy pasa → registra `document.downloaded` y devuelve
 *    StreamedResponse con `Cache-Control: no-store` y `Content-Disposition:
 *    attachment`.
 */
class DownloadController extends Controller
{
    public function __construct(
        private readonly StorageServiceInterface $storage,
        private readonly AuditLogger $audit,
    ) {}

    public function __invoke(Request $request, Document $document): StreamedResponse
    {
        $user = $request->user();

        if ($user === null || ! $user->can('download', $document)) {
            $this->audit->record(
                AuditAction::DocumentAccessDenied,
                $document,
                [],
                [],
                [
                    'role' => $this->primaryRoleOf($user),
                    'document_id' => $document->id,
                    'requested_by_user_id' => $user?->getKey(),
                ],
                $user?->getKey(),
            );

            abort(403);
        }

        $this->audit->record(
            AuditAction::DocumentDownloaded,
            $document,
            [],
            [],
            [
                'document_id' => $document->id,
            ],
            $user->getKey(),
        );

        return $this->storage->streamResponse($document);
    }

    /**
     * Devuelve el rol "principal" del usuario para diagnosticar accesos
     * denegados. Si tiene varios roles, prioriza el más restrictivo
     * (solo_lectura > colaborador_externo > contabilidad > administrativo
     * > abogado > direccion > admin) — la idea es responder "qué rol estaba
     * intentando esta operación".
     */
    private function primaryRoleOf(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $priority = [
            UserRole::SoloLectura->value,
            UserRole::ColaboradorExterno->value,
            UserRole::Contabilidad->value,
            UserRole::Administrativo->value,
            UserRole::Abogado->value,
            UserRole::Direccion->value,
            UserRole::Admin->value,
        ];

        $userRoles = $user->getRoleNames()->all();
        foreach ($priority as $candidate) {
            if (in_array($candidate, $userRoles, true)) {
                return $candidate;
            }
        }

        return $userRoles[0] ?? null;
    }
}
