<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the `product_reimbursement` payout type and nullable unique link to
 * `product_purchase_claims` plus funding source link to `product_fundings`.
 * Follows the tested PostgreSQL/SQLite enum-extension pattern from referral bonuses.
 */
return new class extends Migration
{
    private const array PRIOR_TYPES = [
        'contest_prize',
        'contest_runner_up',
        'ripple_initial_fee',
        'ripple_milestone',
        'pitch_payment',
        'referral_bonus',
    ];

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver !== 'pgsql') {
            Schema::table('payouts', function (Blueprint $table): void {
                $table->enum('payout_type', [...self::PRIOR_TYPES, 'product_reimbursement'])->change();
            });
        } else {
            $this->replacePostgresPayoutTypeConstraint([...self::PRIOR_TYPES, 'product_reimbursement']);
        }

        Schema::table('payouts', function (Blueprint $table): void {
            $table->foreignUlid('product_claim_id')
                ->nullable()
                ->unique()
                ->after('referral_id')
                ->constrained('product_purchase_claims')
                ->nullOnDelete();

            $table->foreignUlid('product_funding_id')
                ->nullable()
                ->after('product_claim_id')
                ->constrained('product_fundings')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('payouts')->where('payout_type', 'product_reimbursement')->exists()) {
            throw new RuntimeException('Cannot remove product reimbursement payout support while product reimbursement payouts exist.');
        }

        Schema::table('payouts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_funding_id');
            $table->dropConstrainedForeignId('product_claim_id');
        });

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            $this->replacePostgresPayoutTypeConstraint(self::PRIOR_TYPES);
        } else {
            Schema::table('payouts', function (Blueprint $table): void {
                $table->enum('payout_type', self::PRIOR_TYPES)->change();
            });
        }
    }

    /**
     * @param  list<string>  $types
     */
    private function replacePostgresPayoutTypeConstraint(array $types): void
    {
        DB::unprepared(<<<'SQL'
            DO $$
            DECLARE constraint_name text;
            BEGIN
                FOR constraint_name IN
                    SELECT constraint_row.conname
                    FROM pg_constraint AS constraint_row
                    JOIN pg_attribute AS column_row
                      ON column_row.attrelid = constraint_row.conrelid
                     AND column_row.attnum = ANY(constraint_row.conkey)
                    WHERE constraint_row.conrelid = 'payouts'::regclass
                      AND constraint_row.contype = 'c'
                      AND column_row.attname = 'payout_type'
                LOOP
                    EXECUTE format('ALTER TABLE payouts DROP CONSTRAINT %I', constraint_name);
                END LOOP;
            END
            $$;
            SQL);

        $allowedTypes = implode("', '", $types);

        DB::statement(
            "ALTER TABLE payouts ADD CONSTRAINT payouts_payout_type_check CHECK (payout_type IN ('{$allowedTypes}'))"
        );
    }
};
