<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE master_customers MODIFY COLUMN tipe_customer VARCHAR(100) NOT NULL DEFAULT 'perusahaan'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE master_customers MODIFY COLUMN tipe_customer ENUM('perorangan', 'perusahaan') NOT NULL DEFAULT 'perusahaan'");
        }
    }
};
