<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creator_highlights', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('creator_profile_id')
                ->constrained('creator_profiles')
                ->cascadeOnDelete();
            $table->string('source', 20); // 'entry' or 'platform'
            $table->string('source_id', 64);
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['creator_profile_id', 'source', 'source_id'], 'creator_highlights_unique_item');
            $table->index(['creator_profile_id', 'position'], 'creator_highlights_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creator_highlights');
    }
};
