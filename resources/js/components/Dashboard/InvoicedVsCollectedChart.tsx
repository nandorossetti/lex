import { Bar, BarChart, CartesianGrid, XAxis, YAxis } from 'recharts';

import {
    ChartContainer,
    ChartLegend,
    ChartLegendContent,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';

const config = {
    invoiced: {
        label: 'Facturado',
        color: 'var(--chart-1)',
    },
    collected: {
        label: 'Cobrado',
        color: 'var(--chart-2)',
    },
} satisfies ChartConfig;

type Props = {
    data: Array<{
        period: string;
        label: string;
        invoiced: string;
        collected: string;
    }>;
};

const numericData = (
    data: Props['data'],
): Array<{
    period: string;
    label: string;
    invoiced: number;
    collected: number;
}> =>
    data.map((d) => ({
        period: d.period,
        label: d.label,
        invoiced: Number(d.invoiced) || 0,
        collected: Number(d.collected) || 0,
    }));

const eurFormatter = new Intl.NumberFormat('es-ES', {
    style: 'currency',
    currency: 'EUR',
    maximumFractionDigits: 0,
});

export function InvoicedVsCollectedChart({ data }: Props) {
    const numeric = numericData(data);

    return (
        <ChartContainer config={config} className="h-[220px] w-full">
            <BarChart
                data={numeric}
                margin={{ top: 8, right: 16, left: 0, bottom: 8 }}
            >
                <CartesianGrid strokeDasharray="3 3" vertical={false} />
                <XAxis
                    dataKey="label"
                    tickLine={false}
                    axisLine={false}
                    tickMargin={8}
                />
                <YAxis
                    tickLine={false}
                    axisLine={false}
                    width={48}
                    tickFormatter={(value: number) =>
                        eurFormatter.format(value)
                    }
                />
                <ChartTooltip
                    content={
                        <ChartTooltipContent
                            formatter={(value, name) => (
                                <div className="flex w-full items-center justify-between gap-3">
                                    <span className="text-muted-foreground">
                                        {name === 'invoiced'
                                            ? 'Facturado'
                                            : 'Cobrado'}
                                    </span>
                                    <span className="font-mono font-medium tabular-nums">
                                        {eurFormatter.format(
                                            Number(value) || 0,
                                        )}
                                    </span>
                                </div>
                            )}
                        />
                    }
                />
                <ChartLegend content={<ChartLegendContent />} />
                <Bar
                    dataKey="invoiced"
                    fill="var(--color-invoiced)"
                    radius={[3, 3, 0, 0]}
                />
                <Bar
                    dataKey="collected"
                    fill="var(--color-collected)"
                    radius={[3, 3, 0, 0]}
                />
            </BarChart>
        </ChartContainer>
    );
}
