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
    days_overdue?: number;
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

export type ReportMonthlyCases = {
    month: string;
    label: string;
    opened: number;
    closed: number;
};

export type ReportMonthlyFinance = {
    month: string;
    label: string;
    invoiced: string;
    collected: string;
};

export type ReportTopClient = {
    client_id: number;
    name: string;
    total: string;
    invoices_count: number;
};

export type ReportStaleCase = {
    id: number;
    number: string;
    title: string;
    status: string;
    status_label: string;
    legal_area: string;
    days_since_update: number;
};

export type ReportKpis = {
    active_cases: number;
    opened_in_range: number;
    closed_in_range: number;
    upcoming_trials: number;
    overdue_tasks: number;
    critical_deadlines_7d: number;
    invoiced_open_total?: string;
    collected_in_range?: string;
    collected_count_in_range?: number;
    provisions_pending_total?: string;
};

export type ReportsPayload = {
    kpis: ReportKpis;
    cases_by_status: ReportRowByStatus[];
    cases_by_legal_area: ReportRowByLegalArea[];
    cases_by_responsible: ReportRowByResponsible[];
    monthly_cases: ReportMonthlyCases[];
    monthly_finance: ReportMonthlyFinance[] | null;
    top_clients: ReportTopClient[] | null;
    upcoming_trials: ReportTrial[];
    critical_deadlines: ReportTask[];
    overdue_tasks: ReportTask[];
    stale_cases: ReportStaleCase[];
    pending_provisions: ReportProvision[] | null;
    payments_in_range: ReportPaymentsRange | null;
};
