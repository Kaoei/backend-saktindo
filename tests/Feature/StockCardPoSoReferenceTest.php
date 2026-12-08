<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\InBound;
use App\Models\Invoice;
use App\Models\OutBound;
use App\Models\Rak;
use App\Models\SalesOrder;
use App\Models\StockMutation;
use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\WarehouseTask;
use App\Services\StockSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockCardPoSoReferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbound_uses_po_number_and_outbound_uses_so_number_in_stock_card(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $this->actingAs($user);

        $supplier = Supplier::create([
            'name' => 'ZENATA NOVA',
            'status' => 'active',
        ]);

        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'item_name' => 'HBR3D OMBAK 50W CDL HANNOCHS',
            'sku' => 'HBR-3D-50-W-P-OMB',
            'last_purchase_price' => 128639,
        ]);

        $rack = Rak::create([
            'rak_kode' => 'R1-A',
            'location' => 'Gudang Utama',
            'gudang' => 'js',
        ]);

        $po = SupplierPO::create([
            'id' => SupplierPO::generateId(),
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0013',
            'order_date' => '2026-12-03',
            'status' => 'received',
            'subtotal' => 1286390,
            'total_amount' => 1286390,
        ]);

        $inbound = InBound::create([
            'id' => 'INB-000161',
            'supplier_id' => $supplier->id,
            'supplier_product_id' => $product->id,
            'supplier_po_id' => $po->id,
            'qty_received' => 10,
            'qty_damaged' => 0,
            'qty_missing' => 0,
            'hpp' => 128639,
            'received_date' => '2026-12-03',
            'status' => 'received',
        ]);

        $gp = StockSyncService::storeInboundToRack($inbound, $rack->rak_kode);

        $this->assertDatabaseHas('stock_mutations', [
            'reference_type' => 'inbound',
            'reference_id' => 'INB-000161',
            'reference_number' => 'P-26/12/0013',
        ]);

        $so = SalesOrder::create([
            'customer_name' => 'Toko Test',
            'customer_po_number' => 'PO-CUST-001',
            'order_date' => '2026-12-08',
            'sales_type' => 'normal',
            'toko' => 'JS',
            'order_status' => 'invoiced',
            'subtotal' => 500000,
            'grand_total' => 500000,
        ]);

        $invoice = Invoice::create([
            'sales_order_id' => $so->id,
            'invoice_number' => 'INV-202612-0001',
            'customer_name' => 'Toko Test',
            'invoice_date' => '2026-12-08',
            'subtotal' => 500000,
            'grand_total' => 500000,
            'payment_status' => 'unpaid',
            'toko' => 'JS',
        ]);

        $task = WarehouseTask::create([
            'id' => WarehouseTask::generateId(),
            'sales_order_id' => $so->id,
            'invoice_id' => $invoice->id,
            'toko' => 'js',
            'task_type' => 'warehouse',
            'status' => 'completed',
        ]);

        $this->post(route('outbound.store'), [
            'warehouse_task_id' => $task->id,
            'gudang_product_id' => $gp->id,
            'qty' => 4,
            'outbound_date' => '2026-12-08',
            'delivery_type' => 'full',
            'note' => 'Pengiriman SO',
        ])->assertRedirect(route('outbound.index'));

        $outbound = OutBound::firstOrFail();

        $this->assertDatabaseHas('stock_mutations', [
            'reference_type' => 'outbound',
            'reference_id' => $outbound->id,
            'reference_number' => $so->id,
        ]);

        // Simulate legacy rows still storing INB-**** and OUT-**** in DB
        StockMutation::where('reference_type', 'inbound')
            ->where('reference_id', $inbound->id)
            ->update(['reference_number' => 'INB-000161']);
        StockMutation::where('reference_type', 'outbound')
            ->where('reference_id', $outbound->id)
            ->update(['reference_number' => $outbound->id]);

        // Kartu Stok index should display PO number and SO number instead of INB-/OUT-
        $this->get(route('stock-cards.index', ['product_id' => $product->id]))
            ->assertOk()
            ->assertSee('P-26/12/0013')
            ->assertSee($so->id)
            ->assertDontSee('INB-000161')
            ->assertDontSee($outbound->id);

        // Kartu Stok print should also display PO number and SO number
        $this->get(route('stock-cards.print', ['product_id' => $product->id]))
            ->assertOk()
            ->assertSee('P-26/12/0013')
            ->assertSee($so->id)
            ->assertDontSee('INB-000161')
            ->assertDontSee($outbound->id);
    }
}
