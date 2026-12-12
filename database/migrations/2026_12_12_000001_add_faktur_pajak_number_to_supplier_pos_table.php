<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('supplier_pos') && !Schema::hasColumn('supplier_pos', 'faktur_pajak_number')) {
            Schema::table('supplier_pos', function (Blueprint $table) {
                $table->string('faktur_pajak_number', 100)->nullable()->index()->after('reference_number');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('supplier_pos') && Schema::hasColumn('supplier_pos', 'faktur_pajak_number')) {
            Schema::table('supplier_pos', function (Blueprint $table) {
                $table->dropColumn('faktur_pajak_number');
            });
        }
    }
};
