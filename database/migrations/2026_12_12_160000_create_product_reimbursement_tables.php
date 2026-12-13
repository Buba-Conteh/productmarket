<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product fulfillment — slice 2 (creator purchase & reimbursement).
 *
 * - Extends campaign_product_policies with purchase channels, reimbursement
 *   cap, optional tax allowance guidance, delivery-cost coverage, and currency.
 * - Adds product_fundings (brand's separate reimbursement fund per campaign).
 * - Adds product_purchase_claims (itemized receipt + expense review per job).
 * - Extends product_fulfillments with funding binding, reserved amount, and
 *   reimbursement release timestamp.
 *
 * Additive only — brand-shipped samples and non-product campaigns are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_product_policies', function (Blueprint $table): void {
            $table->text('purchase_channels')->nullable()->after('variant_notes');
            $table->decimal('max_reimbursement_amount', 10, 2)->nullable()->after('product_value');
            $table->decimal('tax_allowance_pct', 5, 2)->nullable()->after('max_reimbursement_amount');
            $table->boolean('covers_delivery_cost')->default(false)->after('tax_allowance_pct');
            $table->string('currency', 3)->default('USD')->after('covers_delivery_cost');
        });

        Schema::create('product_fundings', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('brand_profile_id')->constrained()->cascadeOnDelete();
            $table->string('currency', 3)->default('USD');
            $table->decimal('total_funded', 12, 2);
            $table->decimal('total_reserved', 12, 2)->default('0.00');
            $table->decimal('total_released', 12, 2)->default('0.00');
            $table->decimal('total_refunded', 12, 2)->default('0.00');
            $table->string('stripe_payment_intent_id')->nullable()->unique();
            $table->boolean('is_stub')->default(false);
            $table->string('status', 32)->default('funded');
            $table->timestamp('funded_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'status']);
        });

        Schema::table('product_fulfillments', function (Blueprint $table): void {
            $table->foreignUlid('product_funding_id')
                ->nullable()
                ->after('entry_id')
                ->constrained('product_fundings')
                ->nullOnDelete();
            $table->decimal('reserved_amount', 10, 2)->default('0.00')->after('product_funding_id');
            $table->timestamp('reimbursement_released_at')->nullable()->after('content_approved_submission_at');
        });

        Schema::create('product_purchase_claims', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('product_fulfillment_id')->unique()->constrained()->cascadeOnDelete();
            // submitted → approved | corrections_requested | rejected
            $table->string('status', 32)->default('submitted');
            $table->string('purchase_channel', 120);
            $table->boolean('is_local_purchase')->default(false);
            $table->string('order_id', 120)->nullable();
            $table->date('purchased_at');
            $table->string('currency', 3)->default('USD');
            $table->decimal('product_subtotal', 10, 2);
            $table->decimal('tax_amount', 10, 2)->default('0.00');
            $table->decimal('delivery_amount', 10, 2)->default('0.00');
            $table->decimal('claimed_total', 10, 2);
            $table->decimal('approved_amount', 10, 2)->nullable();
            // Stored on the private `local` disk; never exposed via public URLs.
            $table->string('receipt_path', 500);
            $table->string('receipt_original_name', 255);
            $table->string('receipt_mime', 100);
            $table->string('tracking_carrier', 100)->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->text('creator_note')->nullable();
            $table->text('reviewer_note')->nullable();
            $table->foreignUlid('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_purchase_claims');

        Schema::table('product_fulfillments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_funding_id');
            $table->dropColumn(['reserved_amount', 'reimbursement_released_at']);
        });

        Schema::dropIfExists('product_fundings');

        Schema::table('campaign_product_policies', function (Blueprint $table): void {
            $table->dropColumn([
                'purchase_channels',
                'max_reimbursement_amount',
                'tax_allowance_pct',
                'covers_delivery_cost',
                'currency',
            ]);
        });
    }
};
