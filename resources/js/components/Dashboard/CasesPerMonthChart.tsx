import { CartesianGrid, Line, LineChart, XAxis, YAxis } from 'recharts';

import {
    ChartContainer,
    ChartTooltip,
    ChartTooltipContent,
} from '@/components/ui/chart';
import type { ChartConfig } from '@/components/ui/chart';

const config = {
    count: {
        label: 'Expedientes',
        color: 'var(--chart-1)',
    },
} satisfies ChartConfig;

type Props = {
    data: Array<{
        period: string;
        label: string;
        count: number;
    }>;
};

export function CasesPerMonthChart({ data }: Props) {
    return (
        <ChartContainer config={config} className="h-[220px] w-full">
            <LineChart
                data={data}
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
                    width={28}
                    allowDecimals={false}
                />
                <ChartTooltip content={<ChartTooltipContent />} />
                <Line
                    dataKey="count"
                    type="monotone"
                    stroke="var(--color-count)"
                    strokeWidth={2}
                    dot={{ r: 3 }}
                    activeDot={{ r: 5 }}
                />
            </LineChart>
        </ChartContainer>
    );
}
