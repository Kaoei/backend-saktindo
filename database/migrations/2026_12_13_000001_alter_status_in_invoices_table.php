<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoices') && Schema::hasColumn('invoices', 'status')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->string('status', 30)->default('draft')->change();
            });
        }
    }

    public function down(): void
    {
        // Keep string type on down to avoid truncating existing 'partial' or 'cancelled' rows.
    }
};
