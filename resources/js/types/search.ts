export type SearchCaseHit = {
    id: number;
    number: string;
    title: string | null;
    status: string;
    legal_area: string;
    opened_at: string | null;
    client_display_name: string | null;
    snippet: string | null;
};

export type SearchClientHit = {
    id: number;
    display_name: string;
    document_number_masked: string | null;
    type: string;
};

export type SearchDocumentHit = {
    id: number;
    title: string;
    document_type: string;
    case_number: string | null;
    mime_type: string;
    snippet: string | null;
};

export type SearchCommunicationHit = {
    id: number;
    subject: string | null;
    type: string;
    occurred_at: string | null;
    case_number: string | null;
    snippet: string | null;
};

export type SearchResults = {
    cases: SearchCaseHit[];
    clients: SearchClientHit[];
    documents: SearchDocumentHit[];
    communications: SearchCommunicationHit[];
    total: number;
};

export type SearchAutocompleteResults = {
    cases: SearchCaseHit[];
    clients: { id: number; display_name: string }[];
    documents: SearchDocumentHit[];
    communications: SearchCommunicationHit[];
    total: number;
};
