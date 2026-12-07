<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('sales_orders', 'faktur_number')) {
            Schema::table('sales_orders', function (Blueprint $table) {
                $table->string('faktur_number', 64)->nullable()->after('sales_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sales_orders', 'faktur_number')) {
            Schema::table('sales_orders', function (Blueprint $table) {
                $table->dropColumn('faktur_number');
            });
        }
    }
};
