<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('in_bounds', function (Blueprint $table) {
            if (!Schema::hasColumn('in_bounds', 'is_checked')) {
                $table->boolean('is_checked')->default(false)->after('status');
            }
            if (!Schema::hasColumn('in_bounds', 'checked_at')) {
                $table->timestamp('checked_at')->nullable()->after('is_checked');
            }
            if (!Schema::hasColumn('in_bounds', 'checked_by')) {
                $table->string('checked_by')->nullable()->after('checked_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('in_bounds', function (Blueprint $table) {
            $cols = [];
            foreach (['is_checked', 'checked_at', 'checked_by'] as $col) {
                if (Schema::hasColumn('in_bounds', $col)) {
                    $cols[] = $col;
                }
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
