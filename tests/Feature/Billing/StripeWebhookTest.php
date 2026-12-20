<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/**
 * Laravel skips the CSRF check in tests. Stripe has no CSRF token, so these
 * tests need the check switched on to notice a webhook route it would block.
 */
final class EnforcedRequestForgeryCheck extends PreventRequestForgery
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}

beforeEach(function () {
    $this->app->bind(PreventRequestForgery::class, EnforcedRequestForgeryCheck::class);

    config([
        'cashier.webhook.secret' => 'whsec_platform',
        'services.stripe.connect_webhook_secret' => 'whsec_connect',
    ]);
});

function postStripeEvent(string $uri, array $event, string $secret): TestResponse
{
    $payload = json_encode($event);
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

    return test()->call('POST', $uri, [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        'CONTENT_TYPE' => 'application/json',
    ], $payload);
}

function subscriptionDeletedEvent(): array
{
    return [
        'id' => 'evt_1',
        'object' => 'event',
        'type' => 'customer.subscription.deleted',
        'data' => ['object' => ['id' => 'sub_1', 'object' => 'subscription', 'customer' => 'cus_1']],
    ];
}

function subscribedBrand(): User
{
    $user = User::factory()->create();
    $user->forceFill(['stripe_id' => 'cus_1'])->save();
    $user->subscriptions()->create([
        'type' => 'brand',
        'stripe_id' => 'sub_1',
        'stripe_status' => 'active',
        'stripe_price' => 'price_1',
        'quantity' => 1,
    ]);

    return $user;
}

it('still blocks ordinary posts without a CSRF token', function () {
    $this->post('/billing/portal')->assertStatus(419);
});

it('applies a signed platform webhook sent without a CSRF token', function () {
    $user = subscribedBrand();

    postStripeEvent('/stripe/webhook', subscriptionDeletedEvent(), 'whsec_platform')->assertOk();

    expect($user->subscriptions()->first()->stripe_status)->toBe('canceled');
});

it('rejects a platform webhook with a bad signature', function () {
    $user = subscribedBrand();

    postStripeEvent('/stripe/webhook', subscriptionDeletedEvent(), 'whsec_wrong')->assertForbidden();

    expect($user->subscriptions()->first()->stripe_status)->toBe('active');
});

it('refuses platform webhooks when no signing secret is set', function () {
    config(['cashier.webhook.secret' => null]);
    $user = subscribedBrand();

    postStripeEvent('/stripe/webhook', subscriptionDeletedEvent(), '')->assertStatus(500);

    expect($user->subscriptions()->first()->stripe_status)->toBe('active');
});

it('accepts a signed Connect webhook sent without a CSRF token', function () {
    postStripeEvent('/stripe/connect/webhook', [
        'id' => 'evt_2',
        'object' => 'event',
        'type' => 'account.updated',
        'data' => ['object' => ['id' => 'acct_unknown', 'object' => 'account']],
    ], 'whsec_connect')->assertOk();
});
