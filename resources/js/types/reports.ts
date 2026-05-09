export type ReportRowByStatus = {
    status: string;
    label: string;
    count: number;
};

export type ReportRowByLegalArea = {
    legal_area: string;
    label: string;
    count: number;
};

export type ReportRowByResponsible = {
    responsible_user_id: number;
    name: string;
    count: number;
};

export type ReportTrial = {
    id: number;
    title: string;
    starts_at: string | null;
    case: { id: number; number: string; title: string | null } | null;
};

export type ReportTask = {
    id: number;
    title: string;
    due_at: string | null;
    assignee: { id: number; name: string } | null;
    case: { id: number; number: string; title: string | null } | null;
};

export type ReportProvision = {
    id: number;
    requested_amount: string;
    received_amount: string;
    requested_at: string | null;
    concept: string | null;
    status: string;
    case: { id: number; number: string } | null;
};

export type ReportPaymentsRange = {
    count: number;
    total_amount: string;
    from: string;
    to: string;
};

export type ReportsPayload = {
    cases_by_status: ReportRowByStatus[];
    cases_by_legal_area: ReportRowByLegalArea[];
    cases_by_responsible: ReportRowByResponsible[];
    upcoming_trials: ReportTrial[];
    critical_deadlines: ReportTask[];
    pending_provisions: ReportProvision[] | null;
    payments_in_range: ReportPaymentsRange | null;
};
