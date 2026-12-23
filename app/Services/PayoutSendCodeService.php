<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Payout;
use App\Models\PayoutSendCode;
use App\Models\User;
use App\Notifications\PayoutSendCodeIssued;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Emailed one-time codes that confirm an admin's manual payout. A code works
 * once, for the admin who asked for it and the payout it was issued for.
 */
final readonly class PayoutSendCodeService
{
    public const int LENGTH = 6;

    private const int TTL_MINUTES = 10;

    private const int MAX_ATTEMPTS = 5;

    /** Codes an admin can request per window, which also caps total guesses. */
    private const int MAX_CODES = 5;

    private const int WINDOW_SECONDS = 600;

    /**
     * Whether manual payouts need an emailed code. Testing environments can
     * turn it off; production always needs it.
     */
    public function required(): bool
    {
        return app()->isProduction() || (bool) config('payouts.require_send_code', true);
    }

    /**
     * Email the admin a new code. Their earlier codes stop working.
     *
     * @throws ValidationException when too many were requested or the email fails
     */
    public function send(User $admin, Payout $payout): void
    {
        $limiterKey = "payout-send-code:{$admin->id}";

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_CODES)) {
            $minutes = (int) ceil(RateLimiter::availableIn($limiterKey) / 60);

            $this->fail("Too many codes requested. Try again in {$minutes} min.");
        }

        RateLimiter::hit($limiterKey, self::WINDOW_SECONDS);

        PayoutSendCode::query()
            ->where('user_id', $admin->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $code = str_pad((string) random_int(0, (10 ** self::LENGTH) - 1), self::LENGTH, '0', STR_PAD_LEFT);

        PayoutSendCode::create([
            'user_id' => $admin->id,
            'payout_id' => $payout->id,
            'code' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        try {
            $admin->notify(new PayoutSendCodeIssued(
                $code,
                number_format((float) $payout->net_amount, 2),
                $payout->creator->display_name,
                self::TTL_MINUTES,
            ));
        } catch (Throwable $e) {
            report($e);

            $this->fail('We could not email your code. Please try again.');
        }
    }

    /** Check a submitted code and use it up on success. */
    public function verify(User $admin, Payout $payout, string $code): bool
    {
        $record = PayoutSendCode::query()
            ->where('user_id', $admin->id)
            ->where('payout_id', $payout->id)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        if ($record === null) {
            return false;
        }

        // Count the guess in the same query that checks the limit, so guesses
        // sent in parallel can't get past it.
        $counted = PayoutSendCode::whereKey($record->id)
            ->whereNull('consumed_at')
            ->where('attempts', '<', self::MAX_ATTEMPTS)
            ->increment('attempts');

        if ($counted === 0 || ! Hash::check($code, $record->code)) {
            return false;
        }

        // Only one request can use the code up.
        return PayoutSendCode::whereKey($record->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]) === 1;
    }

    /** @throws ValidationException */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['code' => $message]);
    }
}
