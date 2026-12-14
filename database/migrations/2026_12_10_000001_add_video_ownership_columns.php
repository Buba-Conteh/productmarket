<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brand video ownership.
 *
 * - campaigns.ad_usage_rights: the brand asks for full ownership of the video
 *   (download + use as organic posts / paid ads) once the deal completes.
 * - entries.usage_rights_accepted_at: the creator agreed to that at submission.
 * - entries.rights_transferred_at: ownership passed to the brand (set when the
 *   creator's payout for the entry is created).
 *
 * Additive only — existing campaigns default to no ad usage rights.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campaigns', function (Blueprint $table) {
            $table->boolean('ad_usage_rights')->default(false)->after('max_creators');
        });

        Schema::table('entries', function (Blueprint $table) {
            $table->timestamp('usage_rights_accepted_at')->nullable()->after('requirements_acknowledged');
            $table->timestamp('rights_transferred_at')->nullable()->after('usage_rights_accepted_at');
            $table->index('rights_transferred_at');
        });
    }

    public function down(): void
    {
        Schema::table('entries', function (Blueprint $table) {
            $table->dropIndex(['rights_transferred_at']);
            $table->dropColumn(['usage_rights_accepted_at', 'rights_transferred_at']);
        });

        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn('ad_usage_rights');
        });
    }
};
