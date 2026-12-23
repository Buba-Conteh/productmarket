<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\EscrowTransaction;
use App\Models\Payout;
use App\Models\ProductFunding;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates platform earnings (commissions paid/owed, collected subscription
 * revenue, referral bonus costs, net earnings, monthly series, and the payout
 * fee ledger) for the admin Platform Earnings dashboard.
 */
final readonly class PlatformEarningsService
{
    /** @var list<string> */
    public const array STATUS_FILTERS = ['all', 'paid', 'owed'];

    /** @var list<string> */
    public const array RANGE_FILTERS = ['all', '30d', '90d', 'ytd'];

    /** @var list<string> */
    private const array OWED_STATUSES = ['pending', 'processing', 'failed'];

    public function __construct(
        private StripePlatformAccountService $stripeAccount,
    ) {}

    /**
     * Build the full payload for the Platform Earnings page.
     *
     * @param  array{status?: mixed, range?: mixed, search?: mixed}  $rawFilters
     * @return array{
     *     summary: array<string, float|int|bool>,
     *     earnings_by_month: list<array{month_key: string, month: string, commission: float, subscriptions: float, total: float}>,
     *     ledger: LengthAwarePaginator,
     *     stripe_balance: array<string, mixed>,
     *     stripe_subscriptions: array{available: bool, fetched_at: ?string, truncated: bool, error: ?string},
     *     filters: array{status: string, range: string, search: string},
     * }
     */
    public function dashboard(array $rawFilters = []): array
    {
        $filters = $this->normalizeFilters($rawFilters);
        $subscriptionRevenue = $this->stripeAccount->subscriptionRevenue();
        $stripeFees = $this->stripeAccount->stripeFees();
        $stripeBalance = $this->stripeAccount->balance();

        return [
            'summary' => $this->summary($subscriptionRevenue, $stripeFees),
            'earnings_by_month' => $this->earningsByMonth($subscriptionRevenue),
            'ledger' => $this->ledger($filters),
            'stripe_balance' => $this->withHeldFunds($stripeBalance),
            'stripe_subscriptions' => [
                'available' => $subscriptionRevenue['available'],
                'fetched_at' => $subscriptionRevenue['fetched_at'],
                'truncated' => $subscriptionRevenue['truncated'],
                'error' => $subscriptionRevenue['error'],
            ],
            'filters' => $filters,
        ];
    }

    /**
     * Compute headline financial totals.
     *
     * Net earnings take off referral bonuses paid and the Stripe fees the
     * platform paid. When Stripe fees can't be loaded, net is shown before
     * Stripe fees and stripe_fees_available says so.
     *
     * @param  array{available: bool, total_collected: float, invoice_count: int}  $subscriptionRevenue
     * @param  array{available: bool, total: float, truncated?: bool}  $stripeFees
     * @return array{
     *     total_earned: float,
     *     commission_paid: float,
     *     commission_owed: float,
     *     commission_total: float,
     *     subscription_revenue: float,
     *     subscription_invoice_count: int,
     *     subscriptions_available: bool,
     *     referral_bonuses_paid: float,
     *     referral_bonuses_pending: float,
     *     stripe_fees: float,
     *     stripe_fees_available: bool,
     *     stripe_fees_truncated: bool,
     *     net_earnings: float,
     * }
     */
    public function summary(array $subscriptionRevenue, array $stripeFees = ['available' => false, 'total' => 0.0]): array
    {
        $commissionPaid = round((float) Payout::query()
            ->where('status', 'paid')
            ->sum('platform_fee'), 2);

        $commissionOwed = round((float) Payout::query()
            ->whereIn('status', self::OWED_STATUSES)
            ->where('platform_fee', '>', 0)
            ->sum('platform_fee'), 2);

        $referralBonusesPaid = round((float) Payout::query()
            ->where('payout_type', 'referral_bonus')
            ->where('status', 'paid')
            ->sum('gross_amount'), 2);

        $referralBonusesPending = round((float) Payout::query()
            ->where('payout_type', 'referral_bonus')
            ->whereIn('status', self::OWED_STATUSES)
            ->sum('gross_amount'), 2);

        $subscriptionsCollected = round((float) $subscriptionRevenue['total_collected'], 2);
        $totalEarned = round($commissionPaid + $subscriptionsCollected, 2);
        $stripeFeesTotal = round((float) $stripeFees['total'], 2);
        $netEarnings = round($totalEarned - $referralBonusesPaid - $stripeFeesTotal, 2);

        return [
            'total_earned' => $totalEarned,
            'commission_paid' => $commissionPaid,
            'commission_owed' => $commissionOwed,
            'commission_total' => round($commissionPaid + $commissionOwed, 2),
            'subscription_revenue' => $subscriptionsCollected,
            'subscription_invoice_count' => (int) $subscriptionRevenue['invoice_count'],
            'subscriptions_available' => (bool) $subscriptionRevenue['available'],
            'referral_bonuses_paid' => $referralBonusesPaid,
            'referral_bonuses_pending' => $referralBonusesPending,
            'stripe_fees' => $stripeFeesTotal,
            'stripe_fees_available' => (bool) $stripeFees['available'],
            'stripe_fees_truncated' => (bool) ($stripeFees['truncated'] ?? false),
            'net_earnings' => $netEarnings,
        ];
    }

    /**
     * Add to the Stripe balance how much of it belongs to others: campaign
     * escrow and product funding not yet paid out or refunded (owed creator
     * payouts included, since escrow is released only when a payout is paid).
     * Referral bonuses owed but not yet sent are the platform's own money
     * already promised, so they come off its share too. What is left is an
     * estimate of the platform's own money. Placeholder deposits from escrow
     * stub mode hold no real money and are left out.
     *
     * Every deposit counts whatever its status, like EscrowService's
     * unspentAmount(): a cancelled campaign's deposit is marked "refunded" but
     * still holds what it owes creators. Each row counts only its own positive
     * remainder, so an over-released deposit can't offset another's.
     *
     * @param  array<string, mixed>  $balance
     * @return array<string, mixed>
     */
    public function withHeldFunds(array $balance): array
    {
        $escrowRemaining = 'total_held - total_released - total_refunded';
        $escrowHeld = round((float) EscrowTransaction::query()
            ->where(fn (Builder $query) => $query
                ->whereNull('stripe_payment_intent_id')
                ->orWhere('stripe_payment_intent_id', 'not like', 'pending%'))
            ->sum(DB::raw(self::positivePart($escrowRemaining))), 2);

        $fundingRemaining = 'total_funded - total_released - total_refunded';
        $productFundingHeld = round((float) ProductFunding::query()
            ->where('is_stub', false)
            ->sum(DB::raw(self::positivePart($fundingRemaining))), 2);

        $referralBonusesOwed = round((float) Payout::query()
            ->where('payout_type', 'referral_bonus')
            ->whereIn('status', self::OWED_STATUSES)
            ->sum('net_amount'), 2);

        $heldForOthers = round($escrowHeld + $productFundingHeld, 2);
        $total = round((float) ($balance['usd_available'] ?? 0) + (float) ($balance['usd_pending'] ?? 0), 2);

        return [
            ...$balance,
            'escrow_held' => $escrowHeld,
            'product_funding_held' => $productFundingHeld,
            'held_for_others' => $heldForOthers,
            'referral_bonuses_owed' => $referralBonusesOwed,
            'platform_share' => round($total - $heldForOthers - $referralBonusesOwed, 2),
        ];
    }

    /** SQL for a row's amount when positive, otherwise 0. */
    private static function positivePart(string $expression): string
    {
        return "CASE WHEN {$expression} > 0 THEN {$expression} ELSE 0 END";
    }

    /**
     * Monthly commission and subscription revenue series for the last N months.
     *
     * @param  array{by_month: array<string, float>}  $subscriptionRevenue
     * @return list<array{month_key: string, month: string, commission: float, subscriptions: float, total: float}>
     */
    public function earningsByMonth(array $subscriptionRevenue, int $months = 12): array
    {
        $startMonth = CarbonImmutable::now()->startOfMonth()->subMonths($months - 1);
        $monthExpr = self::yearMonthExpression('paid_at');

        $commissionByMonth = DB::table('payouts')
            ->where('status', 'paid')
            ->where('platform_fee', '>', 0)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $startMonth)
            ->selectRaw("{$monthExpr} as month_key, SUM(platform_fee) as commission")
            ->groupByRaw($monthExpr)
            ->pluck('commission', 'month_key')
            ->map(fn ($value): float => round((float) $value, 2))
            ->all();

        $subscriptionsByMonth = $subscriptionRevenue['by_month'];
        $series = [];

        for ($i = 0; $i < $months; $i++) {
            $cursor = $startMonth->addMonths($i);
            $monthKey = $cursor->format('Y-m');
            $commission = (float) ($commissionByMonth[$monthKey] ?? 0.0);
            $subscriptions = round((float) ($subscriptionsByMonth[$monthKey] ?? 0.0), 2);

            $series[] = [
                'month_key' => $monthKey,
                'month' => $cursor->format('M Y'),
                'commission' => $commission,
                'subscriptions' => $subscriptions,
                'total' => round($commission + $subscriptions, 2),
            ];
        }

        return $series;
    }

    /**
     * Filterable, paginated ledger of every payout carrying a platform fee.
     *
     * @param  array{status: string, range: string, search: string}  $filters
     */
    public function ledger(array $filters): LengthAwarePaginator
    {
        $cutoff = $this->rangeCutoff($filters['range']);

        return Payout::query()
            ->with([
                'campaign:id,title,type',
                'creator:id,user_id,display_name',
                'creator.user:id,email',
            ])
            ->where('platform_fee', '>', 0)
            ->when($filters['status'] === 'paid', fn (Builder $query) => $query->where('status', 'paid'))
            ->when($filters['status'] === 'owed', fn (Builder $query) => $query->whereIn('status', self::OWED_STATUSES))
            ->when($cutoff !== null, function (Builder $query) use ($cutoff): void {
                $query->where(function (Builder $inner) use ($cutoff): void {
                    $inner->where(function (Builder $paid) use ($cutoff): void {
                        $paid->whereNotNull('paid_at')->where('paid_at', '>=', $cutoff);
                    })->orWhere(function (Builder $unpaid) use ($cutoff): void {
                        $unpaid->whereNull('paid_at')->where('created_at', '>=', $cutoff);
                    });
                });
            })
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $needle = '%'.mb_strtolower($filters['search']).'%';

                $query->where(function (Builder $search) use ($needle): void {
                    $search->whereHas('campaign', function (Builder $campaign) use ($needle): void {
                        $campaign->whereRaw('LOWER(title) LIKE ?', [$needle]);
                    })->orWhereHas('creator', function (Builder $creator) use ($needle): void {
                        $creator->whereRaw('LOWER(display_name) LIKE ?', [$needle])
                            ->orWhereHas('user', function (Builder $user) use ($needle): void {
                                $user->whereRaw('LOWER(email) LIKE ?', [$needle]);
                            });
                    });
                });
            })
            ->orderByRaw('COALESCE(paid_at, created_at) DESC')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Payout $payout): array => [
                'id' => $payout->id,
                'campaign_id' => $payout->campaign_id,
                'campaign_title' => $payout->campaign?->title ?? '—',
                'campaign_type' => $payout->campaign?->type,
                'creator_name' => $payout->creator?->display_name ?? '—',
                'creator_email' => $payout->creator?->user?->email,
                'payout_type' => $payout->payout_type,
                'gross_amount' => (string) $payout->gross_amount,
                'platform_fee' => (string) $payout->platform_fee,
                'status' => $payout->status,
                'date' => ($payout->paid_at ?? $payout->created_at)->toISOString(),
                'is_paid' => $payout->status === 'paid',
            ]);
    }

    /** Clear cached Stripe figures so the next render reloads live values. */
    public function refreshStripeData(): void
    {
        $this->stripeAccount->clearCache();
    }

    /**
     * Driver-safe SQL expression that formats a timestamp column as `YYYY-MM`.
     */
    public static function yearMonthExpression(string $column): string
    {
        return match (DB::getDriverName()) {
            'sqlite' => "strftime('%Y-%m', {$column})",
            'mysql', 'mariadb' => "DATE_FORMAT({$column}, '%Y-%m')",
            default => "TO_CHAR({$column}, 'YYYY-MM')",
        };
    }

    /**
     * @param  array{status?: mixed, range?: mixed, search?: mixed}  $rawFilters
     * @return array{status: string, range: string, search: string}
     */
    private function normalizeFilters(array $rawFilters): array
    {
        $status = is_string($rawFilters['status'] ?? null) && in_array($rawFilters['status'], self::STATUS_FILTERS, true)
            ? $rawFilters['status']
            : 'all';

        $range = is_string($rawFilters['range'] ?? null) && in_array($rawFilters['range'], self::RANGE_FILTERS, true)
            ? $rawFilters['range']
            : 'all';

        $search = is_string($rawFilters['search'] ?? null)
            ? trim($rawFilters['search'])
            : '';

        return [
            'status' => $status,
            'range' => $range,
            'search' => mb_substr($search, 0, 100),
        ];
    }

    private function rangeCutoff(string $range): ?CarbonImmutable
    {
        return match ($range) {
            '30d' => CarbonImmutable::now()->subDays(30),
            '90d' => CarbonImmutable::now()->subDays(90),
            'ytd' => CarbonImmutable::now()->startOfYear(),
            default => null,
        };
    }
}
