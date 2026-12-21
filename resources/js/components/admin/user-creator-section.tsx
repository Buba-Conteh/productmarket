import { Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    CreditCard,
    DollarSign,
    Film,
    Package,
    RefreshCw,
} from 'lucide-react';
import { useState } from 'react';
import { CopyableCode } from '@/components/admin/copyable-code';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatCompactNumber, formatUsd } from '@/lib/format';

export interface AdminCreatorSocialAccount {
    id: string;
    platform_name: string;
    platform_slug: string;
    handle: string;
    follower_count: number;
    avg_views: number;
    total_likes: number;
    post_count: number;
    engagement_rate: string | null;
    verified: boolean;
    last_synced_at: string | null;
    token_expires_at: string | null;
    token_status: 'healthy' | 'expiring' | 'expired' | 'unknown';
}

export interface AdminCreatorPayout {
    id: string;
    campaign_title: string;
    payout_type: string | null;
    gross_amount: string;
    net_amount: string;
    status: string;
    failure_reason: string | null;
    paid_at: string | null;
    created_at: string | null;
}

export interface AdminCreatorEntry {
    id: string;
    campaign_title: string;
    type: string | null;
    status: string;
    submitted_at: string | null;
    created_at: string | null;
}

export interface AdminCreatorDetail {
    id: string;
    display_name: string | null;
    bio: string | null;
    niches: string[];
    onboarding_completed_at: string | null;
    stripe_connect_id: string | null;
    stripe_connect_status: string;
    total_earned: string;
    pending_earnings: string;
    stats: {
        total_entries: number;
        approved_entries: number;
        applications_count: number;
        payouts_count: number;
        failed_payouts_count: number;
        fulfillments_count: number;
    };
    social_accounts: AdminCreatorSocialAccount[];
    recent_payouts: AdminCreatorPayout[];
    recent_entries: AdminCreatorEntry[];
}

function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleDateString();
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return 'Never';
    }

    return new Date(iso).toLocaleString();
}

function connectBadgeVariant(
    status: string,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'active') {
        return 'default';
    }

    if (status === 'restricted') {
        return 'destructive';
    }

    if (status === 'pending') {
        return 'secondary';
    }

    return 'outline';
}

function tokenBadgeVariant(
    status: AdminCreatorSocialAccount['token_status'],
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'healthy') {
        return 'default';
    }

    if (status === 'expiring') {
        return 'secondary';
    }

    if (status === 'expired') {
        return 'destructive';
    }

    return 'outline';
}

function payoutStatusVariant(
    status: string,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'paid') {
        return 'default';
    }

    if (status === 'failed') {
        return 'destructive';
    }

    if (status === 'processing' || status === 'pending') {
        return 'secondary';
    }

    return 'outline';
}

export function UserCreatorSection({
    userId,
    creator,
}: {
    userId: string;
    creator: AdminCreatorDetail;
}) {
    const [syncingAccountId, setSyncingAccountId] = useState<string | null>(
        null,
    );

    function syncSocialAccount(socialAccountId: string) {
        router.post(
            route('admin.users.sync-social', {
                user: userId,
                socialAccount: socialAccountId,
            }),
            {},
            {
                preserveScroll: true,
                onStart: () => setSyncingAccountId(socialAccountId),
                onFinish: () => setSyncingAccountId(null),
            },
        );
    }

    return (
        <div className="space-y-6">
            {/* Creator KPI Row */}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardDescription>Total Earned</CardDescription>
                        <DollarSign className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold">
                            {formatUsd(creator.total_earned)}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            Pending: {formatUsd(creator.pending_earnings)}
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardDescription>Stripe Connect</CardDescription>
                        <CreditCard className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent className="space-y-1.5">
                        <Badge
                            variant={connectBadgeVariant(
                                creator.stripe_connect_status,
                            )}
                            className="capitalize"
                        >
                            {creator.stripe_connect_status.replaceAll('_', ' ')}
                        </Badge>
                        <div>
                            <CopyableCode value={creator.stripe_connect_id} />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardDescription>Campaign Activity</CardDescription>
                        <Film className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold">
                            {creator.stats.total_entries}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {creator.stats.approved_entries} approved ·{' '}
                            {creator.stats.applications_count} applications
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardDescription>
                            Payouts &amp; Products
                        </CardDescription>
                        <Package className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold">
                            {creator.stats.payouts_count}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {creator.stats.failed_payouts_count > 0 ? (
                                <span className="text-destructive">
                                    {creator.stats.failed_payouts_count} failed
                                </span>
                            ) : (
                                '0 failed'
                            )}{' '}
                            · {creator.stats.fulfillments_count} fulfillments
                        </p>
                    </CardContent>
                </Card>
            </div>

            {/* Creator Profile Details */}
            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <CardTitle className="text-base">
                                {creator.display_name ?? 'Unnamed Creator'}
                            </CardTitle>
                            <CardDescription>Creator Profile</CardDescription>
                        </div>
                        <Badge
                            variant={
                                creator.onboarding_completed_at
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            {creator.onboarding_completed_at
                                ? `Onboarded ${formatDate(creator.onboarding_completed_at)}`
                                : 'Onboarding incomplete'}
                        </Badge>
                    </div>
                </CardHeader>
                <CardContent className="space-y-4 text-sm">
                    {creator.bio ? (
                        <p className="text-muted-foreground">{creator.bio}</p>
                    ) : (
                        <p className="text-muted-foreground">
                            No bio provided.
                        </p>
                    )}

                    <div>
                        <p className="mb-1.5 text-xs text-muted-foreground">
                            Niches
                        </p>
                        {creator.niches.length === 0 ? (
                            <span className="text-xs text-muted-foreground">
                                None selected
                            </span>
                        ) : (
                            <div className="flex flex-wrap gap-1.5">
                                {creator.niches.map((niche) => (
                                    <Badge key={niche} variant="secondary">
                                        {niche}
                                    </Badge>
                                ))}
                            </div>
                        )}
                    </div>
                </CardContent>
            </Card>

            {/* Connected Social Accounts */}
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">
                        Connected Social Accounts
                    </CardTitle>
                    <CardDescription>
                        Synced audience metrics and OAuth token health
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {creator.social_accounts.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">
                            No social accounts connected.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Platform</TableHead>
                                        <TableHead>Handle</TableHead>
                                        <TableHead>Followers</TableHead>
                                        <TableHead>Avg Views</TableHead>
                                        <TableHead>Engagement</TableHead>
                                        <TableHead>Token Health</TableHead>
                                        <TableHead>Last Synced</TableHead>
                                        <TableHead className="text-right">
                                            Sync
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {creator.social_accounts.map((account) => (
                                        <TableRow key={account.id}>
                                            <TableCell className="font-medium">
                                                {account.platform_name}
                                            </TableCell>
                                            <TableCell>
                                                <div className="flex items-center gap-1.5">
                                                    <span>
                                                        @{account.handle}
                                                    </span>
                                                    {account.verified && (
                                                        <CheckCircle2 className="size-3.5 text-blue-500" />
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {formatCompactNumber(
                                                    account.follower_count,
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {formatCompactNumber(
                                                    account.avg_views,
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                {account.engagement_rate !==
                                                null
                                                    ? `${account.engagement_rate}%`
                                                    : '—'}
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant={tokenBadgeVariant(
                                                        account.token_status,
                                                    )}
                                                    className="capitalize"
                                                >
                                                    {account.token_status ===
                                                        'expired' && (
                                                        <AlertTriangle className="mr-1 size-3" />
                                                    )}
                                                    {account.token_status}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {formatDateTime(
                                                    account.last_synced_at,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={
                                                        syncingAccountId ===
                                                        account.id
                                                    }
                                                    onClick={() =>
                                                        syncSocialAccount(
                                                            account.id,
                                                        )
                                                    }
                                                >
                                                    <RefreshCw
                                                        className={`mr-1 size-3.5 ${
                                                            syncingAccountId ===
                                                            account.id
                                                                ? 'animate-spin'
                                                                : ''
                                                        }`}
                                                    />
                                                    {syncingAccountId ===
                                                    account.id
                                                        ? 'Syncing…'
                                                        : 'Sync'}
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* Recent Payouts */}
            <Card>
                <CardHeader className="flex flex-row items-center justify-between">
                    <div>
                        <CardTitle className="text-base">
                            Recent Payouts
                        </CardTitle>
                        <CardDescription>
                            Latest 10 payouts for this creator
                        </CardDescription>
                    </div>
                    <Button asChild variant="outline" size="sm">
                        <Link href={route('admin.payouts.index')}>
                            All Admin Payouts
                        </Link>
                    </Button>
                </CardHeader>
                <CardContent>
                    {creator.recent_payouts.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">
                            No payouts yet.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Campaign</TableHead>
                                        <TableHead>Type</TableHead>
                                        <TableHead>Net Amount</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Failure / Note</TableHead>
                                        <TableHead>Date</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {creator.recent_payouts.map((payout) => (
                                        <TableRow key={payout.id}>
                                            <TableCell className="font-medium">
                                                {payout.campaign_title}
                                            </TableCell>
                                            <TableCell className="capitalize">
                                                {payout.payout_type?.replaceAll(
                                                    '_',
                                                    ' ',
                                                ) ?? '—'}
                                            </TableCell>
                                            <TableCell className="font-medium">
                                                {formatUsd(payout.net_amount)}
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant={payoutStatusVariant(
                                                        payout.status,
                                                    )}
                                                    className="capitalize"
                                                >
                                                    {payout.status}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="max-w-xs truncate text-xs text-muted-foreground">
                                                {payout.failure_reason ?? '—'}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatDate(
                                                    payout.paid_at ??
                                                        payout.created_at,
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* Recent Entries */}
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">Recent Entries</CardTitle>
                    <CardDescription>
                        Latest 10 campaign entries submitted by this creator
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {creator.recent_entries.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">
                            No entries submitted yet.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Campaign</TableHead>
                                        <TableHead>Type</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Submitted</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {creator.recent_entries.map((entry) => (
                                        <TableRow key={entry.id}>
                                            <TableCell className="font-medium">
                                                {entry.campaign_title}
                                            </TableCell>
                                            <TableCell className="capitalize">
                                                {entry.type ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant="outline"
                                                    className="capitalize"
                                                >
                                                    {entry.status.replaceAll(
                                                        '_',
                                                        ' ',
                                                    )}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatDate(
                                                    entry.submitted_at ??
                                                        entry.created_at,
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </CardContent>
            </Card>
        </div>
    );
}
