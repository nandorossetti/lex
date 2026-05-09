import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { CaseBalance } from '@/types/finance';

import { MoneyAmount } from './MoneyAmount';

type Props = {
    balance: CaseBalance;
};

export function FinancialSummaryCard({ balance }: Props) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>Saldo del expediente</CardTitle>
            </CardHeader>
            <CardContent className="grid gap-4 md:grid-cols-3 lg:grid-cols-6">
                <Field
                    label="Cobrado"
                    value={balance.total_cobrado}
                    tone="positive"
                />
                <Field
                    label="Provisionado"
                    value={balance.total_provisionado_recibido}
                    tone="positive"
                />
                <Field
                    label="Gastos"
                    value={balance.total_gastos}
                    tone="negative"
                />
                <Field label="Facturado" value={balance.total_facturado} />
                <Field
                    label="Pendiente"
                    value={balance.total_pendiente}
                    tone="warning"
                />
                <Field
                    label="Saldo cliente"
                    value={balance.saldo_cliente}
                    bold
                />
            </CardContent>
        </Card>
    );
}

function Field({
    label,
    value,
    tone,
    bold,
}: {
    label: string;
    value: string;
    tone?: 'positive' | 'negative' | 'warning';
    bold?: boolean;
}) {
    const toneClass =
        tone === 'positive'
            ? 'text-emerald-700 dark:text-emerald-400'
            : tone === 'negative'
              ? 'text-red-700 dark:text-red-400'
              : tone === 'warning'
                ? 'text-amber-700 dark:text-amber-400'
                : '';

    return (
        <div>
            <p className="mb-0.5 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {label}
            </p>
            <p
                className={`text-sm ${bold ? 'font-semibold' : ''} ${toneClass}`}
            >
                <MoneyAmount value={value} />
            </p>
        </div>
    );
}
