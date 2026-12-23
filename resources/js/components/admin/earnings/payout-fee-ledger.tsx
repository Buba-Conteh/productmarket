import { router } from '@inertiajs/react';
import { Search, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatUsd } from '@/lib/format';
import { index as earningsIndex } from '@/routes/admin/earnings';
import type {
    EarningsFilters,
    EarningsRangeFilter,
    EarningsStatusFilter,
    PayoutFeeLedgerPaginator,
    PayoutFeeLedgerRow,
} from '@/types/admin-earnings';

type Props = {
    ledger: PayoutFeeLedgerPaginator;
    filters: EarningsFilters;
};

const STATUS_LABELS: Record<EarningsStatusFilter, string> = {
    all: 'All fees',
    paid: 'Paid',
    owed: 'Still owed',
};

const RANGE_LABELS: Record<EarningsRangeFilter, string> = {
    all: 'All time',
    '30d': '30 days',
    '90d': '90 days',
    ytd: 'Year to date',
};

const ROW_STATUS_CLASSES: Record<PayoutFeeLedgerRow['status'], string> = {
    paid: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400',
    pending:
        'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-400',
    processing:
        'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
    failed: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
};

function decodePaginationLabel(label: string): string {
    return label
        .replaceAll('&laquo;', '«')
        .replaceAll('&raquo;', '»')
        .replaceAll('&amp;', '&');
}

function buildQuery(next: EarningsFilters): Record<string, string> {
    const query: Record<string, string> = {};

    if (next.status !== 'all') {
        query.status = next.status;
    }

    if (next.range !== 'all') {
        query.range = next.range;
    }

    if (next.search.trim() !== '') {
        query.search = next.search.trim();
    }

    return query;
}

export function PayoutFeeLedger({ ledger, filters }: Props) {
    const [searchInput, setSearchInput] = useState(filters.search);

    const visitWith = (patch: Partial<EarningsFilters>) => {
        const next: EarningsFilters = {
            ...filters,
            search: searchInput,
            ...patch,
        };

        router.visit(earningsIndex.url({ query: buildQuery(next) }), {
            preserveScroll: true,
            preserveState: true,
        });
    };

    const handleSearchSubmit = (event: FormEvent) => {
        event.preventDefault();
        visitWith({ search: searchInput });
    };

    const handleClearSearch = () => {
        setSearchInput('');
        visitWith({ search: '' });
    };

    return (
        <Card>
            <CardHeader>
                <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <CardTitle>Payout Fee Ledger</CardTitle>
                        <CardDescription>
                            Every commission-bearing payout across the platform.
                        </CardDescription>
                    </div>

                    <form
                        onSubmit={handleSearchSubmit}
                        className="flex w-full items-center gap-2 sm:w-auto"
                    >
                        <div className="relative flex-1 sm:w-64">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={searchInput}
                                onChange={(e) => setSearchInput(e.target.value)}
                                placeholder="Search campaign or creator…"
                                className="pr-8 pl-8"
                            />
                            {searchInput !== '' && (
                                <button
                                    type="button"
                                    onClick={handleClearSearch}
                                    aria-label="Clear search"
                                    className="absolute top-1/2 right-2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                                >
                                    <X className="size-3.5" />
                                </button>
                            )}
                        </div>
                        <Button type="submit" size="sm" variant="secondary">
                            Filter
                        </Button>
                    </form>
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3 pt-2">
                    <div className="flex flex-wrap gap-1">
                        {(
                            Object.keys(STATUS_LABELS) as EarningsStatusFilter[]
                        ).map((status) => (
                            <Button
                                key={status}
                                type="button"
                                size="sm"
                                variant={
                                    filters.status === status
                                        ? 'default'
                                        : 'ghost'
                                }
                                onClick={() => visitWith({ status })}
                            >
                                {STATUS_LABELS[status]}
                            </Button>
                        ))}
                    </div>

                    <div className="flex flex-wrap gap-1">
                        {(
                            Object.keys(RANGE_LABELS) as EarningsRangeFilter[]
                        ).map((range) => (
                            <Button
                                key={range}
                                type="button"
                                size="sm"
                                variant={
                                    filters.range === range
                                        ? 'secondary'
                                        : 'ghost'
                                }
                                onClick={() => visitWith({ range })}
                            >
                                {RANGE_LABELS[range]}
                            </Button>
                        ))}
                    </div>
                </div>
            </CardHeader>

            <CardContent className="space-y-4">
                <div className="overflow-x-auto rounded-xl border border-border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Campaign</TableHead>
                                <TableHead>Creator</TableHead>
                                <TableHead className="text-right">
                                    Gross Amount
                                </TableHead>
                                <TableHead className="text-right">
                                    Platform Fee
                                </TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>Date</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {ledger.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="py-12 text-center text-muted-foreground"
                                    >
                                        No payout fees match the current
                                        filters.
                                    </TableCell>
                                </TableRow>
                            )}
                            {ledger.data.map((row) => (
                                <TableRow key={row.id}>
                                    <TableCell>
                                        <div className="flex items-center gap-2">
                                            <span className="font-medium">
                                                {row.campaign_title}
                                            </span>
                                            {row.campaign_type && (
                                                <Badge
                                                    variant="outline"
                                                    className="text-xs capitalize"
                                                >
                                                    {row.campaign_type}
                                                </Badge>
                                            )}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <div className="text-sm font-medium">
                                            {row.creator_name}
                                        </div>
                                        {row.creator_email && (
                                            <div className="text-xs text-muted-foreground">
                                                {row.creator_email}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right text-sm tabular-nums">
                                        {formatUsd(row.gross_amount)}
                                    </TableCell>
                                    <TableCell className="text-right font-medium tabular-nums">
                                        {formatUsd(row.platform_fee)}
                                    </TableCell>
                                    <TableCell>
                                        <span
                                            className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium capitalize ${ROW_STATUS_CLASSES[row.status]}`}
                                        >
                                            {row.status}
                                        </span>
                                    </TableCell>
                                    <TableCell className="text-sm text-muted-foreground">
                                        {new Date(
                                            row.date,
                                        ).toLocaleDateString()}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                {ledger.last_page > 1 && (
                    <div className="flex flex-wrap items-center justify-between gap-2 text-sm text-muted-foreground">
                        <span>
                            Showing {ledger.from}–{ledger.to} of {ledger.total}
                        </span>
                        <div className="flex flex-wrap gap-1">
                            {ledger.links.map((link, index) => (
                                <Button
                                    key={index}
                                    type="button"
                                    variant={link.active ? 'default' : 'ghost'}
                                    size="sm"
                                    disabled={!link.url}
                                    onClick={() =>
                                        link.url &&
                                        router.visit(link.url, {
                                            preserveScroll: true,
                                        })
                                    }
                                >
                                    {decodePaginationLabel(link.label)}
                                </Button>
                            ))}
                        </div>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
