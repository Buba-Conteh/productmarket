<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncSocialAccountStatsJob;
use App\Models\BrandProfile;
use App\Models\Campaign;
use App\Models\CreatorProfile;
use App\Models\Entry;
use App\Models\EscrowTransaction;
use App\Models\Payout;
use App\Models\ProductFulfillment;
use App\Models\SocialAccount;
use App\Models\SubscriptionStatus;
use App\Models\User;
use App\Support\FileUploader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class AdminUserController extends Controller
{
    public function index(Request $request): Response
    {
        $query = User::query()
            ->with([
                'roles',
                'brandProfile' => fn ($q) => $q->withCount('campaigns'),
                'creatorProfile' => fn ($q) => $q->withCount('entries'),
                'subscriptionStatuses',
                'socialAccounts',
            ])
            ->withCount('socialAccounts')
            ->orderBy('created_at', 'desc');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhereHas('brandProfile', fn ($bp) => $bp->where('company_name', 'like', "%{$search}%"))
                    ->orWhereHas('creatorProfile', fn ($cp) => $cp->where('display_name', 'like', "%{$search}%"));
            });
        }

        if ($request->filled('role')) {
            $query->role($request->string('role')->toString());
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('onboarding')) {
            $onboarding = $request->string('onboarding')->toString();

            if ($onboarding === 'completed') {
                $query->where(function ($q): void {
                    $q->whereHas('brandProfile', fn ($bp) => $bp->whereNotNull('onboarding_completed_at'))
                        ->orWhereHas('creatorProfile', fn ($cp) => $cp->whereNotNull('onboarding_completed_at'));
                });
            } elseif ($onboarding === 'incomplete') {
                $query->whereDoesntHave('brandProfile', fn ($bp) => $bp->whereNotNull('onboarding_completed_at'))
                    ->whereDoesntHave('creatorProfile', fn ($cp) => $cp->whereNotNull('onboarding_completed_at'));
            }
        }

        $users = $query->paginate(20)->withQueryString()->through(function (User $user): array {
            $brand = $user->brandProfile;
            $creator = $user->creatorProfile;
            $primarySub = $user->subscriptionStatuses
                ->first(fn (SubscriptionStatus $s) => $s->isActive())
                ?? $user->subscriptionStatuses->first();

            return [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'avatar_url' => $user->avatar_url,
                'status' => $user->status,
                'email_verified_at' => $user->email_verified_at?->toISOString(),
                'phone_verified_at' => $user->phone_verified_at?->toISOString(),
                'last_active_at' => $user->last_active_at?->toISOString(),
                'created_at' => $user->created_at?->toISOString(),
                'roles' => $user->roles->map(fn ($role) => ['name' => $role->name])->values()->all(),
                'profile' => [
                    'brand_name' => $brand?->company_name,
                    'is_agency' => $brand?->is_agency ?? false,
                    'creator_name' => $creator?->display_name,
                    'onboarding_completed_at' => ($brand?->onboarding_completed_at ?? $creator?->onboarding_completed_at)?->toISOString(),
                    'stripe_connect_status' => $creator
                        ? ($creator->stripe_connect_id ? $creator->stripe_connect_status : 'not_connected')
                        : null,
                    'campaigns_count' => $brand?->campaigns_count ?? 0,
                    'entries_count' => $creator?->entries_count ?? 0,
                    'social_accounts_count' => $user->social_accounts_count ?? 0,
                ],
                'subscription' => $primarySub ? [
                    'role' => $primarySub->role,
                    'plan_key' => $primarySub->plan_key,
                    'stripe_status' => $primarySub->stripe_status,
                ] : null,
            ];
        });

        return Inertia::render('admin/users/index', [
            'users' => $users,
            'filters' => $request->only(['search', 'role', 'status', 'onboarding']),
        ]);
    }

    public function show(User $user): Response
    {
        $user->load([
            'roles',
            'brandProfile.industry',
            'creatorProfile.niches',
            'socialAccounts.platform',
            'subscriptionStatuses',
            'referralsReceived.referrer:id,name,email',
        ]);

        $referredBy = $user->referralsReceived->first()?->referrer;

        return Inertia::render('admin/users/show', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'country' => $user->country,
                'avatar_url' => $user->avatar_url,
                'status' => $user->status,
                'referral_code' => $user->referral_code,
                'stripe_id' => $user->stripe_id,
                'email_verified_at' => $user->email_verified_at?->toISOString(),
                'phone_verified_at' => $user->phone_verified_at?->toISOString(),
                'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                'last_active_at' => $user->last_active_at?->toISOString(),
                'created_at' => $user->created_at?->toISOString(),
                'roles' => $user->roles->map(fn ($role) => ['name' => $role->name])->values()->all(),
                'subscriptions' => $user->subscriptionStatuses->map(fn (SubscriptionStatus $sub) => [
                    'id' => $sub->id,
                    'role' => $sub->role,
                    'plan_key' => $sub->plan_key,
                    'stripe_status' => $sub->stripe_status,
                    'synced_at' => $sub->synced_at?->toISOString(),
                ])->values()->all(),
                'referrals' => [
                    'made_count' => $user->referralsMade()->count(),
                    'referred_by' => $referredBy ? [
                        'id' => $referredBy->id,
                        'name' => $referredBy->name,
                        'email' => $referredBy->email,
                    ] : null,
                ],
            ],
            'brand' => $user->brandProfile ? $this->serializeBrand($user->brandProfile) : null,
            'creator' => $user->creatorProfile ? $this->serializeCreator($user, $user->creatorProfile) : null,
        ]);
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'suspended', 'banned'])],
        ]);

        // Prevent admin from changing their own status.
        if ($user->id === $request->user()->id) {
            return back()->withErrors(['status' => 'You cannot change your own status.']);
        }

        $user->update(['status' => $validated['status']]);

        return back()->with('success', "User status updated to {$validated['status']}.");
    }

    public function verifyEmail(User $user): RedirectResponse
    {
        if ($user->email_verified_at !== null) {
            return back()->with('success', 'User email is already verified.');
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        return back()->with('success', 'User email marked as verified.');
    }

    public function syncSocialAccount(User $user, SocialAccount $socialAccount): RedirectResponse
    {
        abort_unless($socialAccount->user_id === $user->id, 404);

        SyncSocialAccountStatsJob::dispatch($socialAccount->id);

        return back()->with('success', 'Social account sync queued.');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeBrand(BrandProfile $brand): array
    {
        $campaignsQuery = $brand->campaigns();
        // "Held" is what is still in escrow, matching the admin analytics figure:
        // total_held keeps the original deposit after money is paid out.
        $escrowTotals = EscrowTransaction::query()
            ->where('brand_profile_id', $brand->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('held', 'partially_released') THEN total_held - total_released - total_refunded ELSE 0 END), 0) as held, COALESCE(SUM(total_released), 0) as released, COALESCE(SUM(total_refunded), 0) as refunded")
            ->first();

        $recentCampaigns = $brand->campaigns()
            ->with(['contestDetails:id,campaign_id,prize_amount', 'rippleDetails:id,campaign_id,total_budget', 'pitchDetails:id,campaign_id,budget_cap'])
            ->withCount('entries')
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (Campaign $campaign) => [
                'id' => $campaign->id,
                'title' => $campaign->title,
                'type' => $campaign->type,
                'status' => $campaign->status,
                'budget' => $this->resolveCampaignBudget($campaign),
                'entries_count' => $campaign->entries_count,
                'deadline' => $campaign->deadline?->toISOString(),
                'created_at' => $campaign->created_at?->toISOString(),
            ])
            ->values()
            ->all();

        $fulfillmentsCount = ProductFulfillment::query()
            ->whereIn('campaign_id', $brand->campaigns()->select('id'))
            ->count();

        return [
            'id' => $brand->id,
            'company_name' => $brand->company_name,
            'website' => $brand->website,
            'description' => $brand->description,
            'logo_url' => FileUploader::url($brand->logo),
            'industry_name' => $brand->industry?->name,
            'is_agency' => $brand->is_agency,
            'stripe_customer_id' => $brand->stripe_customer_id,
            'onboarding_completed_at' => $brand->onboarding_completed_at?->toISOString(),
            'stats' => [
                'total_campaigns' => (clone $campaignsQuery)->count(),
                'active_campaigns' => (clone $campaignsQuery)->where('status', 'active')->count(),
                'completed_campaigns' => (clone $campaignsQuery)->where('status', 'completed')->count(),
                'draft_campaigns' => (clone $campaignsQuery)->where('status', 'draft')->count(),
                'escrow_held' => (string) ($escrowTotals->held ?? '0.00'),
                'escrow_released' => (string) ($escrowTotals->released ?? '0.00'),
                'escrow_refunded' => (string) ($escrowTotals->refunded ?? '0.00'),
                'fulfillments_count' => $fulfillmentsCount,
            ],
            'recent_campaigns' => $recentCampaigns,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeCreator(User $user, CreatorProfile $creator): array
    {
        $entriesQuery = $creator->entries();
        $payoutsQuery = $creator->payouts();

        $socialAccounts = $user->socialAccounts->map(function (SocialAccount $account): array {
            $tokenStatus = 'unknown';

            if ($account->token_expires_at !== null) {
                if ($account->token_expires_at->isPast()) {
                    $tokenStatus = 'expired';
                } elseif ($account->token_expires_at->lessThanOrEqualTo(now()->addHours(2))) {
                    $tokenStatus = 'expiring';
                } else {
                    $tokenStatus = 'healthy';
                }
            }

            return [
                'id' => $account->id,
                'platform_name' => $account->platform?->name ?? 'Unknown',
                'platform_slug' => $account->platform?->slug ?? '',
                'handle' => $account->handle,
                'follower_count' => (int) ($account->follower_count ?? 0),
                'avg_views' => (int) ($account->avg_views ?? 0),
                'total_likes' => (int) ($account->total_likes ?? 0),
                'post_count' => (int) ($account->post_count ?? 0),
                'engagement_rate' => $account->engagement_rate !== null ? (string) $account->engagement_rate : null,
                'verified' => (bool) $account->verified,
                'last_synced_at' => $account->last_synced_at?->toISOString(),
                'token_expires_at' => $account->token_expires_at?->toISOString(),
                'token_status' => $tokenStatus,
            ];
        })->values()->all();

        $recentPayouts = $creator->payouts()
            ->with('campaign:id,title')
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (Payout $payout) => [
                'id' => $payout->id,
                'campaign_title' => $payout->campaign?->title ?? '—',
                'payout_type' => $payout->payout_type,
                'gross_amount' => (string) $payout->gross_amount,
                'net_amount' => (string) $payout->net_amount,
                'status' => $payout->status,
                'failure_reason' => $payout->failure_reason,
                'paid_at' => $payout->paid_at?->toISOString(),
                'created_at' => $payout->created_at?->toISOString(),
            ])
            ->values()
            ->all();

        $recentEntries = $creator->entries()
            ->with('campaign:id,title')
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (Entry $entry) => [
                'id' => $entry->id,
                'campaign_title' => $entry->campaign?->title ?? '—',
                'type' => $entry->type,
                'status' => $entry->status,
                'submitted_at' => $entry->submitted_at?->toISOString(),
                'created_at' => $entry->created_at?->toISOString(),
            ])
            ->values()
            ->all();

        return [
            'id' => $creator->id,
            'display_name' => $creator->display_name,
            'bio' => $creator->bio,
            'niches' => $creator->niches->pluck('name')->values()->all(),
            'onboarding_completed_at' => $creator->onboarding_completed_at?->toISOString(),
            'stripe_connect_id' => $creator->stripe_connect_id,
            'stripe_connect_status' => $creator->stripe_connect_id ? $creator->stripe_connect_status : 'not_connected',
            'total_earned' => (string) $creator->total_earned,
            'pending_earnings' => (string) $creator->pending_earnings,
            'stats' => [
                'total_entries' => (clone $entriesQuery)->count(),
                'approved_entries' => (clone $entriesQuery)->whereIn('status', ['approved', 'live', 'won'])->count(),
                'applications_count' => $creator->campaignApplications()->count(),
                'payouts_count' => (clone $payoutsQuery)->count(),
                'failed_payouts_count' => (clone $payoutsQuery)->where('status', 'failed')->count(),
                'fulfillments_count' => $creator->productFulfillments()->count(),
            ],
            'social_accounts' => $socialAccounts,
            'recent_payouts' => $recentPayouts,
            'recent_entries' => $recentEntries,
        ];
    }

    private function resolveCampaignBudget(Campaign $campaign): ?string
    {
        return match ($campaign->type) {
            'contest' => $campaign->contestDetails?->prize_amount !== null ? (string) $campaign->contestDetails->prize_amount : null,
            'ripple' => $campaign->rippleDetails?->total_budget !== null ? (string) $campaign->rippleDetails->total_budget : null,
            'pitch' => $campaign->pitchDetails?->budget_cap !== null ? (string) $campaign->pitchDetails->budget_cap : null,
            default => null,
        };
    }
}
