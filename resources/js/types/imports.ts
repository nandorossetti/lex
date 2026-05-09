export type ImportStatus =
    | 'uploaded'
    | 'validating'
    | 'validated'
    | 'executing'
    | 'completed'
    | 'failed';

export type ImportSummary = {
    id: number;
    type: string;
    filename: string;
    status: ImportStatus | string;
    total_rows: number;
    valid_rows: number;
    error_rows: number;
    uploaded_by: number;
    created_at: string | null;
};

export type ImportRowStatus =
    | 'pending'
    | 'valid'
    | 'invalid'
    | 'executed'
    | 'error';

export type ImportRow = {
    id: number;
    row_number: number;
    status: ImportRowStatus | string;
    raw_data: Record<string, unknown>;
    normalized_data: Record<string, unknown> | null;
    errors: Record<string, string> | null;
    created_entity_type: string | null;
    created_entity_id: number | null;
};
