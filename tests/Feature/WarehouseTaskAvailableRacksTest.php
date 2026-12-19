<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\Invoice;
use App\Models\Master_customer;
use App\Models\Rak;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\WarehouseTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseTaskAvailableRacksTest extends TestCase
{
    use RefreshDatabase;

    public function test_warehouse_task_edit_shows_available_storage_racks_per_item(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'name' => 'Super Admin',
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-WT-01',
            'name' => 'PT. MASKO INDONESIA',
            'status' => 'active',
        ]);

        $productWithStock = SupplierProduct::create([
            'id' => 'SPR-202612-2526',
            'supplier_id' => $supplier->id,
            'item_name' => 'DURADUS 220X150X75 [CREAM] MASKO',
            'sku' => 'MSK-DUR-220',
            'unit' => 'pcs',
            'last_purchase_price' => 25000,
            'status' => 'active',
        ]);

        $productNoStock = SupplierProduct::create([
            'id' => 'SPR-202612-2527',
            'supplier_id' => $supplier->id,
            'item_name' => 'KABEL NYM 2X1.5',
            'sku' => 'KBL-NYM-215',
            'unit' => 'roll',
            'last_purchase_price' => 150000,
            'status' => 'active',
        ]);

        $rack1 = Rak::create(['rak_kode' => 'R-A01', 'location' => 'Lantai 1', 'gudang' => 'js']);
        $rack2 = Rak::create(['rak_kode' => 'R-B02', 'location' => 'Lantai 2', 'gudang' => 'sjb']);
        $rackEmpty = Rak::create(['rak_kode' => 'R-Z99', 'location' => 'Kosong', 'gudang' => 'js']);

        GudangProduct::create([
            'id' => GudangProduct::generateId($productWithStock->sku),
            'supplier_product_id' => $productWithStock->id,
            'rack_id' => $rack1->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 12,
            'price' => 25000,
            'status' => 'stored',
        ]);
        GudangProduct::create([
            'id' => GudangProduct::generateId($productWithStock->sku . 'B'),
            'supplier_product_id' => $productWithStock->id,
            'rack_id' => $rack2->rak_kode,
            'gudang_type' => 'SJB',
            'qty' => 4,
            'price' => 25000,
            'status' => 'stored',
        ]);
        GudangProduct::create([
            'id' => GudangProduct::generateId($productWithStock->sku . 'E'),
            'supplier_product_id' => $productWithStock->id,
            'rack_id' => $rackEmpty->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 0,
            'price' => 25000,
            'status' => 'stored',
        ]);

        $customer = Master_customer::create(['nama_customer' => 'TOKO SINAR JAYA']);

        $invoice = Invoice::create([
            'id' => 'INV-WT-01',
            'invoice_number' => 'C-2026-12-0151',
            'invoice_date' => '2026-12-18',
            'subtotal' => 275000,
            'tax_amount' => 0,
            'grand_total' => 275000,
            'paid_amount' => 0,
            'outstanding_amount' => 275000,
            'status' => 'outstanding',
        ]);

        $so = SalesOrder::create([
            'customer_id' => $customer->id,
            'invoice_id' => $invoice->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-WT-01',
            'order_date' => '2026-12-18',
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'subtotal' => 275000,
            'grand_total' => 275000,
        ]);

        $item1 = SalesOrderItem::create([
            'sales_order_id' => $so->id,
            'product_code' => $productWithStock->id,
            'product_name' => $productWithStock->item_name,
            'rack_id' => null,
            'unit' => 'pcs',
            'quantity' => 5,
            'unit_price' => 25000,
            'line_total' => 125000,
        ]);

        SalesOrderItem::create([
            'sales_order_id' => $so->id,
            'product_code' => $productNoStock->sku,
            'product_name' => $productNoStock->item_name,
            'rack_id' => null,
            'unit' => 'roll',
            'quantity' => 1,
            'unit_price' => 150000,
            'line_total' => 150000,
        ]);

        $task = WarehouseTask::create([
            'id' => WarehouseTask::generateId(),
            'sales_order_id' => $so->id,
            'invoice_id' => $invoice->id,
            'status' => 'waiting',
        ]);

        // Edit page shows Rak Penyimpanan Tersedia column + clickable rack buttons with stock qty
        $response = $this->actingAs($admin)->get(route('warehouse-task.edit', $task->id));
        $response->assertOk()
            ->assertSee('Rak Penyimpanan Tersedia')
            ->assertSee('data-rack-kode="R-A01"', false)
            ->assertSee('(12)')
            ->assertSee('data-rack-kode="R-B02"', false)
            ->assertSee('(4)')
            ->assertDontSee('data-rack-kode="R-Z99"', false)
            ->assertSee('Belum ada stok di rak')
            ->assertSee('Stok: 12');

        // Print view renders available racks when item rack_id is null
        $printHtml = view('warehouse-task.print', [
            'warehouseTask' => $task->fresh(['salesOrder.items', 'salesOrder.creator', 'invoice.salesOrders.items']),
            'availableRacksByItem' => [
                $item1->id => [
                    ['rack_id' => 'R-A01', 'gudang' => 'JS', 'location' => 'Lantai 1', 'qty' => 12],
                    ['rack_id' => 'R-B02', 'gudang' => 'SJB', 'location' => 'Lantai 2', 'qty' => 4],
                ],
            ],
        ])->render();
        $this->assertStringContainsString('R-A01 (12), R-B02 (4)', $printHtml);

        $this->actingAs($admin)->get(route('warehouse-task.print', $task->id))->assertOk();
    }
}
