<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            if (!Schema::hasColumn('invoice_payments', 'is_checked')) {
                $table->boolean('is_checked')->default(false)->after('notes');
            }
            if (!Schema::hasColumn('invoice_payments', 'checked_at')) {
                $table->timestamp('checked_at')->nullable()->after('is_checked');
            }
            if (!Schema::hasColumn('invoice_payments', 'checked_by')) {
                $table->string('checked_by')->nullable()->after('checked_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            $cols = array_filter(['is_checked', 'checked_at', 'checked_by'], fn ($c) => Schema::hasColumn('invoice_payments', $c));
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
