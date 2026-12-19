<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('returs')) {
            // Make sales_order_id nullable safely on both MySQL/MariaDB and SQLite
            $driver = DB::getDriverName();
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $dbName = DB::getDatabaseName();
                $fkRows = DB::select(
                    "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
                     WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'returs'
                       AND COLUMN_NAME = 'sales_order_id' AND REFERENCED_TABLE_NAME IS NOT NULL",
                    [$dbName]
                );
                foreach ($fkRows as $row) {
                    $fkName = $row->CONSTRAINT_NAME;
                    DB::statement("ALTER TABLE `returs` DROP FOREIGN KEY `{$fkName}`");
                }
                DB::statement("ALTER TABLE `returs` MODIFY `sales_order_id` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
                DB::statement("ALTER TABLE `returs` ADD CONSTRAINT `returs_sales_order_id_foreign` FOREIGN KEY (`sales_order_id`) REFERENCES `sales_orders`(`id`) ON DELETE SET NULL");
            } else {
                Schema::table('returs', function (Blueprint $table) {
                    $table->string('sales_order_id')->nullable()->change();
                });
            }

            Schema::table('returs', function (Blueprint $table) {
                if (!Schema::hasColumn('returs', 'retur_type')) {
                    $table->string('retur_type', 20)->default('sales')->index()->after('id');
                }
                if (!Schema::hasColumn('returs', 'supplier_po_id')) {
                    $table->string('supplier_po_id', 30)->nullable()->index()->after('sales_order_id');
                }
                if (!Schema::hasColumn('returs', 'supplier_id')) {
                    $table->string('supplier_id', 30)->nullable()->index()->after('supplier_po_id');
                }
                if (!Schema::hasColumn('returs', 'customer_id')) {
                    $table->string('customer_id', 30)->nullable()->index()->after('supplier_id');
                }
                if (!Schema::hasColumn('returs', 'party_name')) {
                    $table->string('party_name')->nullable()->after('customer_id');
                }
                if (!Schema::hasColumn('returs', 'reference_number')) {
                    $table->string('reference_number', 100)->nullable()->index()->after('party_name');
                }
                if (!Schema::hasColumn('returs', 'total_amount')) {
                    $table->decimal('total_amount', 15, 2)->default(0)->after('status');
                }
                if (!Schema::hasColumn('returs', 'stock_synced')) {
                    $table->boolean('stock_synced')->default(false)->after('total_amount');
                }
                if (!Schema::hasColumn('returs', 'created_by')) {
                    $table->string('created_by', 50)->nullable()->after('stock_synced');
                }
                if (!Schema::hasColumn('returs', 'pic_name')) {
                    $table->string('pic_name', 150)->nullable()->after('created_by');
                }
            });
        }

        if (!Schema::hasTable('retur_items')) {
            Schema::create('retur_items', function (Blueprint $table) {
                $table->id();
                $table->string('retur_id', 255)->index();
                $table->string('supplier_product_id', 30)->nullable()->index();
                $table->string('product_code', 100)->nullable();
                $table->string('product_name');
                $table->string('unit', 30)->default('pcs');
                $table->integer('qty')->default(1);
                $table->string('condition', 20)->default('good'); // good, damaged
                $table->string('rack_id', 50)->nullable()->index();
                $table->decimal('unit_price', 15, 2)->default(0);
                $table->decimal('subtotal', 15, 2)->default(0);
                $table->string('reason', 255)->nullable();
                $table->timestamps();

                $table->foreign('retur_id')
                    ->references('id')
                    ->on('returs')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('retur_items');

        if (Schema::hasTable('returs')) {
            Schema::table('returs', function (Blueprint $table) {
                $cols = [
                    'retur_type',
                    'supplier_po_id',
                    'supplier_id',
                    'customer_id',
                    'party_name',
                    'reference_number',
                    'total_amount',
                    'stock_synced',
                    'created_by',
                    'pic_name',
                ];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('returs', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
