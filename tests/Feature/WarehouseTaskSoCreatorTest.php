<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\Master_customer;
use App\Models\OutBound;
use App\Models\Rak;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\WarehouseTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseTaskSoCreatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_so_creator_name_is_saved_and_displayed_in_warehouse_task_and_print_views(): void
    {
        $salesUser = User::factory()->create([
            'name' => 'Budi Santoso Sales',
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $gudangUser = User::factory()->create([
            'name' => 'Agus Gudang',
            'role' => User::ROLE_GUDANG,
        ]);

        $customer = Master_customer::create([
            'nama_customer' => 'PT Maju Jaya',
            'email' => 'maju@example.com',
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-000001',
            'name' => 'PT Supplier Utama',
        ]);

        $product = SupplierProduct::create([
            'id' => 'SP-000001',
            'supplier_id' => $supplier->id,
            'item_name' => 'Lampu Downlight 18W',
            'sku' => 'DL-18W',
            'last_purchase_price' => 50000,
            'unit' => 'pcs',
        ]);

        $rak = Rak::create([
            'rak_kode' => 'A-01',
            'location' => 'Lantai 1',
            'gudang' => 'js',
        ]);

        $gp = GudangProduct::create([
            'id' => 'GP-000001',
            'supplier_product_id' => $product->id,
            'rack_id' => $rak->rak_kode,
            'qty' => 25,
            'gudang_type' => 'js',
        ]);

        // 1. Create invoiced SO as Budi Santoso Sales
        $this->actingAs($salesUser)->post(route('sales-finance.store'), [
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-CREATOR-001',
            'order_date' => '2026-12-10',
            'order_status' => 'invoice',
            'sales_type' => 'js',
            'apply_ppn' => 0,
            'items' => [
                [
                    'product_code' => $product->id,
                    'product_name' => $product->item_name,
                    'rack_id' => $rak->rak_kode,
                    'unit' => 'pcs',
                    'quantity' => 3,
                    'unit_price' => 75000,
                    'discount_1' => 0,
                ],
            ],
        ])->assertRedirect();

        $so = SalesOrder::where('customer_po_number', 'PO-CREATOR-001')->firstOrFail();
        $this->assertEquals($salesUser->id, $so->created_by);

        $task = WarehouseTask::where('sales_order_id', $so->id)->firstOrFail();

        // 2. Gudang user sees Pembuat SO on Warehouse Task index & edit page
        $this->actingAs($gudangUser)
            ->get(route('warehouse-task.index'))
            ->assertOk()
            ->assertSee('Budi Santoso Sales');

        $this->actingAs($gudangUser)
            ->get(route('warehouse-task.edit', $task->id))
            ->assertOk()
            ->assertSee('Budi Santoso Sales');

        // 3. Warehouse Task print Blade & PDF endpoint render Pembuat SO
        $task->load(['salesOrder.items', 'salesOrder.creator', 'invoice.salesOrders.creator']);
        $printHtml = view('warehouse-task.print', ['warehouseTask' => $task])->render();
        $this->assertStringContainsString('Pembuat SO', $printHtml);
        $this->assertStringContainsString('Budi Santoso Sales', $printHtml);

        $this->actingAs($gudangUser)
            ->get(route('warehouse-task.print', $task->id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // 4. Outbound print Blade also renders Pembuat SO
        $outbound = OutBound::create([
            'id' => OutBound::generateId(),
            'warehouse_task_id' => $task->id,
            'gudang_product_id' => $gp->id,
            'qty' => 3,
            'outbound_date' => '2026-12-10',
            'delivery_type' => 'full',
            'status' => 'completed',
        ]);
        $outbound->load([
            'warehouseTask.salesOrder.creator',
            'warehouseTask.invoice.salesOrders.creator',
            'warehouseTask.invoice.deliveryNote',
            'gudangProduct.supplierProduct',
            'gudangProduct.rack',
        ]);

        $outboundPrintHtml = view('outbound.print', ['outBound' => $outbound])->render();
        $this->assertStringContainsString('Budi Santoso Sales', $outboundPrintHtml);
    }
}
