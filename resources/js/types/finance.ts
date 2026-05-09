/**
 * Tipos de dominio del módulo Finanzas (Fase 7).
 *
 * Coinciden con los enums PHP en `app/Enums/*.php`. TODOS los importes son
 * strings decimales formato "1234.50" — el cliente NUNCA hace aritmética
 * monetaria; sólo formatea con `<MoneyAmount>`.
 */

import type { EnumOption } from '@/types/clients';

export type ProvisionStatus =
    | 'solicitada'
    | 'parcialmente_recibida'
    | 'recibida'
    | 'aplicada'
    | 'devuelta'
    | 'cancelada';

export type PaymentMethod =
    | 'efectivo'
    | 'transferencia'
    | 'tarjeta'
    | 'bizum'
    | 'paypal'
    | 'cheque'
    | 'otro';

export type ExpenseTypeValue =
    | 'honorarios'
    | 'suplidos'
    | 'tasas'
    | 'procurador'
    | 'perito'
    | 'desplazamiento'
    | 'otro';

export type InvoiceStatus = 'borrador' | 'emitida' | 'cobrada' | 'anulada';

// ---------------------------------------------------------------------------
// Resources que envía el backend.
// ---------------------------------------------------------------------------

export type ProvisionResource = {
    id: number;
    requested_amount: string;
    received_amount: string;
    requested_at: string | null;
    received_at: string | null;
    concept: string;
    status: ProvisionStatus;
    payment_method: PaymentMethod | null;
};

export type PaymentResource = {
    id: number;
    amount: string;
    paid_at: string | null;
    concept: string | null;
    payment_method: PaymentMethod;
    invoice_id: number | null;
};

export type ExpenseResource = {
    id: number;
    amount: string;
    expense_date: string | null;
    concept: string;
    expense_type: ExpenseTypeValue;
    paid_to: string | null;
};

export type InvoiceSummary = {
    id: number;
    invoice_number: string | null;
    status: InvoiceStatus;
    issued_at: string | null;
    total_amount: string;
    base_amount?: string;
    vat_amount?: string;
    withholding_amount?: string;
};

export type CaseBalance = {
    total_cobrado: string;
    total_provisionado_recibido: string;
    total_gastos: string;
    total_facturado: string;
    total_pendiente: string;
    saldo_cliente: string;
};

export type CaseEconomy = {
    balance: CaseBalance;
    provisions: ProvisionResource[];
    payments: PaymentResource[];
    expenses: ExpenseResource[];
    invoices: InvoiceSummary[];
};

export type FinanceOptions = {
    provision_statuses: EnumOption[];
    payment_methods: EnumOption[];
    expense_types: EnumOption[];
    invoice_statuses: EnumOption[];
};

// Líneas de factura para el editor (frontend).
export type InvoiceLineDraft = {
    description: string;
    quantity: string;
    unit_price: string;
    tax_rate: string;
    withholding_rate: string;
};

export type InvoiceTotalsPreview = {
    base: string;
    vat: string;
    withholding: string;
    total: string;
    lines: Array<{
        description: string;
        quantity: string;
        unit_price: string;
        tax_rate: string;
        withholding_rate: string;
        line_total: string;
    }>;
};
