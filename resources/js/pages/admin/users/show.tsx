import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Ban,
    CheckCircle2,
    CreditCard,
    ExternalLink,
    Mail,
    MailCheck,
    Phone,
    Shield,
    ShieldCheck,
    UserCheck,
    Users,
    UserX,
} from 'lucide-react';
import { useState } from 'react';
import { CopyableCode } from '@/components/admin/copyable-code';
import { UserBrandSection } from '@/components/admin/user-brand-section';
import type { AdminBrandDetail } from '@/components/admin/user-brand-section';
import { UserCreatorSection } from '@/components/admin/user-creator-section';
import type { AdminCreatorDetail } from '@/components/admin/user-creator-section';
import { UserStatusConfirmDialog } from '@/components/admin/user-status-confirm-dialog';
import type { PendingStatusChange } from '@/components/admin/user-status-confirm-dialog';
import { FlashAlert } from '@/components/shared/flash-alert';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AdminLayout from '@/layouts/admin-layout';

interface AdminUserDetail {
    id: string;
    name: string;
    email: string;
    phone: string | null;
    country: string | null;
    avatar_url: string | null;
    status: 'active' | 'suspended' | 'banned';
    referral_code: string | null;
    stripe_id: string | null;
    email_verified_at: string | null;
    phone_verified_at: string | null;
    two_factor_enabled: boolean;
    last_active_at: string | null;
    created_at: string | null;
    roles: { name: string }[];
    subscriptions: {
        id: string;
        role: string;
        plan_key: string;
        stripe_status: string;
        synced_at: string | null;
    }[];
    referrals: {
        made_count: number;
        referred_by: {
            id: string;
            name: string;
            email: string;
        } | null;
    };
}

const STATUS_BADGE: Record<
    string,
    {
        label: string;
        variant: 'default' | 'secondary' | 'destructive' | 'outline';
    }
> = {
    active: { label: 'Active', variant: 'default' },
    suspended: { label: 'Suspended', variant: 'secondary' },
    banned: { label: 'Banned', variant: 'destructive' },
};

const ROLE_BADGE: Record<string, string> = {
    admin: 'text-orange-600 bg-orange-50 dark:bg-orange-950 dark:text-orange-400 border-orange-200 dark:border-orange-800',
    brand: 'text-blue-600 bg-blue-50 dark:bg-blue-950 dark:text-blue-400 border-blue-200 dark:border-blue-800',
    creator:
        'text-green-600 bg-green-50 dark:bg-green-950 dark:text-green-400 border-green-200 dark:border-green-800',
};

function initials(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function formatDateTime(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleString();
}

export default function AdminUserShow({
    user,
    brand,
    creator,
}: {
    user: AdminUserDetail;
    brand: AdminBrandDetail | null;
    creator: AdminCreatorDetail | null;
}) {
    const { auth } = usePage().props;
    const isSelf = user.id === String(auth.user.id);
    const statusMeta = STATUS_BADGE[user.status] ?? STATUS_BADGE.active;

    const [pendingStatus, setPendingStatus] =
        useState<PendingStatusChange | null>(null);
    const [busyAction, setBusyAction] = useState<string | null>(null);

    function submitStatus(status: 'active' | 'suspended' | 'banned') {
        router.patch(
            route('admin.users.update-status', { user: user.id }),
            { status },
            {
                preserveScroll: true,
                onStart: () => setBusyAction(`status:${status}`),
                onFinish: () => {
                    setBusyAction(null);
                    setPendingStatus(null);
                },
            },
        );
    }

    function verifyEmail() {
        router.post(
            route('admin.users.verify-email', { user: user.id }),
            {},
            {
                preserveScroll: true,
                onStart: () => setBusyAction('verify-email'),
                onFinish: () => setBusyAction(null),
            },
        );
    }

    return (
        <>
            <Head title={`${user.name} — Admin`} />

            <div className="space-y-6 p-6">
                <FlashAlert className="space-y-2" />

                {/* Back link */}
                <div>
                    <Button
                        asChild
                        variant="ghost"
                        size="sm"
                        className="-ml-2 text-muted-foreground"
                    >
                        <Link href={route('admin.users.index')}>
                            <ArrowLeft className="mr-1.5 size-4" />
                            Back to Users
                        </Link>
                    </Button>
                </div>

                {/* Header Card */}
                <Card>
                    <CardContent className="flex flex-wrap items-center justify-between gap-4 p-6">
                        <div className="flex min-w-0 items-center gap-4">
                            <Avatar className="size-14 shrink-0 border">
                                <AvatarImage
                                    src={user.avatar_url ?? undefined}
                                    alt={user.name}
                                />
                                <AvatarFallback className="text-base">
                                    {initials(user.name)}
                                </AvatarFallback>
                            </Avatar>

                            <div className="min-w-0 space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-2xl font-semibold tracking-tight">
                                        {user.name}
                                    </h1>
                                    <Badge variant={statusMeta.variant}>
                                        {statusMeta.label}
                                    </Badge>
                                    {user.roles.map((role) => (
                                        <span
                                            key={role.name}
                                            className={`inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-medium capitalize ${ROLE_BADGE[role.name] ?? ''}`}
                                        >
                                            {role.name === 'admin' && (
                                                <Shield className="size-3" />
                                            )}
                                            {role.name}
                                        </span>
                                    ))}
                                </div>
                                <p className="text-sm break-all text-muted-foreground">
                                    {user.email}
                                    {user.phone ? ` · ${user.phone}` : ''}
                                </p>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {brand && (
                                <Button asChild variant="outline" size="sm">
                                    <Link
                                        href={route('profiles.brand.show', {
                                            brandProfile: brand.id,
                                        })}
                                    >
                                        Public Brand Profile
                                        <ExternalLink className="ml-1.5 size-3.5" />
                                    </Link>
                                </Button>
                            )}
                            {creator && (
                                <Button asChild variant="outline" size="sm">
                                    <Link
                                        href={route('profiles.creator.show', {
                                            creatorProfile: creator.id,
                                        })}
                                    >
                                        Public Creator Profile
                                        <ExternalLink className="ml-1.5 size-3.5" />
                                    </Link>
                                </Button>
                            )}
                            {!user.email_verified_at && (
                                <Button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    disabled={busyAction !== null}
                                    onClick={verifyEmail}
                                >
                                    <MailCheck className="mr-1.5 size-4" />
                                    {busyAction === 'verify-email'
                                        ? 'Verifying…'
                                        : 'Verify Email'}
                                </Button>
                            )}
                            {!isSelf && (
                                <>
                                    {user.status !== 'active' && (
                                        <Button
                                            type="button"
                                            variant="default"
                                            size="sm"
                                            disabled={busyAction !== null}
                                            onClick={() =>
                                                submitStatus('active')
                                            }
                                        >
                                            <UserCheck className="mr-1.5 size-4" />
                                            {busyAction === 'status:active'
                                                ? 'Activating…'
                                                : 'Activate'}
                                        </Button>
                                    )}
                                    {user.status !== 'suspended' && (
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            disabled={busyAction !== null}
                                            onClick={() =>
                                                setPendingStatus({
                                                    userId: user.id,
                                                    userName: user.name,
                                                    status: 'suspended',
                                                })
                                            }
                                        >
                                            <UserX className="mr-1.5 size-4" />
                                            Suspend
                                        </Button>
                                    )}
                                    {user.status !== 'banned' && (
                                        <Button
                                            type="button"
                                            variant="destructive"
                                            size="sm"
                                            disabled={busyAction !== null}
                                            onClick={() =>
                                                setPendingStatus({
                                                    userId: user.id,
                                                    userName: user.name,
                                                    status: 'banned',
                                                })
                                            }
                                        >
                                            <Ban className="mr-1.5 size-4" />
                                            Ban
                                        </Button>
                                    )}
                                </>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* Account, Billing & Referrals */}
                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-base">
                                Account &amp; Security
                            </CardTitle>
                            <CardDescription>
                                Contact details, verification, and account
                                timestamps
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-5 text-sm sm:grid-cols-2">
                                <div>
                                    <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                        <Mail className="size-3.5" />
                                        Email
                                    </dt>
                                    <dd className="mt-0.5 font-medium break-all">
                                        {user.email}
                                    </dd>
                                    <dd className="text-xs text-muted-foreground">
                                        {user.email_verified_at ? (
                                            <span className="inline-flex items-center gap-1 text-emerald-600 dark:text-emerald-400">
                                                <CheckCircle2 className="size-3" />
                                                Verified{' '}
                                                {formatDateTime(
                                                    user.email_verified_at,
                                                )}
                                            </span>
                                        ) : (
                                            'Not verified'
                                        )}
                                    </dd>
                                </div>

                                <div>
                                    <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                        <Phone className="size-3.5" />
                                        Phone
                                    </dt>
                                    <dd className="mt-0.5 font-medium">
                                        {user.phone ?? '—'}
                                    </dd>
                                    {user.phone && (
                                        <dd className="text-xs text-muted-foreground">
                                            {user.phone_verified_at
                                                ? `Verified ${formatDateTime(user.phone_verified_at)}`
                                                : 'Not verified'}
                                        </dd>
                                    )}
                                </div>

                                <div>
                                    <dt className="text-xs text-muted-foreground">
                                        Country
                                    </dt>
                                    <dd className="mt-0.5 font-medium">
                                        {user.country ?? '—'}
                                    </dd>
                                </div>

                                <div>
                                    <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                        <ShieldCheck className="size-3.5" />
                                        Two-Factor Auth
                                    </dt>
                                    <dd className="mt-1">
                                        <Badge
                                            variant={
                                                user.two_factor_enabled
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                        >
                                            {user.two_factor_enabled
                                                ? 'Enabled'
                                                : 'Disabled'}
                                        </Badge>
                                    </dd>
                                </div>

                                <div>
                                    <dt className="text-xs text-muted-foreground">
                                        Joined
                                    </dt>
                                    <dd className="mt-0.5">
                                        {formatDateTime(user.created_at)}
                                    </dd>
                                </div>

                                <div>
                                    <dt className="text-xs text-muted-foreground">
                                        Last Active
                                    </dt>
                                    <dd className="mt-0.5">
                                        {formatDateTime(user.last_active_at)}
                                    </dd>
                                </div>
                            </dl>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <CreditCard className="size-4" />
                                Billing &amp; Referrals
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            <div>
                                <p className="mb-1 text-xs text-muted-foreground">
                                    Stripe Customer ID
                                </p>
                                <CopyableCode value={user.stripe_id} />
                            </div>

                            <div>
                                <p className="mb-1.5 text-xs text-muted-foreground">
                                    Subscriptions
                                </p>
                                {user.subscriptions.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">
                                        No active or past subscription records
                                    </p>
                                ) : (
                                    <div className="space-y-2">
                                        {user.subscriptions.map((sub) => (
                                            <div
                                                key={sub.id}
                                                className="rounded-lg border p-2.5 text-xs"
                                            >
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="font-medium capitalize">
                                                        {sub.role} ·{' '}
                                                        {sub.plan_key.replaceAll(
                                                            '_',
                                                            ' ',
                                                        )}
                                                    </span>
                                                    <Badge
                                                        variant="outline"
                                                        className="capitalize"
                                                    >
                                                        {sub.stripe_status.replaceAll(
                                                            '_',
                                                            ' ',
                                                        )}
                                                    </Badge>
                                                </div>
                                                {sub.synced_at && (
                                                    <p className="mt-1 text-muted-foreground">
                                                        Synced{' '}
                                                        {formatDateTime(
                                                            sub.synced_at,
                                                        )}
                                                    </p>
                                                )}
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>

                            <div className="border-t pt-3">
                                <p className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                    <Users className="size-3.5" />
                                    Referrals
                                </p>
                                <dl className="mt-2 space-y-1.5 text-xs">
                                    <div className="flex items-center justify-between gap-2">
                                        <dt className="text-muted-foreground">
                                            Code
                                        </dt>
                                        <dd>
                                            <CopyableCode
                                                value={user.referral_code}
                                            />
                                        </dd>
                                    </div>
                                    <div className="flex justify-between">
                                        <dt className="text-muted-foreground">
                                            Users referred
                                        </dt>
                                        <dd className="font-medium">
                                            {user.referrals.made_count}
                                        </dd>
                                    </div>
                                    <div className="flex justify-between gap-2">
                                        <dt className="text-muted-foreground">
                                            Referred by
                                        </dt>
                                        <dd className="truncate text-right">
                                            {user.referrals.referred_by ? (
                                                <Link
                                                    href={route(
                                                        'admin.users.show',
                                                        {
                                                            user: user.referrals
                                                                .referred_by.id,
                                                        },
                                                    )}
                                                    className="text-primary hover:underline"
                                                >
                                                    {
                                                        user.referrals
                                                            .referred_by.name
                                                    }
                                                </Link>
                                            ) : (
                                                '—'
                                            )}
                                        </dd>
                                    </div>
                                </dl>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Brand Section */}
                {brand && <UserBrandSection brand={brand} />}

                {/* Creator Section */}
                {creator && (
                    <UserCreatorSection userId={user.id} creator={creator} />
                )}
            </div>

            <UserStatusConfirmDialog
                pending={pendingStatus}
                processing={busyAction !== null}
                onClose={() => setPendingStatus(null)}
                onConfirm={() => {
                    if (pendingStatus) {
                        submitStatus(pendingStatus.status);
                    }
                }}
            />
        </>
    );
}

AdminUserShow.layout = (page: React.ReactNode) => (
    <AdminLayout
        breadcrumbs={[
            { title: 'Admin Dashboard', href: '/admin' },
            { title: 'Users', href: '/admin/users' },
            { title: 'User Details', href: '#' },
        ]}
    >
        {page}
    </AdminLayout>
);
