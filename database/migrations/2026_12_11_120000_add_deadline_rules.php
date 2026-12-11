<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deadlines and time limits (platform rules, set by admins only).
 *
 * - platform_settings: every timer's length, defaulting to JoinBrands' numbers.
 * - product_fulfillments: shipping/transit due dates, "late" and cancellation.
 * - campaign_contest_details: the post-deadline winner-selection window,
 *   reminders, account lock and the prize-split fallback.
 *
 * Additive only — defaults keep existing rows valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('product_request_review_days')->default(5);
            $table->unsignedSmallInteger('product_ship_business_days')->default(3);
            $table->unsignedSmallInteger('product_transit_days')->default(8);
            $table->unsignedSmallInteger('content_delivery_days')->default(10);
            $table->unsignedSmallInteger('content_review_days')->default(10);
            $table->unsignedSmallInteger('max_campaign_days')->default(90);
            $table->unsignedSmallInteger('winner_selection_days')->default(7);
            $table->unsignedSmallInteger('winner_fallback_days')->default(14);
        });

        Schema::table('product_fulfillments', function (Blueprint $table): void {
            $table->timestamp('ship_due_at')->nullable();
            $table->timestamp('delivery_due_at')->nullable();
            $table->timestamp('late_at')->nullable();
            $table->string('late_reason', 32)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignUlid('cancelled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancellation_reason', 500)->nullable();
        });

        Schema::table('campaign_contest_details', function (Blueprint $table): void {
            $table->timestamp('winner_window_started_at')->nullable();
            $table->unsignedTinyInteger('winner_reminders_sent')->default(0);
            $table->timestamp('account_locked_at')->nullable();
            $table->timestamp('prize_split_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('campaign_contest_details', function (Blueprint $table): void {
            $table->dropColumn(['winner_window_started_at', 'winner_reminders_sent', 'account_locked_at', 'prize_split_at']);
        });

        Schema::table('product_fulfillments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cancelled_by_user_id');
            $table->dropColumn(['ship_due_at', 'delivery_due_at', 'late_at', 'late_reason', 'cancelled_at', 'cancellation_reason']);
        });

        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'product_request_review_days',
                'product_ship_business_days',
                'product_transit_days',
                'content_delivery_days',
                'content_review_days',
                'max_campaign_days',
                'winner_selection_days',
                'winner_fallback_days',
            ]);
        });
    }
};
