<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payout;
use App\Services\PayoutSendCodeService;
use App\Services\PayoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

final class AdminPayoutController extends Controller
{
    private const array FILTERS = ['attention', 'failed', 'awaiting_account', 'pending', 'paid', 'all'];

    public function index(Request $request, PayoutSendCodeService $codes): Response
    {
        $filter = in_array($request->query('filter'), self::FILTERS, true)
            ? $request->query('filter')
            : 'attention';

        $payouts = Payout::query()
            ->with(['campaign:id,title', 'creator:id,user_id,display_name,stripe_connect_id,stripe_connect_status', 'creator.user:id,email'])
            ->when($filter === 'attention', fn ($q) => $q->where(fn ($q) => $q
                ->where('status', 'failed')
                ->orWhere(fn ($q) => $q->where('status', 'pending')->where('failure_reason', Payout::AWAITING_ACCOUNT_REASON))))
            ->when($filter === 'failed', fn ($q) => $q->where('status', 'failed'))
            ->when($filter === 'awaiting_account', fn ($q) => $q
                ->where('status', 'pending')
                ->where('failure_reason', Payout::AWAITING_ACCOUNT_REASON))
            ->when($filter === 'pending', fn ($q) => $q->whereIn('status', ['pending', 'processing']))
            ->when($filter === 'paid', fn ($q) => $q->where('status', 'paid'))
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Payout $payout) => [
                'id' => $payout->id,
                'creator_name' => $payout->creator?->display_name ?? '—',
                'creator_email' => $payout->creator?->user?->email,
                'account_status' => $payout->creator?->stripe_connect_id
                    ? $payout->creator->stripe_connect_status
                    : 'not_connected',
                'campaign_title' => $payout->campaign?->title ?? '—',
                'payout_type' => $payout->payout_type,
                'gross_amount' => $payout->gross_amount,
                'net_amount' => $payout->net_amount,
                'status' => $payout->status,
                'failure_reason' => $payout->failure_reason,
                'retry_count' => $payout->retry_count,
                'created_at' => $payout->created_at->toISOString(),
                'can_retry' => $payout->status === 'failed',
                'can_send' => $payout->status === 'pending' && (bool) $payout->creator?->canReceivePayouts(),
            ]);

        return Inertia::render('admin/payouts/index', [
            'payouts' => $payouts,
            'filter' => $filter,
            'code_required' => $codes->required(),
            'totals' => [
                'failed' => (string) Payout::where('status', 'failed')->sum('net_amount'),
                'awaiting_account' => (string) Payout::where('status', 'pending')
                    ->where('failure_reason', Payout::AWAITING_ACCOUNT_REASON)
                    ->sum('net_amount'),
                'pending' => (string) Payout::whereIn('status', ['pending', 'processing'])->sum('net_amount'),
                'paid' => (string) Payout::where('status', 'paid')->sum('net_amount'),
            ],
        ]);
    }

    /** Queue a failed payout again, once the admin has entered their emailed code. */
    public function retry(
        Request $request,
        Payout $payout,
        PayoutService $payoutService,
        PayoutSendCodeService $codes,
    ): RedirectResponse {
        $code = $this->validatedCode($request, $codes);

        if ($payout->status !== 'failed') {
            return back()->with('error', 'Only failed payouts can be retried.');
        }

        if (! $this->codeAccepted($request, $payout, $codes, $code)) {
            return $this->wrongCode();
        }

        Log::info('Admin retried a payout', [
            'payout_id' => $payout->id,
            'admin_id' => $request->user()->id,
        ]);

        $payoutService->retry($payout);

        $message = $payout->creator->canReceivePayouts()
            ? 'Payout queued for transfer.'
            : 'Payout restored. It will be sent once the creator connects a payout account.';

        return back()->with('success', $message);
    }

    /** Email the admin a one-time code that confirms sending or retrying this payout. */
    public function sendCode(Request $request, Payout $payout, PayoutSendCodeService $codes): RedirectResponse
    {
        // A failed payout can be retried whatever the state of the payout account.
        if ($payout->status !== 'failed' && $reason = $this->cannotSendReason($payout)) {
            return back()->withErrors(['code' => $reason]);
        }

        $codes->send($request->user(), $payout);

        return back();
    }

    /**
     * Send a pending payout now, even below the minimum payout, once the admin
     * has entered their emailed code. Runs in the request rather than the queue
     * so the admin sees what Stripe answered.
     */
    public function send(
        Request $request,
        Payout $payout,
        PayoutService $payoutService,
        PayoutSendCodeService $codes,
    ): RedirectResponse {
        $code = $this->validatedCode($request, $codes);

        if ($reason = $this->cannotSendReason($payout)) {
            return back()->with('error', $reason);
        }

        if (! $this->codeAccepted($request, $payout, $codes, $code)) {
            return $this->wrongCode();
        }

        Log::info('Admin sent a payout manually', [
            'payout_id' => $payout->id,
            'admin_id' => $request->user()->id,
        ]);

        $payoutService->executeTransfer($payout, ignoreMinimum: true);
        $payout->refresh();

        return match ($payout->status) {
            'paid' => back()->with('success', 'Payout sent to the creator.'),
            'processing' => back()->with('error', 'This payout is already being sent.'),
            'failed' => back()->with('error', "Stripe refused the payout: {$payout->failure_reason}"),
            default => back()->with('error', "Stripe refused the payout: {$payout->failure_reason} It will be tried again automatically in 15 minutes."),
        };
    }

    /** The submitted code, or null when this environment doesn't ask for one. */
    private function validatedCode(Request $request, PayoutSendCodeService $codes): ?string
    {
        if (! $codes->required()) {
            return null;
        }

        return $request->validate([
            'code' => ['required', 'string', 'digits:'.PayoutSendCodeService::LENGTH],
        ])['code'];
    }

    private function codeAccepted(Request $request, Payout $payout, PayoutSendCodeService $codes, ?string $code): bool
    {
        if (! $codes->required()) {
            Log::warning('Admin payout confirmed without an emailed code (PAYOUT_REQUIRE_SEND_CODE=false)', [
                'payout_id' => $payout->id,
                'admin_id' => $request->user()->id,
            ]);

            return true;
        }

        return $code !== null && $codes->verify($request->user(), $payout, $code);
    }

    private function wrongCode(): RedirectResponse
    {
        return back()->withErrors(['code' => 'That code is wrong or has expired.']);
    }

    private function cannotSendReason(Payout $payout): ?string
    {
        return match (true) {
            $payout->status !== 'pending' => 'Only pending payouts can be sent.',
            ! $payout->creator->canReceivePayouts() => 'This creator has no active payout account yet.',
            default => null,
        };
    }
}
