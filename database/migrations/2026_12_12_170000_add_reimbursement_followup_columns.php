<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product reimbursement follow-ups. Additive only.
 *
 * - payouts.transfer_attempts: never resets, so every Stripe transfer attempt
 *   gets its own idempotency key and a retry is a real new attempt instead of
 *   Stripe replaying the earlier failure.
 * - campaign_applications.product_method: the creator's choice (brand ships
 *   vs buy & reimburse) on Pitch campaigns whose product offer allows either.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payouts', function (Blueprint $table): void {
            $table->unsignedInteger('transfer_attempts')->default(0)->after('retry_count');
        });

        Schema::table('campaign_applications', function (Blueprint $table): void {
            $table->string('product_method', 32)->nullable()->after('variant_preference');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_applications', function (Blueprint $table): void {
            $table->dropColumn('product_method');
        });

        Schema::table('payouts', function (Blueprint $table): void {
            $table->dropColumn('transfer_attempts');
        });
    }
};
