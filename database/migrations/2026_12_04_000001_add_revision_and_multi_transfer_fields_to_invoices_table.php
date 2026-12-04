<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                if (!Schema::hasColumn('invoices', 'is_revised')) {
                    $table->boolean('is_revised')->default(false)->index()->after('status');
                }
                if (!Schema::hasColumn('invoices', 'revision_count')) {
                    $table->unsignedInteger('revision_count')->default(0)->after('is_revised');
                }
                if (!Schema::hasColumn('invoices', 'revised_at')) {
                    $table->dateTime('revised_at')->nullable()->after('revision_count');
                }
                if (!Schema::hasColumn('invoices', 'revised_by')) {
                    $table->string('revised_by', 100)->nullable()->after('revised_at');
                }
                if (!Schema::hasColumn('invoices', 'revision_note')) {
                    $table->text('revision_note')->nullable()->after('revised_by');
                }
                if (!Schema::hasColumn('invoices', 'transferred_from_invoice_numbers')) {
                    $table->text('transferred_from_invoice_numbers')->nullable()->after('transferred_from_invoice_number');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                $columns = [
                    'is_revised',
                    'revision_count',
                    'revised_at',
                    'revised_by',
                    'revision_note',
                    'transferred_from_invoice_numbers',
                ];
                foreach ($columns as $column) {
                    if (Schema::hasColumn('invoices', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
