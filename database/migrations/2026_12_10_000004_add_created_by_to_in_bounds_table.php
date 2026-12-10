<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('in_bounds', function (Blueprint $table) {
            if (!Schema::hasColumn('in_bounds', 'created_by')) {
                $table->unsignedBigInteger('created_by')->nullable()->after('checked_by')->index();
            }
            if (!Schema::hasColumn('in_bounds', 'pic_name')) {
                $table->string('pic_name')->nullable()->after('created_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('in_bounds', function (Blueprint $table) {
            $cols = [];
            foreach (['created_by', 'pic_name'] as $col) {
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
