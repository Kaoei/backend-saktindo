<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('in_bounds')) {
            Schema::table('in_bounds', function (Blueprint $table) {
                if (Schema::hasColumn('in_bounds', 'created_by')) {
                    $table->string('created_by', 50)->nullable()->change();
                } else {
                    $table->string('created_by', 50)->nullable()->after('checked_by')->index();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('in_bounds') && Schema::hasColumn('in_bounds', 'created_by')) {
            Schema::table('in_bounds', function (Blueprint $table) {
                $table->unsignedBigInteger('created_by')->nullable()->change();
            });
        }
    }
};
