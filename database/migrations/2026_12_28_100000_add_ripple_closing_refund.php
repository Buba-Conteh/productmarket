<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ripple closing refund (see context/features/ripple-closing-refund.md).
 *
 * Additive only: existing campaigns keep null dates and
 * auto_close_at_deadline = false, so nothing changes for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('ripple_earning_days')->default(14);
        });

        Schema::table('campaign_ripple_details', function (Blueprint $table): void {
            $table->boolean('auto_close_at_deadline')->default(false);
            $table->timestamp('earning_ends_at')->nullable();
            $table->timestamp('review_reminder_sent_at')->nullable();
            $table->decimal('closing_refund_amount', 10, 2)->nullable();
            $table->timestamp('closing_refunded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('campaign_ripple_details', function (Blueprint $table): void {
            $table->dropColumn([
                'auto_close_at_deadline',
                'earning_ends_at',
                'review_reminder_sent_at',
                'closing_refund_amount',
                'closing_refunded_at',
            ]);
        });

        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn('ripple_earning_days');
        });
    }
};
