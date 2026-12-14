<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\ContestWinnerWindowService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A brand that let a contest's winner-selection window run out may not grow
 * the account (new campaigns, publishing, inviting creators) until it picks
 * a winner. Creator-facing work — reviewing entries, paying, messaging,
 * shipping products — is never blocked.
 *
 * Inactive unless `features.deadline_enforcement` is on.
 */
final class EnsureContestWinnerSelected
{
    public function __construct(private readonly ContestWinnerWindowService $contests) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('features.deadline_enforcement')) {
            return $next($request);
        }

        $brand = $request->user()?->brandProfile;
        $contest = $brand ? $this->contests->lockingContest($brand) : null;

        if ($contest === null) {
            return $next($request);
        }

        return redirect("/campaigns/{$contest->id}/entries")->with(
            'error',
            "Pick a winner for \"{$contest->title}\" to unlock this. Your account is restricted until a winner is chosen.",
        );
    }
}
