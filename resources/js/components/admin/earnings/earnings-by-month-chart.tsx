import {
    Bar,
    BarChart,
    CartesianGrid,
    Legend,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatUsd } from '@/lib/format';
import type { MonthlyEarningPoint } from '@/types/admin-earnings';

type Props = {
    data: MonthlyEarningPoint[];
    subscriptionsAvailable: boolean;
};

function formatYAxis(value: number): string {
    if (value >= 1000) {
        return `$${(value / 1000).toFixed(value % 1000 === 0 ? 0 : 1)}k`;
    }

    return `$${value}`;
}

export function EarningsByMonthChart({ data, subscriptionsAvailable }: Props) {
    const hasActivity = data.some(
        (point) => point.commission > 0 || point.subscriptions > 0,
    );

    return (
        <Card>
            <CardHeader>
                <CardTitle>Earnings by Month — Last 12 Months</CardTitle>
                <CardDescription>
                    Paid payout commissions and collected Stripe subscription
                    invoices by month.
                    {!subscriptionsAvailable &&
                        ' Subscription bars will appear once Stripe is reachable.'}
                </CardDescription>
            </CardHeader>
            <CardContent>
                {!hasActivity ? (
                    <p className="py-10 text-center text-sm text-muted-foreground">
                        No paid commissions or collected subscription invoices
                        in the last 12 months.
                    </p>
                ) : (
                    <ResponsiveContainer width="100%" height={280}>
                        <BarChart
                            data={data}
                            margin={{
                                top: 8,
                                right: 16,
                                left: 4,
                                bottom: 0,
                            }}
                        >
                            <CartesianGrid
                                strokeDasharray="3 3"
                                className="stroke-border"
                            />
                            <XAxis dataKey="month" tick={{ fontSize: 11 }} />
                            <YAxis
                                tick={{ fontSize: 11 }}
                                tickFormatter={formatYAxis}
                            />
                            <Tooltip
                                formatter={(value) => formatUsd(Number(value))}
                            />
                            <Legend />
                            <Bar
                                dataKey="commission"
                                name="Commission"
                                stackId="earnings"
                                fill="#6366f1"
                                radius={[0, 0, 0, 0]}
                            />
                            <Bar
                                dataKey="subscriptions"
                                name="Subscriptions"
                                stackId="earnings"
                                fill="#10b981"
                                radius={[4, 4, 0, 0]}
                            />
                        </BarChart>
                    </ResponsiveContainer>
                )}
            </CardContent>
        </Card>
    );
}
