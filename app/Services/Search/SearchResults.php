<?php

namespace App\Services\Search;

/**
 * DTO de resultados del buscador global (Fase 8).
 *
 * Cada categoría es un array de filas pre-presentadas. El controlador / endpoint
 * JSON serializa directamente este DTO. NO incluir campos sensibles (PII) más
 * allá de los necesarios para el listado: el documento se muestra al hacer
 * click en su ruta protegida, no aquí.
 *
 * @phpstan-type CaseRow array{id:int,number:string,title:?string,status:string,legal_area:string,opened_at:?string,snippet:?string}
 * @phpstan-type ClientRow array{id:int,display_name:string,document_number_masked:?string,type:string}
 * @phpstan-type DocumentRow array{id:int,title:string,document_type:string,case_number:?string,mime_type:string,snippet:?string}
 * @phpstan-type CommunicationRow array{id:int,subject:?string,type:string,occurred_at:?string,case_number:?string,snippet:?string}
 */
final class SearchResults
{
    /**
     * @param  array<int, array<string, mixed>>  $cases
     * @param  array<int, array<string, mixed>>  $clients
     * @param  array<int, array<string, mixed>>  $documents
     * @param  array<int, array<string, mixed>>  $communications
     */
    public function __construct(
        public readonly array $cases,
        public readonly array $clients,
        public readonly array $documents,
        public readonly array $communications,
    ) {}

    public function total(): int
    {
        return count($this->cases)
            + count($this->clients)
            + count($this->documents)
            + count($this->communications);
    }

    /**
     * @return array{cases: array<int, array<string, mixed>>, clients: array<int, array<string, mixed>>, documents: array<int, array<string, mixed>>, communications: array<int, array<string, mixed>>, total: int}
     */
    public function toArray(): array
    {
        return [
            'cases' => $this->cases,
            'clients' => $this->clients,
            'documents' => $this->documents,
            'communications' => $this->communications,
            'total' => $this->total(),
        ];
    }
}
