<?php

namespace App\Services\Clients;

use App\Models\Client;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Detección de duplicados antes de dar de alta un cliente.
 *
 * - Match exacto: pareja (document_type, document_number) sobre clientes activos.
 * - Coincidencias "similares":
 *     · email exacto en `clients` (vía contactos) o en payload del cliente (Fase 2 no
 *       persiste email directo en `clients`, así que pasa por `client_contacts`).
 *     · phone exacto en `client_contacts.phone`.
 *     · similitud trigram (pg_trgm) sobre nombre+apellido / razón social, con tilde
 *       eliminada vía `unaccent`. Threshold 0.4.
 */
class DuplicateDetector
{
    private const SIMILARITY_THRESHOLD = 0.4;

    private const MAX_RESULTS = 10;

    public function findExact(?string $documentType, ?string $documentNumber): ?Client
    {
        if ($documentType === null || $documentNumber === null) {
            return null;
        }

        $documentType = strtolower(trim($documentType));
        $documentNumber = strtoupper(trim($documentNumber));

        if ($documentType === '' || $documentNumber === '') {
            return null;
        }

        return Client::query()
            ->where('document_type', $documentType)
            ->where('document_number', $documentNumber)
            ->first();
    }

    /**
     * @param  array{email?: ?string, phone?: ?string, name?: ?string, surname?: ?string, business_name?: ?string, document_type?: ?string, document_number?: ?string}  $payload
     * @return Collection<int, array{client: Client, score: float, reason: string, reasons: list<string>}>
     */
    public function findSimilar(array $payload): Collection
    {
        $candidates = collect();

        $email = isset($payload['email']) ? trim((string) $payload['email']) : '';
        $phone = isset($payload['phone']) ? trim((string) $payload['phone']) : '';
        $name = isset($payload['name']) ? trim((string) $payload['name']) : '';
        $surname = isset($payload['surname']) ? trim((string) $payload['surname']) : '';
        $businessName = isset($payload['business_name']) ? trim((string) $payload['business_name']) : '';

        $excludeId = null;
        if (! empty($payload['document_type']) && ! empty($payload['document_number'])) {
            $exact = $this->findExact($payload['document_type'], $payload['document_number']);
            $excludeId = $exact?->id;
        }

        // 1) Match por email vía client_contacts.
        if ($email !== '') {
            $matches = Client::query()
                ->whereHas('contacts', fn ($q) => $q->whereRaw('LOWER(email) = ?', [strtolower($email)]))
                ->limit(self::MAX_RESULTS)
                ->get();

            foreach ($matches as $client) {
                if ($excludeId !== null && $client->id === $excludeId) {
                    continue;
                }
                $candidates->push([
                    'client' => $client,
                    'score' => 0.95,
                    'reason' => 'email_match',
                    'reasons' => ['email_match'],
                ]);
            }
        }

        // 2) Match por teléfono vía client_contacts.
        if ($phone !== '') {
            $normalizedPhone = preg_replace('/\s+/', '', $phone) ?? $phone;
            $matches = Client::query()
                ->whereHas('contacts', function ($q) use ($normalizedPhone, $phone): void {
                    $q->where('phone', $phone)
                        ->orWhereRaw("regexp_replace(phone, '\\s+', '', 'g') = ?", [$normalizedPhone]);
                })
                ->limit(self::MAX_RESULTS)
                ->get();

            foreach ($matches as $client) {
                if ($excludeId !== null && $client->id === $excludeId) {
                    continue;
                }
                $candidates->push([
                    'client' => $client,
                    'score' => 0.9,
                    'reason' => 'phone_match',
                    'reasons' => ['phone_match'],
                ]);
            }
        }

        // 3) Similitud trigram sobre nombre + apellidos + razón social.
        $needle = trim(implode(' ', array_filter([$name, $surname, $businessName], fn ($v) => $v !== '')));

        if ($needle !== '') {
            $haystackExpr = "coalesce(name, '') || ' ' || coalesce(surname, '') || ' ' || coalesce(business_name, '')";

            $rows = DB::table('clients')
                ->whereNull('deleted_at')
                ->select('id')
                ->selectRaw("similarity(unaccent($haystackExpr), unaccent(?)) AS score", [$needle])
                ->whereRaw("similarity(unaccent($haystackExpr), unaccent(?)) > ?", [
                    $needle,
                    self::SIMILARITY_THRESHOLD,
                ])
                ->orderByDesc('score')
                ->limit(self::MAX_RESULTS)
                ->get();

            $ids = $rows->pluck('id')->all();
            $clients = Client::query()->whereIn('id', $ids)->get()->keyBy('id');

            foreach ($rows as $row) {
                $client = $clients->get($row->id);
                if ($client === null) {
                    continue;
                }
                if ($excludeId !== null && $client->id === $excludeId) {
                    continue;
                }
                $candidates->push([
                    'client' => $client,
                    'score' => (float) $row->score,
                    'reason' => 'name_similarity',
                    'reasons' => ['name_similarity'],
                ]);
            }
        }

        // Deduplicar por client_id, conservando el mejor score y agregando razones.
        $byId = [];
        foreach ($candidates as $candidate) {
            $id = $candidate['client']->id;
            if (! isset($byId[$id])) {
                $byId[$id] = $candidate;

                continue;
            }

            // Combinar
            if ($candidate['score'] > $byId[$id]['score']) {
                $byId[$id]['score'] = $candidate['score'];
                $byId[$id]['reason'] = $candidate['reason'];
            }
            $byId[$id]['reasons'] = array_values(array_unique(array_merge(
                $byId[$id]['reasons'],
                $candidate['reasons'],
            )));
        }

        return collect(array_values($byId))
            ->sortByDesc('score')
            ->take(self::MAX_RESULTS)
            ->values();
    }
}
