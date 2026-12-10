<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            if (Schema::hasTable('gudang_products') && Schema::hasColumn('gudang_products', 'qty')) {
                DB::statement('ALTER TABLE gudang_products MODIFY COLUMN qty INT NOT NULL DEFAULT 0');
            }
        }
    }

    public function down(): void
    {
        // Keep signed INT to avoid truncating negative oversold stock balances
    }
};
