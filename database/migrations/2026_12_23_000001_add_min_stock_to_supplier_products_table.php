<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('supplier_products')) {
            return;
        }

        if (!Schema::hasColumn('supplier_products', 'min_stock')) {
            Schema::table('supplier_products', function (Blueprint $table) {
                $table->unsignedInteger('min_stock')->default(50)->after('minimum_order_qty');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('supplier_products') && Schema::hasColumn('supplier_products', 'min_stock')) {
            Schema::table('supplier_products', function (Blueprint $table) {
                $table->dropColumn('min_stock');
            });
        }
    }
};
