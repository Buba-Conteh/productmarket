<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product fulfillment — slice 1 (brand-shipped samples).
 *
 * - campaign_product_policies: optional per-campaign product offer.
 * - product_fulfillments: one arrangement per creator per campaign.
 * - product_shipping_addresses: the creator's private, encrypted address.
 * - product_fulfillment_events: audit trail (shipping, receipt, problems).
 *
 * Additive only — campaigns without a policy keep the existing flow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_product_policies', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('campaign_id')->unique()->constrained()->cascadeOnDelete();
            // Slice 1 supports 'brand_ships' only; string (not enum) so later
            // methods need no constraint swap.
            $table->string('fulfillment_method', 32)->default('brand_ships');
            $table->string('product_name');
            $table->text('product_description')->nullable();
            $table->string('product_url', 2048)->nullable();
            $table->decimal('product_value', 10, 2)->nullable();
            $table->string('variant_notes', 500)->nullable();
            $table->json('eligible_countries')->nullable();
            $table->unsignedInteger('max_units')->nullable();
            $table->unsignedSmallInteger('content_days_after_receipt')->default(14);
            $table->timestamps();
        });

        Schema::create('product_fulfillments', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('creator_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('entry_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('method', 32);
            // Arrangement: requested → approved, or rejected / cancelled.
            $table->string('status', 32)->default('requested');
            // Shipment: awaiting_address → ready_to_ship → shipped → received.
            $table->string('shipment_status', 32)->default('awaiting_address');
            // Terms the creator saw and accepted when requesting.
            $table->json('terms');
            $table->text('request_note')->nullable();
            $table->timestamp('terms_accepted_at');
            $table->timestamp('approved_at')->nullable();
            $table->foreignUlid('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->string('carrier', 100)->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->string('tracking_url', 2048)->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('content_due_at')->nullable();
            $table->string('problem_type', 32)->nullable();
            $table->text('problem_details')->nullable();
            $table->timestamp('problem_reported_at')->nullable();
            $table->timestamp('content_approved_at')->nullable();
            $table->foreignUlid('content_approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            // The submission version the brand accepted.
            $table->timestamp('content_approved_submission_at')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'creator_profile_id']);
            $table->index(['campaign_id', 'status']);
        });

        Schema::create('product_shipping_addresses', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('product_fulfillment_id')->unique()->constrained()->cascadeOnDelete();
            // Every personal field is encrypted at rest (text for ciphertext length).
            $table->text('recipient_name');
            $table->text('phone')->nullable();
            $table->text('line1');
            $table->text('line2')->nullable();
            $table->text('city');
            $table->text('region')->nullable();
            $table->text('postal_code');
            $table->string('country', 2);
            $table->timestamp('confirmed_at');
            $table->timestamps();
        });

        Schema::create('product_fulfillment_events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('product_fulfillment_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 48);
            $table->json('meta')->nullable();
            $table->timestamp('created_at');

            $table->index(['product_fulfillment_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_fulfillment_events');
        Schema::dropIfExists('product_shipping_addresses');
        Schema::dropIfExists('product_fulfillments');
        Schema::dropIfExists('campaign_product_policies');
    }
};
