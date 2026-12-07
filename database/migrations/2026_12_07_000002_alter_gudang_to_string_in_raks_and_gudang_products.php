<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            if (Schema::hasTable('raks') && Schema::hasColumn('raks', 'gudang')) {
                DB::statement("ALTER TABLE raks MODIFY COLUMN gudang VARCHAR(100) NOT NULL DEFAULT 'js'");
            }
            if (Schema::hasTable('gudang_products') && Schema::hasColumn('gudang_products', 'gudang_type')) {
                DB::statement("ALTER TABLE gudang_products MODIFY COLUMN gudang_type VARCHAR(100) NOT NULL DEFAULT 'JS'");
            }
        }
    }

    public function down(): void
    {
        // Keep VARCHAR to avoid data loss on custom warehouse names
    }
};
