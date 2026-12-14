<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaign_applications', function (Blueprint $table): void {
            $table->decimal('proposed_rate', 10, 2)->nullable()->after('pitch');
            $table->string('variant_preference', 255)->nullable()->after('proposed_rate');
        });

        Schema::table('product_fulfillments', function (Blueprint $table): void {
            $table->string('variant_preference', 255)->nullable()->after('request_note');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_applications', function (Blueprint $table): void {
            $table->dropColumn(['proposed_rate', 'variant_preference']);
        });

        Schema::table('product_fulfillments', function (Blueprint $table): void {
            $table->dropColumn('variant_preference');
        });
    }
};
