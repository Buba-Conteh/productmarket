import {
    Building2,
    ExternalLink,
    Globe,
    Megaphone,
    Package,
    Wallet,
} from 'lucide-react';
import { CopyableCode } from '@/components/admin/copyable-code';
import { Badge } from '@/components/ui/badge';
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
import { formatUsd } from '@/lib/format';

export interface AdminBrandCampaign {
    id: string;
    title: string;
    type: string;
    status: string;
    budget: string | null;
    entries_count: number;
    deadline: string | null;
    created_at: string | null;
}

export interface AdminBrandDetail {
    id: string;
    company_name: string | null;
    website: string | null;
    description: string | null;
    logo_url: string | null;
    industry_name: string | null;
    is_agency: boolean;
    stripe_customer_id: string | null;
    onboarding_completed_at: string | null;
    stats: {
        total_campaigns: number;
        active_campaigns: number;
        completed_campaigns: number;
        draft_campaigns: number;
        escrow_held: string;
        escrow_released: string;
        escrow_refunded: string;
        fulfillments_count: number;
    };
    recent_campaigns: AdminBrandCampaign[];
}

function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleDateString();
}

function campaignStatusVariant(
    status: string,
): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'active') {
        return 'default';
    }

    if (status === 'cancelled') {
        return 'destructive';
    }

    if (status === 'completed') {
        return 'secondary';
    }

    return 'outline';
}

export function UserBrandSection({ brand }: { brand: AdminBrandDetail }) {
    return (
        <div className="space-y-6">
            {/* Brand KPI Row */}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardDescription>Campaigns</CardDescription>
                        <Megaphone className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold">
                            {brand.stats.total_campaigns}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {brand.stats.active_campaigns} active ·{' '}
                            {brand.stats.completed_campaigns} completed ·{' '}
                            {brand.stats.draft_campaigns} draft
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardDescription>Escrow Held</CardDescription>
                        <Wallet className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold">
                            {formatUsd(brand.stats.escrow_held)}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            Not yet released or refunded
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardDescription>Escrow Released</CardDescription>
                        <Wallet className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold">
                            {formatUsd(brand.stats.escrow_released)}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            Refunded: {formatUsd(brand.stats.escrow_refunded)}
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardDescription>Product Fulfillments</CardDescription>
                        <Package className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold">
                            {brand.stats.fulfillments_count}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            Seeded product shipments &amp; claims
                        </p>
                    </CardContent>
                </Card>
            </div>

            {/* Brand Profile Details */}
            <Card>
                <CardHeader>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-3">
                            {brand.logo_url ? (
                                <img
                                    src={brand.logo_url}
                                    alt={brand.company_name ?? 'Brand logo'}
                                    className="size-10 rounded-lg border object-cover"
                                />
                            ) : (
                                <div className="flex size-10 items-center justify-center rounded-lg border bg-muted">
                                    <Building2 className="size-5 text-muted-foreground" />
                                </div>
                            )}
                            <div>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    {brand.company_name ?? 'Unnamed Brand'}
                                    {brand.is_agency && (
                                        <Badge variant="secondary">
                                            Agency
                                        </Badge>
                                    )}
                                </CardTitle>
                                <CardDescription>
                                    Brand Profile ·{' '}
                                    {brand.industry_name ?? 'No industry set'}
                                </CardDescription>
                            </div>
                        </div>

                        <Badge
                            variant={
                                brand.onboarding_completed_at
                                    ? 'default'
                                    : 'outline'
                            }
                        >
                            {brand.onboarding_completed_at
                                ? `Onboarded ${formatDate(brand.onboarding_completed_at)}`
                                : 'Onboarding incomplete'}
                        </Badge>
                    </div>
                </CardHeader>
                <CardContent className="space-y-4 text-sm">
                    {brand.description && (
                        <p className="text-muted-foreground">
                            {brand.description}
                        </p>
                    )}

                    <dl className="grid gap-4 sm:grid-cols-3">
                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Website
                            </dt>
                            <dd className="mt-0.5">
                                {brand.website ? (
                                    <a
                                        href={
                                            brand.website.startsWith('http')
                                                ? brand.website
                                                : `https://${brand.website}`
                                        }
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center gap-1 text-primary hover:underline"
                                    >
                                        <Globe className="size-3.5" />
                                        {brand.website}
                                        <ExternalLink className="size-3" />
                                    </a>
                                ) : (
                                    <span className="text-muted-foreground">
                                        —
                                    </span>
                                )}
                            </dd>
                        </div>

                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Industry
                            </dt>
                            <dd className="mt-0.5 font-medium">
                                {brand.industry_name ?? '—'}
                            </dd>
                        </div>

                        <div>
                            <dt className="text-xs text-muted-foreground">
                                Brand Stripe Customer ID
                            </dt>
                            <dd className="mt-1">
                                <CopyableCode
                                    value={brand.stripe_customer_id}
                                />
                            </dd>
                        </div>
                    </dl>
                </CardContent>
            </Card>

            {/* Recent Campaigns */}
            <Card>
                <CardHeader>
                    <CardTitle className="text-base">
                        Recent Campaigns
                    </CardTitle>
                    <CardDescription>
                        Latest 10 campaigns created by this brand
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    {brand.recent_campaigns.length === 0 ? (
                        <p className="py-6 text-center text-sm text-muted-foreground">
                            No campaigns created yet.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Title</TableHead>
                                        <TableHead>Type</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Budget / Prize</TableHead>
                                        <TableHead>Entries</TableHead>
                                        <TableHead>Deadline</TableHead>
                                        <TableHead>Created</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {brand.recent_campaigns.map((campaign) => (
                                        <TableRow key={campaign.id}>
                                            <TableCell className="font-medium">
                                                {campaign.title}
                                            </TableCell>
                                            <TableCell className="capitalize">
                                                {campaign.type}
                                            </TableCell>
                                            <TableCell>
                                                <Badge
                                                    variant={campaignStatusVariant(
                                                        campaign.status,
                                                    )}
                                                    className="capitalize"
                                                >
                                                    {campaign.status.replaceAll(
                                                        '_',
                                                        ' ',
                                                    )}
                                                </Badge>
                                            </TableCell>
                                            <TableCell>
                                                {campaign.budget !== null
                                                    ? formatUsd(campaign.budget)
                                                    : '—'}
                                            </TableCell>
                                            <TableCell>
                                                {campaign.entries_count}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatDate(campaign.deadline)}
                                            </TableCell>
                                            <TableCell className="text-muted-foreground">
                                                {formatDate(
                                                    campaign.created_at,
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
