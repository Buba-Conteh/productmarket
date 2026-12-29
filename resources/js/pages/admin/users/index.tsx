import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Ban,
    Building2,
    CheckCircle2,
    Clock,
    Eye,
    MailCheck,
    MoreHorizontal,
    Search,
    Shield,
    UserCheck,
    UserX,
    X,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { UserStatusConfirmDialog } from '@/components/admin/user-status-confirm-dialog';
import type { PendingStatusChange } from '@/components/admin/user-status-confirm-dialog';
import Heading from '@/components/heading';
import { FlashAlert } from '@/components/shared/flash-alert';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AdminLayout from '@/layouts/admin-layout';

interface Role {
    name: string;
}

interface UserProfileSummary {
    brand_name: string | null;
    is_agency: boolean;
    creator_name: string | null;
    onboarding_completed_at: string | null;
    stripe_connect_status: string | null;
    campaigns_count: number;
    entries_count: number;
    social_accounts_count: number;
}

interface UserSubscriptionSummary {
    role: string;
    plan_key: string;
    stripe_status: string;
}

interface AdminUserRow {
    id: string;
    name: string;
    email: string;
    phone: string | null;
    avatar_url: string | null;
    status: 'active' | 'suspended' | 'banned';
    email_verified_at: string | null;
    phone_verified_at: string | null;
    last_active_at: string | null;
    created_at: string;
    roles: Role[];
    profile: UserProfileSummary;
    subscription: UserSubscriptionSummary | null;
}

interface Paginator {
    data: AdminUserRow[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number;
    to: number;
    links: { url: string | null; label: string; active: boolean }[];
}

interface Filters {
    search?: string;
    role?: string;
    status?: string;
    onboarding?: string;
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

const CONNECT_STATUS_LABEL: Record<
    string,
    { label: string; className: string }
> = {
    active: {
        label: 'Payouts active',
        className: 'text-green-600 dark:text-green-400',
    },
    pending: {
        label: 'Payouts pending',
        className: 'text-amber-600 dark:text-amber-400',
    },
    restricted: {
        label: 'Payouts restricted',
        className: 'text-destructive',
    },
    not_connected: {
        label: 'No Stripe Connect',
        className: 'text-muted-foreground',
    },
};

function initials(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}

function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }

    return new Date(iso).toLocaleDateString();
}

export default function AdminUsersIndex({
    users,
    filters,
}: {
    users: Paginator;
    filters: Filters;
}) {
    const searchRef = useRef<HTMLInputElement>(null);
    const { auth } = usePage().props;
    const currentUserId = String(auth.user.id);
    const [pendingStatus, setPendingStatus] =
        useState<PendingStatusChange | null>(null);
    const [processingStatus, setProcessingStatus] = useState(false);

    const hasActiveFilters = Boolean(
        filters.search || filters.role || filters.status || filters.onboarding,
    );

    function applyFilter(key: string, value: string) {
        router.get(
            route('admin.users.index'),
            { ...filters, [key]: value || undefined },
            { preserveScroll: true, replace: true },
        );
    }

    function clearFilters() {
        if (searchRef.current) {
            searchRef.current.value = '';
        }

        router.get(
            route('admin.users.index'),
            {},
            { preserveScroll: true, replace: true },
        );
    }

    function handleSearch(e: React.FormEvent) {
        e.preventDefault();
        applyFilter('search', searchRef.current?.value ?? '');
    }

    function updateStatus(userId: string, status: string) {
        router.patch(
            route('admin.users.update-status', { user: userId }),
            { status },
            {
                preserveScroll: true,
                onStart: () => setProcessingStatus(true),
                onFinish: () => {
                    setProcessingStatus(false);
                    setPendingStatus(null);
                },
            },
        );
    }

    function verifyEmail(userId: string) {
        router.post(
            route('admin.users.verify-email', { user: userId }),
            {},
            { preserveScroll: true },
        );
    }

    return (
        <>
            <Head title="Users — Admin" />

            <div className="space-y-6 p-6">
                <FlashAlert className="space-y-2" />

                <Heading
                    title="User Management"
                    description={`${users.total.toLocaleString()} registered accounts — click any brand or creator to inspect full profile, billing, and activity details`}
                />

                {/* Filters */}
                <div className="flex flex-wrap items-center gap-3">
                    <form
                        onSubmit={handleSearch}
                        className="flex w-full items-center gap-2 sm:w-auto"
                    >
                        <div className="relative flex-1 sm:flex-initial">
                            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                ref={searchRef}
                                defaultValue={filters.search ?? ''}
                                placeholder="Search name, email, company, phone…"
                                className="w-full pl-9 sm:w-72"
                            />
                        </div>
                        <Button type="submit" variant="secondary" size="sm">
                            Search
                        </Button>
                    </form>

                    <Select
                        value={filters.role ?? 'all'}
                        onValueChange={(v) =>
                            applyFilter('role', v === 'all' ? '' : v)
                        }
                    >
                        <SelectTrigger className="w-36">
                            <SelectValue placeholder="Role" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All roles</SelectItem>
                            <SelectItem value="brand">Brand</SelectItem>
                            <SelectItem value="creator">Creator</SelectItem>
                            <SelectItem value="admin">Admin</SelectItem>
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.status ?? 'all'}
                        onValueChange={(v) =>
                            applyFilter('status', v === 'all' ? '' : v)
                        }
                    >
                        <SelectTrigger className="w-36">
                            <SelectValue placeholder="Status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All statuses</SelectItem>
                            <SelectItem value="active">Active</SelectItem>
                            <SelectItem value="suspended">Suspended</SelectItem>
                            <SelectItem value="banned">Banned</SelectItem>
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.onboarding ?? 'all'}
                        onValueChange={(v) =>
                            applyFilter('onboarding', v === 'all' ? '' : v)
                        }
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="Onboarding" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All onboarding</SelectItem>
                            <SelectItem value="completed">Onboarded</SelectItem>
                            <SelectItem value="incomplete">
                                Incomplete
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    {hasActiveFilters && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={clearFilters}
                            className="text-muted-foreground"
                        >
                            <X className="mr-1 size-4" />
                            Clear
                        </Button>
                    )}
                </div>

                {/* Table */}
                <div className="overflow-x-auto rounded-xl border border-border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Account</TableHead>
                                <TableHead>Role</TableHead>
                                <TableHead>Onboarding &amp; Verified</TableHead>
                                <TableHead>Plan &amp; Payouts</TableHead>
                                <TableHead>Activity</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead>Joined</TableHead>
                                <TableHead className="w-24 text-right">
                                    Actions
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {users.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={8}
                                        className="py-10 text-center text-muted-foreground"
                                    >
                                        No users found.
                                    </TableCell>
                                </TableRow>
                            )}
                            {users.data.map((user) => {
                                const isSelf = user.id === currentUserId;
                                const statusMeta =
                                    STATUS_BADGE[user.status] ??
                                    STATUS_BADGE.active;
                                const roleNames = user.roles.map((r) => r.name);
                                const isBrand = roleNames.includes('brand');
                                const isCreator = roleNames.includes('creator');
                                const isAdmin = roleNames.includes('admin');
                                const profileLabel =
                                    user.profile.brand_name ??
                                    user.profile.creator_name;
                                const connectMeta = user.profile
                                    .stripe_connect_status
                                    ? CONNECT_STATUS_LABEL[
                                          user.profile.stripe_connect_status
                                      ]
                                    : null;

                                return (
                                    <TableRow key={user.id}>
                                        <TableCell>
                                            <Link
                                                href={route(
                                                    'admin.users.show',
                                                    {
                                                        user: user.id,
                                                    },
                                                )}
                                                className="group flex items-center gap-3"
                                            >
                                                <Avatar className="size-9 shrink-0">
                                                    <AvatarImage
                                                        src={
                                                            user.avatar_url ??
                                                            undefined
                                                        }
                                                        alt={user.name}
                                                    />
                                                    <AvatarFallback className="text-xs">
                                                        {initials(user.name)}
                                                    </AvatarFallback>
                                                </Avatar>
                                                <div className="min-w-0">
                                                    <div className="flex items-center gap-1.5">
                                                        <p className="truncate font-medium group-hover:underline">
                                                            {user.name}
                                                        </p>
                                                        {user.profile
                                                            .is_agency && (
                                                            <Badge
                                                                variant="outline"
                                                                className="h-4 px-1.5 text-[10px]"
                                                            >
                                                                <Building2 className="mr-0.5 size-2.5" />
                                                                Agency
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    {profileLabel &&
                                                        profileLabel !==
                                                            user.name && (
                                                            <p className="truncate text-xs font-medium text-foreground/80">
                                                                {profileLabel}
                                                            </p>
                                                        )}
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {user.email}
                                                        {user.phone
                                                            ? ` · ${user.phone}`
                                                            : ''}
                                                    </p>
                                                </div>
                                            </Link>
                                        </TableCell>

                                        <TableCell>
                                            <div className="flex flex-wrap gap-1">
                                                {user.roles.length === 0 ? (
                                                    <span className="text-xs text-muted-foreground">
                                                        No role
                                                    </span>
                                                ) : (
                                                    user.roles.map((role) => (
                                                        <span
                                                            key={role.name}
                                                            className={`inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs font-medium capitalize ${ROLE_BADGE[role.name] ?? ''}`}
                                                        >
                                                            {role.name ===
                                                                'admin' && (
                                                                <Shield className="size-3" />
                                                            )}
                                                            {role.name}
                                                        </span>
                                                    ))
                                                )}
                                            </div>
                                        </TableCell>

                                        <TableCell>
                                            <div className="space-y-1 text-xs">
                                                {!isAdmin && (
                                                    <div className="flex items-center gap-1">
                                                        {user.profile
                                                            .onboarding_completed_at ? (
                                                            <>
                                                                <CheckCircle2 className="size-3.5 text-green-600 dark:text-green-400" />
                                                                <span>
                                                                    Onboarded
                                                                </span>
                                                            </>
                                                        ) : (
                                                            <>
                                                                <Clock className="size-3.5 text-amber-500" />
                                                                <span className="text-muted-foreground">
                                                                    Incomplete
                                                                </span>
                                                            </>
                                                        )}
                                                    </div>
                                                )}
                                                <div className="flex items-center gap-2 text-muted-foreground">
                                                    <span
                                                        className={
                                                            user.email_verified_at
                                                                ? 'text-green-600 dark:text-green-400'
                                                                : ''
                                                        }
                                                    >
                                                        Email:{' '}
                                                        {user.email_verified_at
                                                            ? 'Yes'
                                                            : 'No'}
                                                    </span>
                                                    {user.phone && (
                                                        <span
                                                            className={
                                                                user.phone_verified_at
                                                                    ? 'text-green-600 dark:text-green-400'
                                                                    : ''
                                                            }
                                                        >
                                                            Phone:{' '}
                                                            {user.phone_verified_at
                                                                ? 'Yes'
                                                                : 'No'}
                                                        </span>
                                                    )}
                                                </div>
                                            </div>
                                        </TableCell>

                                        <TableCell>
                                            <div className="space-y-1 text-xs">
                                                {user.subscription ? (
                                                    <div className="flex items-center gap-1.5">
                                                        <Badge
                                                            variant="outline"
                                                            className="capitalize"
                                                        >
                                                            {user.subscription.plan_key.replaceAll(
                                                                '_',
                                                                ' ',
                                                            )}
                                                        </Badge>
                                                        <span className="text-muted-foreground capitalize">
                                                            {user.subscription.stripe_status.replaceAll(
                                                                '_',
                                                                ' ',
                                                            )}
                                                        </span>
                                                    </div>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        Free / none
                                                    </span>
                                                )}
                                                {connectMeta && (
                                                    <p
                                                        className={
                                                            connectMeta.className
                                                        }
                                                    >
                                                        {connectMeta.label}
                                                    </p>
                                                )}
                                            </div>
                                        </TableCell>

                                        <TableCell>
                                            <div className="space-y-0.5 text-xs">
                                                {isBrand && (
                                                    <p>
                                                        {
                                                            user.profile
                                                                .campaigns_count
                                                        }{' '}
                                                        {user.profile
                                                            .campaigns_count ===
                                                        1
                                                            ? 'campaign'
                                                            : 'campaigns'}
                                                    </p>
                                                )}
                                                {isCreator && (
                                                    <p>
                                                        {
                                                            user.profile
                                                                .entries_count
                                                        }{' '}
                                                        {user.profile
                                                            .entries_count === 1
                                                            ? 'entry'
                                                            : 'entries'}{' '}
                                                        ·{' '}
                                                        {
                                                            user.profile
                                                                .social_accounts_count
                                                        }{' '}
                                                        {user.profile
                                                            .social_accounts_count ===
                                                        1
                                                            ? 'social'
                                                            : 'socials'}
                                                    </p>
                                                )}
                                                {!isBrand && !isCreator && (
                                                    <p className="text-muted-foreground">
                                                        —
                                                    </p>
                                                )}
                                                {user.last_active_at && (
                                                    <p className="text-muted-foreground">
                                                        Active{' '}
                                                        {formatDate(
                                                            user.last_active_at,
                                                        )}
                                                    </p>
                                                )}
                                            </div>
                                        </TableCell>

                                        <TableCell>
                                            <Badge variant={statusMeta.variant}>
                                                {statusMeta.label}
                                            </Badge>
                                        </TableCell>

                                        <TableCell className="text-sm text-muted-foreground">
                                            {formatDate(user.created_at)}
                                        </TableCell>

                                        <TableCell className="text-right">
                                            <div className="flex items-center justify-end gap-1">
                                                <Button
                                                    asChild
                                                    variant="ghost"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={route(
                                                            'admin.users.show',
                                                            { user: user.id },
                                                        )}
                                                    >
                                                        <Eye className="mr-1 size-3.5" />
                                                        View
                                                    </Link>
                                                </Button>

                                                {!isSelf && (
                                                    <DropdownMenu>
                                                        <DropdownMenuTrigger
                                                            asChild
                                                        >
                                                            <Button
                                                                variant="ghost"
                                                                size="icon"
                                                                className="size-8"
                                                                aria-label="More actions"
                                                            >
                                                                <MoreHorizontal className="size-4" />
                                                            </Button>
                                                        </DropdownMenuTrigger>
                                                        <DropdownMenuContent align="end">
                                                            {!user.email_verified_at && (
                                                                <>
                                                                    <DropdownMenuItem
                                                                        onClick={() =>
                                                                            verifyEmail(
                                                                                user.id,
                                                                            )
                                                                        }
                                                                    >
                                                                        <MailCheck className="mr-2 size-4 text-blue-500" />
                                                                        Verify
                                                                        email
                                                                    </DropdownMenuItem>
                                                                    <DropdownMenuSeparator />
                                                                </>
                                                            )}
                                                            <DropdownMenuItem
                                                                onClick={() =>
                                                                    updateStatus(
                                                                        user.id,
                                                                        'active',
                                                                    )
                                                                }
                                                                disabled={
                                                                    user.status ===
                                                                    'active'
                                                                }
                                                            >
                                                                <UserCheck className="mr-2 size-4 text-green-500" />
                                                                Activate
                                                            </DropdownMenuItem>
                                                            <DropdownMenuItem
                                                                onClick={() =>
                                                                    setPendingStatus(
                                                                        {
                                                                            userId: user.id,
                                                                            userName:
                                                                                user.name,
                                                                            status: 'suspended',
                                                                        },
                                                                    )
                                                                }
                                                                disabled={
                                                                    user.status ===
                                                                    'suspended'
                                                                }
                                                            >
                                                                <UserX className="mr-2 size-4 text-yellow-500" />
                                                                Suspend
                                                            </DropdownMenuItem>
                                                            <DropdownMenuItem
                                                                onClick={() =>
                                                                    setPendingStatus(
                                                                        {
                                                                            userId: user.id,
                                                                            userName:
                                                                                user.name,
                                                                            status: 'banned',
                                                                        },
                                                                    )
                                                                }
                                                                disabled={
                                                                    user.status ===
                                                                    'banned'
                                                                }
                                                                className="text-destructive focus:text-destructive"
                                                            >
                                                                <Ban className="mr-2 size-4" />
                                                                Ban
                                                            </DropdownMenuItem>
                                                        </DropdownMenuContent>
                                                    </DropdownMenu>
                                                )}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                </div>

                {/* Pagination */}
                {users.last_page > 1 && (
                    <div className="flex flex-col gap-3 text-sm text-muted-foreground sm:flex-row sm:items-center sm:justify-between">
                        <span>
                            Showing {users.from}–{users.to} of {users.total}
                        </span>
                        <div className="flex flex-wrap gap-1">
                            {users.links.map((link, i) => (
                                <Button
                                    key={i}
                                    variant={link.active ? 'default' : 'ghost'}
                                    size="sm"
                                    disabled={!link.url}
                                    onClick={() =>
                                        link.url && router.visit(link.url)
                                    }
                                    dangerouslySetInnerHTML={{
                                        __html: link.label,
                                    }}
                                />
                            ))}
                        </div>
                    </div>
                )}
            </div>

            <UserStatusConfirmDialog
                pending={pendingStatus}
                processing={processingStatus}
                onClose={() => setPendingStatus(null)}
                onConfirm={() => {
                    if (pendingStatus) {
                        updateStatus(
                            pendingStatus.userId,
                            pendingStatus.status,
                        );
                    }
                }}
            />
        </>
    );
}

AdminUsersIndex.layout = (page: React.ReactNode) => (
    <AdminLayout
        breadcrumbs={[
            { title: 'Admin Dashboard', href: '/admin' },
            { title: 'Users', href: '/admin/users' },
        ]}
    >
        {page}
    </AdminLayout>
);
