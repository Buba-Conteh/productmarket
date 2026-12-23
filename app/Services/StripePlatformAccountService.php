<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;
use Stripe\Invoice;
use Stripe\StripeClient;

/**
 * Reads platform-level Stripe figures (live balance and collected subscription
 * invoices) with short-lived caching and graceful fallback when Stripe is
 * unconfigured or unreachable.
 */
final readonly class StripePlatformAccountService
{
    private const string BALANCE_CACHE_KEY = 'admin:platform_earnings:stripe_balance';

    private const string SUBSCRIPTIONS_CACHE_KEY = 'admin:platform_earnings:stripe_subscriptions';

    private const int CACHE_TTL_SECONDS = 300;

    private const string FEES_CACHE_KEY = 'admin:platform_earnings:stripe_fees';

    private const int MAX_INVOICES = 2000;

    private const int MAX_BALANCE_TRANSACTIONS = 5000;

    /**
     * Balance transaction types that are themselves a Stripe charge to the
     * platform (Connect account fees, payout fees, billing fees…). Their cost
     * is the amount; every other type carries its cost in `fee`.
     *
     * @var list<string>
     */
    private const array FEE_TYPES = ['stripe_fee', 'stripe_fx_fee', 'tax_fee'];

    /** @var list<string> */
    private const array ZERO_DECIMAL_CURRENCIES = [
        'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga',
        'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf',
    ];

    /**
     * Fetch the live available and pending balance of the platform Stripe account.
     *
     * @return array{
     *     available: bool,
     *     usd_available: float,
     *     usd_pending: float,
     *     balances: list<array{currency: string, available: float, pending: float}>,
     *     fetched_at: ?string,
     *     error: ?string,
     * }
     */
    public function balance(): array
    {
        return Cache::remember(self::BALANCE_CACHE_KEY, self::CACHE_TTL_SECONDS, function (): array {
            $stripe = $this->client();

            if ($stripe === null) {
                return $this->emptyBalance('Stripe secret key is not configured.');
            }

            try {
                $balance = $stripe->balance->retrieve();
            } catch (ApiErrorException $e) {
                Log::warning('Failed to retrieve platform Stripe balance', [
                    'error' => $e->getMessage(),
                ]);

                return $this->emptyBalance('Could not reach Stripe to load live balance.');
            } catch (\Throwable $e) {
                Log::warning('Unexpected error retrieving platform Stripe balance', [
                    'error' => $e->getMessage(),
                ]);

                return $this->emptyBalance('Could not load live Stripe balance.');
            }

            /** @var array<string, array{available: int, pending: int}> $grouped */
            $grouped = [];

            foreach ($balance->available ?? [] as $entry) {
                $currency = strtolower((string) ($entry->currency ?? 'usd'));
                $grouped[$currency] ??= ['available' => 0, 'pending' => 0];
                $grouped[$currency]['available'] += (int) ($entry->amount ?? 0);
            }

            foreach ($balance->pending ?? [] as $entry) {
                $currency = strtolower((string) ($entry->currency ?? 'usd'));
                $grouped[$currency] ??= ['available' => 0, 'pending' => 0];
                $grouped[$currency]['pending'] += (int) ($entry->amount ?? 0);
            }

            $balances = [];
            foreach ($grouped as $currency => $amounts) {
                $balances[] = [
                    'currency' => strtoupper($currency),
                    'available' => $this->fromMinorUnits($amounts['available'], $currency),
                    'pending' => $this->fromMinorUnits($amounts['pending'], $currency),
                ];
            }

            usort($balances, function (array $a, array $b): int {
                if ($a['currency'] === 'USD') {
                    return -1;
                }
                if ($b['currency'] === 'USD') {
                    return 1;
                }

                return strcmp($a['currency'], $b['currency']);
            });

            $usd = $grouped['usd'] ?? ['available' => 0, 'pending' => 0];

            return [
                'available' => true,
                'usd_available' => $this->fromMinorUnits($usd['available'], 'usd'),
                'usd_pending' => $this->fromMinorUnits($usd['pending'], 'usd'),
                'balances' => $balances,
                'fetched_at' => CarbonImmutable::now()->toISOString(),
                'error' => null,
            ];
        });
    }

    /**
     * Fetch actual subscription revenue collected from paid Stripe invoices.
     *
     * @return array{
     *     available: bool,
     *     total_collected: float,
     *     invoice_count: int,
     *     by_month: array<string, float>,
     *     fetched_at: ?string,
     *     truncated: bool,
     *     error: ?string,
     * }
     */
    public function subscriptionRevenue(): array
    {
        return Cache::remember(self::SUBSCRIPTIONS_CACHE_KEY, self::CACHE_TTL_SECONDS, function (): array {
            $stripe = $this->client();

            if ($stripe === null) {
                return $this->emptySubscriptionRevenue('Stripe secret key is not configured.');
            }

            try {
                $invoices = $stripe->invoices->all([
                    'status' => 'paid',
                    'limit' => 100,
                ]);

                $totalMinor = 0;
                $invoiceCount = 0;
                /** @var array<string, int> $monthlyMinor */
                $monthlyMinor = [];
                $scanned = 0;
                $truncated = false;

                foreach ($invoices->autoPagingIterator() as $invoice) {
                    $scanned++;
                    if ($scanned > self::MAX_INVOICES) {
                        $truncated = true;
                        break;
                    }

                    if (! $invoice instanceof Invoice || ! $this->isSubscriptionInvoice($invoice)) {
                        continue;
                    }

                    $currency = strtolower((string) ($invoice->currency ?? 'usd'));
                    if ($currency !== 'usd') {
                        continue;
                    }

                    $collectedMinor = max(
                        0,
                        (int) ($invoice->amount_paid ?? 0) - (int) ($invoice->post_payment_credit_notes_amount ?? 0),
                    );

                    if ($collectedMinor === 0) {
                        continue;
                    }

                    $totalMinor += $collectedMinor;
                    $invoiceCount++;

                    $paidTimestamp = (int) ($invoice->status_transitions?->paid_at ?? $invoice->created ?? 0);
                    if ($paidTimestamp > 0) {
                        $monthKey = CarbonImmutable::createFromTimestampUTC($paidTimestamp)->format('Y-m');
                        $monthlyMinor[$monthKey] = ($monthlyMinor[$monthKey] ?? 0) + $collectedMinor;
                    }
                }
            } catch (ApiErrorException $e) {
                Log::warning('Failed to retrieve Stripe subscription invoices', [
                    'error' => $e->getMessage(),
                ]);

                return $this->emptySubscriptionRevenue('Could not reach Stripe to load subscription invoices.');
            } catch (\Throwable $e) {
                Log::warning('Unexpected error retrieving Stripe subscription invoices', [
                    'error' => $e->getMessage(),
                ]);

                return $this->emptySubscriptionRevenue('Could not load subscription revenue from Stripe.');
            }

            ksort($monthlyMinor);

            $byMonth = [];
            foreach ($monthlyMinor as $monthKey => $minor) {
                $byMonth[$monthKey] = $this->fromMinorUnits($minor, 'usd');
            }

            return [
                'available' => true,
                'total_collected' => $this->fromMinorUnits($totalMinor, 'usd'),
                'invoice_count' => $invoiceCount,
                'by_month' => $byMonth,
                'fetched_at' => CarbonImmutable::now()->toISOString(),
                'truncated' => $truncated,
                'error' => null,
            ];
        });
    }

    /**
     * Total Stripe fees the platform has paid: processing fees on charges
     * (escrow deposits, product funding, subscriptions) plus Stripe's own fee
     * entries (Connect account and payout fees, billing fees). Fees Stripe gave
     * back reduce the total.
     *
     * @return array{available: bool, total: float, fetched_at: ?string, truncated: bool, error: ?string}
     */
    public function stripeFees(): array
    {
        return Cache::remember(self::FEES_CACHE_KEY, self::CACHE_TTL_SECONDS, function (): array {
            $stripe = $this->client();

            if ($stripe === null) {
                return $this->emptyStripeFees('Stripe secret key is not configured.');
            }

            try {
                $transactions = $stripe->balanceTransactions->all(['limit' => 100]);

                $totalMinor = 0;
                $scanned = 0;
                $truncated = false;

                foreach ($transactions->autoPagingIterator() as $transaction) {
                    if (++$scanned > self::MAX_BALANCE_TRANSACTIONS) {
                        $truncated = true;
                        break;
                    }

                    if (strtolower((string) ($transaction->currency ?? 'usd')) !== 'usd') {
                        continue;
                    }

                    $totalMinor += in_array($transaction->type ?? null, self::FEE_TYPES, true)
                        ? -(int) ($transaction->amount ?? 0)
                        : (int) ($transaction->fee ?? 0);
                }
            } catch (ApiErrorException $e) {
                Log::warning('Failed to retrieve Stripe balance transactions', [
                    'error' => $e->getMessage(),
                ]);

                return $this->emptyStripeFees('Could not reach Stripe to load Stripe fees.');
            } catch (\Throwable $e) {
                Log::warning('Unexpected error retrieving Stripe balance transactions', [
                    'error' => $e->getMessage(),
                ]);

                return $this->emptyStripeFees('Could not load Stripe fees.');
            }

            return [
                'available' => true,
                'total' => $this->fromMinorUnits(max(0, $totalMinor), 'usd'),
                'fetched_at' => CarbonImmutable::now()->toISOString(),
                'truncated' => $truncated,
                'error' => null,
            ];
        });
    }

    /** Bust cached Stripe balance, subscription and fee figures. */
    public function clearCache(): void
    {
        Cache::forget(self::BALANCE_CACHE_KEY);
        Cache::forget(self::SUBSCRIPTIONS_CACHE_KEY);
        Cache::forget(self::FEES_CACHE_KEY);
    }

    /**
     * @return array{available: bool, total: float, fetched_at: ?string, truncated: bool, error: ?string}
     */
    private function emptyStripeFees(string $error): array
    {
        return [
            'available' => false,
            'total' => 0.0,
            'fetched_at' => null,
            'truncated' => false,
            'error' => $error,
        ];
    }

    private function client(): ?StripeClient
    {
        $secret = config('cashier.secret');

        if (! is_string($secret) || $secret === '') {
            return null;
        }

        if (! str_starts_with($secret, 'sk_') && ! str_starts_with($secret, 'rk_')) {
            return null;
        }

        return new StripeClient($secret);
    }

    private function isSubscriptionInvoice(Invoice $invoice): bool
    {
        if (($invoice->parent?->subscription_details?->subscription ?? null) !== null) {
            return true;
        }

        if (($invoice->subscription ?? null) !== null) {
            return true;
        }

        return in_array($invoice->billing_reason, [
            'subscription',
            'subscription_create',
            'subscription_cycle',
            'subscription_threshold',
            'subscription_update',
        ], true);
    }

    private function fromMinorUnits(int $amount, string $currency): float
    {
        if (in_array(strtolower($currency), self::ZERO_DECIMAL_CURRENCIES, true)) {
            return (float) $amount;
        }

        return round($amount / 100, 2);
    }

    /**
     * @return array{
     *     available: bool,
     *     usd_available: float,
     *     usd_pending: float,
     *     balances: list<array{currency: string, available: float, pending: float}>,
     *     fetched_at: ?string,
     *     error: ?string,
     * }
     */
    private function emptyBalance(string $error): array
    {
        return [
            'available' => false,
            'usd_available' => 0.0,
            'usd_pending' => 0.0,
            'balances' => [],
            'fetched_at' => null,
            'error' => $error,
        ];
    }

    /**
     * @return array{
     *     available: bool,
     *     total_collected: float,
     *     invoice_count: int,
     *     by_month: array<string, float>,
     *     fetched_at: ?string,
     *     truncated: bool,
     *     error: ?string,
     * }
     */
    private function emptySubscriptionRevenue(string $error): array
    {
        return [
            'available' => false,
            'total_collected' => 0.0,
            'invoice_count' => 0,
            'by_month' => [],
            'fetched_at' => null,
            'truncated' => false,
            'error' => $error,
        ];
    }
}
