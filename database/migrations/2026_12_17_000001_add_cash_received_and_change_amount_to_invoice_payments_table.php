<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('invoice_payments')) {
            return;
        }

        Schema::table('invoice_payments', function (Blueprint $table) {
            if (!Schema::hasColumn('invoice_payments', 'cash_received')) {
                $table->decimal('cash_received', 18, 2)->nullable()->after('amount');
            }
            if (!Schema::hasColumn('invoice_payments', 'change_amount')) {
                $table->decimal('change_amount', 18, 2)->nullable()->after('cash_received');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('invoice_payments')) {
            return;
        }

        Schema::table('invoice_payments', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['cash_received', 'change_amount'],
                fn (string $col) => Schema::hasColumn('invoice_payments', $col)
            ));

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
