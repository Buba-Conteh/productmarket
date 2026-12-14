<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureOnboardingComplete
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->hasVerifiedEmail()) {
            return $next($request);
        }

        // Admins have no brand/creator onboarding. Their home is the admin
        // dashboard; shared pages (settings, notifications) stay reachable.
        if ($user->hasRole('admin') && ! $user->hasSelectedRole()) {
            return $request->routeIs('dashboard')
                ? redirect()->route('admin.dashboard')
                : $next($request);
        }

        // Social / phone signups arrive without a role — send them to pick one
        // before they can reach onboarding or the dashboard.
        if (! $user->hasSelectedRole()) {
            return redirect()->route('role.select');
        }

        if ($user->hasRole('brand')) {
            $profile = $user->brandProfile;

            if (! $profile || ! $profile->isOnboarded()) {
                return redirect()->route('onboarding.brand.company');
            }
        }

        if ($user->hasRole('creator')) {
            $profile = $user->creatorProfile;

            if (! $profile || ! $profile->isOnboarded()) {
                return redirect()->route('onboarding.creator.profile');
            }
        }

        return $next($request);
    }
}
