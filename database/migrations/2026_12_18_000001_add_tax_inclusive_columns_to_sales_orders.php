<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_orders') && !Schema::hasColumn('sales_orders', 'is_tax_inclusive')) {
            Schema::table('sales_orders', function (Blueprint $table) {
                $table->boolean('is_tax_inclusive')->default(false)->after('tax_amount');
            });
        }

        if (Schema::hasTable('sales_order_items') && !Schema::hasColumn('sales_order_items', 'inclusive_unit_price')) {
            Schema::table('sales_order_items', function (Blueprint $table) {
                $table->decimal('inclusive_unit_price', 15, 2)->nullable()->after('unit_price');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sales_order_items') && Schema::hasColumn('sales_order_items', 'inclusive_unit_price')) {
            Schema::table('sales_order_items', function (Blueprint $table) {
                $table->dropColumn('inclusive_unit_price');
            });
        }

        if (Schema::hasTable('sales_orders') && Schema::hasColumn('sales_orders', 'is_tax_inclusive')) {
            Schema::table('sales_orders', function (Blueprint $table) {
                $table->dropColumn('is_tax_inclusive');
            });
        }
    }
};
