<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Records when the creator accepted the free-product terms on a Pitch
     * application, so the fulfillment created on approval carries a real
     * acceptance time instead of the brand's approval time.
     */
    public function up(): void
    {
        Schema::table('campaign_applications', function (Blueprint $table): void {
            $table->timestamp('product_terms_accepted_at')->nullable()->after('variant_preference');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_applications', function (Blueprint $table): void {
            $table->dropColumn('product_terms_accepted_at');
        });
    }
};
