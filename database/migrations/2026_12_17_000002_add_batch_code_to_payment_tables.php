<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('supplier_po_payments') && !Schema::hasColumn('supplier_po_payments', 'batch_code')) {
            Schema::table('supplier_po_payments', function (Blueprint $table) {
                $table->string('batch_code', 50)->nullable()->index()->after('payment_number');
            });
        }

        if (Schema::hasTable('invoice_payments') && !Schema::hasColumn('invoice_payments', 'batch_code')) {
            Schema::table('invoice_payments', function (Blueprint $table) {
                $table->string('batch_code', 50)->nullable()->index()->after('payment_number');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('supplier_po_payments') && Schema::hasColumn('supplier_po_payments', 'batch_code')) {
            Schema::table('supplier_po_payments', function (Blueprint $table) {
                $table->dropIndex(['batch_code']);
                $table->dropColumn('batch_code');
            });
        }

        if (Schema::hasTable('invoice_payments') && Schema::hasColumn('invoice_payments', 'batch_code')) {
            Schema::table('invoice_payments', function (Blueprint $table) {
                $table->dropIndex(['batch_code']);
                $table->dropColumn('batch_code');
            });
        }
    }
};
