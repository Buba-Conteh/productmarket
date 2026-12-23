<?php

namespace App\Http\Middleware;

use App\Services\ContestWinnerWindowService;
use App\Services\ReferralService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $billing = null;

        if ($user) {
            // `avatar_url` falls back to a connected platform's profile picture
            // when nothing has been uploaded, and returns null unless the
            // relation is loaded — so load it once here for the nav avatar
            // rather than letting every page resolve it separately.
            $user->loadMissing('socialAccounts:id,user_id,avatar_url');

            $role = $user->hasRole('brand') ? 'brand' : ($user->hasRole('creator') ? 'creator' : null);

            if ($role) {
                $status = cache()->remember(
                    "sub_status_{$user->id}_{$role}",
                    300,
                    function () use ($user, $role): ?array {
                        $s = $user->subscriptionStatuses()->where('role', $role)->first();

                        return $s ? ['plan_key' => $s->plan_key, 'is_active' => $s->isActive()] : null;
                    }
                );

                $billing = $role === 'brand'
                    ? ['plan' => $status['plan_key'] ?? null, 'subscribed' => $status['is_active'] ?? false]
                    : ['plan' => $status['plan_key'] ?? 'free', 'subscribed' => $status['is_active'] ?? true];

                // Creator Pro switched off → every creator is on Pro for free.
                if ($role === 'creator' && ! config('billing.creator_subscriptions_enabled', true)) {
                    $billing = ['plan' => 'pro', 'subscribed' => true];
                }
            }
        }

        $unreadCount = $user
            ? cache()->remember("unread_notifications_{$user->id}", 30, fn () => $user->unreadNotifications()->count())
            : 0;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'roles' => $user?->getRoleNames() ?? [],
                'billing' => $billing,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
            ],
            'unreadNotifications' => $unreadCount,
            'features' => [
                'referrals' => ReferralService::enabled(),
            ],
            'pendingWinnerSelection' => fn () => $this->pendingWinnerSelection($request),
        ];
    }

    /**
     * The ended contest a brand still has to pick a winner for, shown as a
     * banner on every page (deadline enforcement only).
     *
     * @return array<string, mixed>|null
     */
    private function pendingWinnerSelection(Request $request): ?array
    {
        $brand = $request->user()?->brandProfile;

        if (! config('features.deadline_enforcement') || $brand === null) {
            return null;
        }

        return app(ContestWinnerWindowService::class)->bannerFor($brand);
    }
}
