<?php

namespace App\Services\Search;

use App\Enums\CaseStatus;
use App\Enums\ConfidentialityLevel;
use App\Enums\DocumentTypeEnum;
use App\Enums\LegalArea;
use App\Models\Client;
use App\Models\Communication;
use App\Models\Document;
use App\Models\LegalCase;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Búsqueda global vía PostgreSQL FTS (Fase 8 / CLAUDE.md sec. 13).
 *
 * Estrategia:
 *  - Para cada categoría usamos su índice GIN tsvector('spanish') existente
 *    (ver migraciones Fase 2/3/4/5). Si el término es pobre para FTS, caemos
 *    a ILIKE sobre los campos relevantes (números, DNIs, mails, teléfonos).
 *  - Aplicamos un scope por permiso ANTES de devolver:
 *      * Cases: si el usuario no tiene `cases.viewAll` y es scoped (abogado o
 *        colaborador_externo), filtramos por `responsible_user_id`. Sin
 *        `cases.viewSensitive`, excluimos muy_confidencial+.
 *      * Documents: filtramos por casos que el usuario pueda ver (delegación
 *        en CasePolicy a través de la confidencialidad efectiva). Contabilidad
 *        sin admin queda restringida a factura/justificante_pago.
 *      * Communications: filtramos por casos visibles + visibilidad
 *        (confidencial requiere admin/dirección o ser autor).
 *      * Clients: requiere `clients.viewAny`; si no, lista vacía.
 *  - El admin pasa Gate::before y por tanto recibe TODO. Mantenemos el chequeo
 *    explícito por defensa en profundidad.
 */
class PostgresFullTextSearch implements SearchServiceInterface
{
    public function search(string $query, User $user, int $limit = 20): SearchResults
    {
        $term = trim($query);

        if ($term === '' || mb_strlen($term) < 2) {
            return new SearchResults([], [], [], []);
        }

        $limit = max(1, min(50, $limit));

        return new SearchResults(
            cases: $this->searchCases($term, $user, $limit),
            clients: $this->searchClients($term, $user, $limit),
            documents: $this->searchDocuments($term, $user, $limit),
            communications: $this->searchCommunications($term, $user, $limit),
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function searchCases(string $term, User $user, int $limit): array
    {
        if (! $user->can('cases.viewAny') && ! $user->can('cases.view')) {
            return [];
        }

        $query = LegalCase::query()
            ->with(['client:id,name,surname,business_name,type'])
            ->whereNull('archived_at')
            ->where(function (Builder $q) use ($term) {
                // FTS sobre number, legacy_number, title, subject.
                $q->whereRaw(
                    "to_tsvector('spanish', coalesce(number,'') || ' ' || coalesce(legacy_number,'') || ' ' || coalesce(title,'') || ' ' || coalesce(subject,'')) @@ plainto_tsquery('spanish', ?)",
                    [$term]
                )
                    // Fallback ILIKE para números puros (ej. "2026-0001" o "EXP-12").
                    ->orWhere('number', 'ILIKE', $this->like($term))
                    ->orWhere('legacy_number', 'ILIKE', $this->like($term));
            });

        $this->applyCaseScope($query, $user);

        return $query->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (LegalCase $c) use ($term): array {
                return [
                    'id' => (int) $c->id,
                    'number' => (string) $c->number,
                    'title' => $c->title,
                    'status' => $c->status instanceof CaseStatus ? $c->status->value : (string) $c->status,
                    'legal_area' => $c->legal_area instanceof LegalArea ? $c->legal_area->value : (string) $c->legal_area,
                    'opened_at' => optional($c->opened_at)->toDateString(),
                    'client_display_name' => $c->client?->display_name,
                    'snippet' => $this->snippet($c->subject ?? $c->title ?? '', $term),
                ];
            })
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function searchClients(string $term, User $user, int $limit): array
    {
        if (! $user->can('clients.viewAny')) {
            return [];
        }

        return Client::query()
            ->search($term)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(function (Client $c): array {
                $doc = (string) ($c->document_number ?? '');
                $masked = $doc === ''
                    ? null
                    : str_repeat('•', max(0, mb_strlen($doc) - 4)).mb_substr($doc, -4);

                return [
                    'id' => (int) $c->id,
                    'display_name' => (string) $c->display_name,
                    'document_number_masked' => $masked,
                    'type' => (string) ($c->type?->value ?? $c->type),
                ];
            })
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function searchDocuments(string $term, User $user, int $limit): array
    {
        if (! $user->can('documents.view')) {
            return [];
        }

        $query = Document::query()
            ->with(['case:id,number,confidentiality_level,responsible_user_id,archived_at'])
            ->search($term);

        // Filtramos por casos visibles al usuario.
        $this->applyDocumentScope($query, $user);

        return $query->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->filter(function (Document $d) use ($user) {
                // Defensa en profundidad: validamos cada documento contra la policy.
                return $user->can('view', $d);
            })
            ->values()
            ->map(function (Document $d) use ($term): array {
                return [
                    'id' => (int) $d->id,
                    'title' => (string) $d->title,
                    'document_type' => $d->document_type instanceof DocumentTypeEnum ? $d->document_type->value : (string) $d->document_type,
                    'case_number' => $d->case?->number,
                    'mime_type' => (string) $d->mime_type,
                    'snippet' => $this->snippet((string) ($d->ocr_text ?? $d->title), $term),
                ];
            })
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function searchCommunications(string $term, User $user, int $limit): array
    {
        if (! $user->can('communications.view')) {
            return [];
        }

        $query = Communication::query()
            ->with(['case:id,number,confidentiality_level,responsible_user_id,archived_at'])
            ->whereRaw(
                "to_tsvector('spanish', coalesce(subject,'') || ' ' || coalesce(summary,'')) @@ plainto_tsquery('spanish', ?)",
                [$term]
            );

        $this->applyCommunicationScope($query, $user);

        return $query->orderByDesc('occurred_at')
            ->limit($limit)
            ->get()
            ->filter(function (Communication $c) use ($user) {
                return $user->can('view', $c);
            })
            ->values()
            ->map(function (Communication $c) use ($term): array {
                return [
                    'id' => (int) $c->id,
                    'subject' => $c->subject,
                    'type' => (string) ($c->type?->value ?? $c->type),
                    'occurred_at' => optional($c->occurred_at)->toIso8601String(),
                    'case_number' => $c->case?->number,
                    'snippet' => $this->snippet((string) ($c->summary ?? $c->subject ?? ''), $term),
                ];
            })
            ->all();
    }

    /**
     * Aplica la regla de visibilidad sobre cases (idéntica a Cases\IndexController).
     *
     * @param  Builder<LegalCase>  $query
     */
    private function applyCaseScope(Builder $query, User $user): void
    {
        if (! $user->can('cases.viewAll')
            && $user->hasAnyRole(['abogado', 'colaborador_externo'])
        ) {
            $query->where('responsible_user_id', $user->getKey());
        }

        if (! $user->can('cases.viewSensitive')) {
            $query->whereNotIn('confidentiality_level', [
                ConfidentialityLevel::MuyConfidencial->value,
                ConfidentialityLevel::EspecialmenteProtegido->value,
            ]);
        }
    }

    /**
     * Excluye documentos cuyo caso no es visible para el usuario.
     *
     * @param  Builder<Document>  $query
     */
    private function applyDocumentScope(Builder $query, User $user): void
    {
        if (! $user->can('cases.viewSensitive')) {
            // Excluimos documentos con confidencialidad propia muy_confidencial+
            // o cuyo caso esté en ese nivel.
            $query->where(function (Builder $q) {
                $q->whereNotIn('confidentiality_level', [
                    ConfidentialityLevel::MuyConfidencial->value,
                    ConfidentialityLevel::EspecialmenteProtegido->value,
                ])->where(function (Builder $sub) {
                    $sub->whereNull('case_id')
                        ->orWhereHas('case', function (Builder $caseQuery) {
                            $caseQuery->whereNotIn('confidentiality_level', [
                                ConfidentialityLevel::MuyConfidencial->value,
                                ConfidentialityLevel::EspecialmenteProtegido->value,
                            ]);
                        });
                });
            });
        }

        if (! $user->can('cases.viewAll')
            && $user->hasAnyRole(['abogado', 'colaborador_externo'])
        ) {
            // Solo documentos vinculados a casos donde son responsables (o sin
            // caso = solo de cliente). En MVP el caso del documento siempre está.
            $query->where(function (Builder $q) use ($user) {
                $q->whereNull('case_id')
                    ->orWhereHas('case', function (Builder $caseQuery) use ($user) {
                        $caseQuery->where('responsible_user_id', $user->getKey());
                    });
            });
        }
    }

    /**
     * @param  Builder<Communication>  $query
     */
    private function applyCommunicationScope(Builder $query, User $user): void
    {
        if (! $user->can('cases.viewSensitive')) {
            $query->whereHas('case', function (Builder $caseQuery) {
                $caseQuery->whereNotIn('confidentiality_level', [
                    ConfidentialityLevel::MuyConfidencial->value,
                    ConfidentialityLevel::EspecialmenteProtegido->value,
                ]);
            });
        }

        if (! $user->can('cases.viewAll')
            && $user->hasAnyRole(['abogado', 'colaborador_externo'])
        ) {
            $query->whereHas('case', function (Builder $caseQuery) use ($user) {
                $caseQuery->where('responsible_user_id', $user->getKey());
            });
        }
    }

    /**
     * Truncado compacto para previsualización en resultados. No es un highlight
     * verdadero (ts_headline) — es suficiente para MVP y no consume CPU extra.
     */
    private function snippet(string $haystack, string $needle): ?string
    {
        $haystack = trim($haystack);
        if ($haystack === '') {
            return null;
        }

        $pos = mb_stripos($haystack, $needle);
        if ($pos === false) {
            return Str::limit($haystack, 140);
        }

        $start = max(0, $pos - 40);
        $excerpt = mb_substr($haystack, $start, 160);

        return ($start > 0 ? '…' : '').$excerpt.(mb_strlen($haystack) > $start + 160 ? '…' : '');
    }

    private function like(string $term): string
    {
        return '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';
    }
}
