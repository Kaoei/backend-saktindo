<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\InBound;
use App\Models\Invoice;
use App\Models\Master_customer;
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

    public function test_invoiced_sales_order_auto_deducts_stock_records_stock_card_and_handles_edit_and_delete(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $this->actingAs($user);

        $supplier = Supplier::create([
            'name' => 'Supplier Test SO',
            'status' => 'active',
        ]);

        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'item_name' => 'LAMPU TEST AUTO DEDUCT',
            'sku' => 'LMP-AUTO-001',
            'last_purchase_price' => 50000,
        ]);

        $rack = Rak::create([
            'rak_kode' => 'R2-B',
            'location' => 'Gudang JS',
            'gudang' => 'js',
        ]);

        $gp = GudangProduct::create([
            'id' => GudangProduct::generateId($product->sku),
            'supplier_product_id' => $product->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 20,
            'price' => 50000,
            'discount' => 0,
            'status' => 'stored',
        ]);

        $customer = Master_customer::create([
            'nama_customer' => 'Toko Maju',
            'tipe_customer' => 'Toko',
            'status' => 'active',
        ]);

        // 1. Create SO directly with status invoice -> auto-deducts 6 pcs & records Kartu Stok with SO number
        $this->post(route('sales-finance.store'), [
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'CUST-PO-001',
            'order_date' => '2026-12-08',
            'sales_type' => 'js',
            'order_status' => 'invoice',
            'items' => [[
                'product_code' => $product->id,
                'product_name' => $product->item_name,
                'rack_id' => $rack->rak_kode,
                'unit' => 'pcs',
                'quantity' => 6,
                'unit_price' => 75000,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $so = SalesOrder::latest('created_at')->firstOrFail();
        $gp->refresh();
        $this->assertEquals(14, (int) $gp->qty);

        $this->assertDatabaseHas('stock_mutations', [
            'supplier_product_id' => $product->id,
            'mutation_type' => 'outbound',
            'reference_type' => 'sales_order',
            'reference_id' => $so->id,
            'reference_number' => $so->id,
            'qty_out' => 6,
        ]);

        // Verify Kartu Stok UI shows the SO number as Barang Keluar
        $this->get(route('stock-cards.index', ['product_id' => $product->id]))
            ->assertOk()
            ->assertSee($so->id)
            ->assertSee('Barang Keluar');

        // 2. Edit invoiced SO qty 6 -> 9 (delta +3) -> stock becomes 11
        $this->put(route('sales-finance.update', $so), [
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'CUST-PO-001',
            'order_date' => '2026-12-08',
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'items' => [[
                'product_code' => $product->id,
                'product_name' => $product->item_name,
                'rack_id' => $rack->rak_kode,
                'unit' => 'pcs',
                'quantity' => 9,
                'unit_price' => 75000,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $gp->refresh();
        $this->assertEquals(11, (int) $gp->qty);

        // 3. Edit invoiced SO qty 9 -> 4 (delta -5) -> stock becomes 16
        $this->put(route('sales-finance.update', $so), [
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'CUST-PO-001',
            'order_date' => '2026-12-08',
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'items' => [[
                'product_code' => $product->id,
                'product_name' => $product->item_name,
                'rack_id' => $rack->rak_kode,
                'unit' => 'pcs',
                'quantity' => 4,
                'unit_price' => 75000,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $gp->refresh();
        $this->assertEquals(16, (int) $gp->qty);

        // 4. Delete invoiced SO -> restores remaining 4 pcs back to 20
        $this->delete(route('sales-finance.destroy', $so))
            ->assertRedirect(route('sales-finance.index'));

        $gp->refresh();
        $this->assertEquals(20, (int) $gp->qty);
        $this->assertDatabaseHas('stock_mutations', [
            'supplier_product_id' => $product->id,
            'reference_type' => 'sales_order_reversal',
            'reference_id' => $so->id,
            'reference_number' => 'REV-' . $so->id,
            'qty_in' => 4,
        ]);
    }

    public function test_completing_warehouse_task_syncs_stock_and_kartu_stok_idempotently(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $this->actingAs($admin);

        $supplier = Supplier::create(['name' => 'Sup Task', 'status' => 'active']);
        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'item_name' => 'LED BULB TEST TASK',
            'sku' => 'LED-TASK-001',
            'last_purchase_price' => 25000,
        ]);
        $rack = Rak::create(['rak_kode' => 'L4-T', 'location' => 'Lantai 4', 'gudang' => 'js']);
        $gp = GudangProduct::create([
            'id' => GudangProduct::generateId($product->sku),
            'supplier_product_id' => $product->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 22,
            'price' => 25000,
            'discount' => 0,
            'status' => 'stored',
        ]);

        // Legacy SO created before auto-deduct existed (no StockMutation yet)
        $so = SalesOrder::create([
            'customer_name' => 'Toko Nearby',
            'customer_po_number' => 'TT-PO-001',
            'order_date' => '2026-12-07',
            'sales_type' => 'nearby_store',
            'toko' => 'sjb',
            'order_status' => 'invoiced',
            'subtotal' => 100000,
            'grand_total' => 100000,
        ]);
        $so->items()->create([
            'product_code' => $product->id,
            'product_name' => $product->item_name,
            'rack_id' => $rack->rak_kode,
            'unit' => 'pcs',
            'quantity' => 4,
            'unit_price' => 25000,
            'line_total' => 100000,
        ]);

        $invoice = Invoice::create([
            'sales_order_id' => $so->id,
            'invoice_number' => 'TT-26120001',
            'invoice_date' => '2026-12-07',
            'subtotal' => 100000,
            'grand_total' => 100000,
            'status' => 'outstanding',
        ]);

        $task = WarehouseTask::create([
            'id' => WarehouseTask::generateId(),
            'sales_order_id' => $so->id,
            'invoice_id' => $invoice->id,
            'toko' => 'sjb',
            'task_type' => 'warehouse',
            'status' => 'process',
        ]);

        $this->patch(route('warehouse-task.complete', $task))
            ->assertRedirect();

        $gp->refresh();
        $this->assertEquals(18, (int) $gp->qty);
        $this->assertDatabaseHas('stock_mutations', [
            'supplier_product_id' => $product->id,
            'mutation_type' => 'outbound',
            'reference_type' => 'sales_order',
            'reference_id' => $so->id,
            'reference_number' => $so->id,
            'qty_out' => 4,
        ]);

        // Updating completed task again must NOT double-deduct
        $this->put(route('warehouse-task.update', $task), [
            'sales_order_id' => $so->id,
            'invoice_id' => $invoice->id,
            'status' => 'completed',
            'note' => 'Updated note',
        ])->assertRedirect(route('warehouse-task.index'));

        $gp->refresh();
        $this->assertEquals(18, (int) $gp->qty);
    }

    public function test_stock_adjustment_is_super_admin_only_and_updates_stock_and_kartu_stok(): void
    {
        $gudangUser = User::factory()->create(['role' => User::ROLE_GUDANG]);
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $supplier = Supplier::create(['name' => 'Sup Adj', 'status' => 'active']);
        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'item_name' => 'PRODUK ADJUST TEST',
            'sku' => 'ADJ-TST-01',
            'last_purchase_price' => 10000,
        ]);
        $rack = Rak::create(['rak_kode' => 'R-ADJ', 'location' => 'Rak Adjust', 'gudang' => 'js']);
        $gp = GudangProduct::create([
            'id' => GudangProduct::generateId($product->sku),
            'supplier_product_id' => $product->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 10,
            'price' => 10000,
            'discount' => 0,
            'status' => 'stored',
        ]);

        // Non-Super Admin is blocked (403)
        $this->actingAs($gudangUser)->get(route('stock-adjustments.index'))->assertForbidden();
        $this->actingAs($gudangUser)->post(route('stock-adjustments.store'), [
            'supplier_product_id' => $product->id,
            'rack_id' => $rack->rak_kode,
            'adjustment_mode' => 'add',
            'qty' => 5,
            'notes' => 'Unauthorized',
        ])->assertForbidden();

        // Super Admin can access & adjust (+5 -> 15, -3 -> 12, set=20 -> 20)
        $this->actingAs($superAdmin)->get(route('stock-adjustments.index'))->assertOk();

        $this->actingAs($superAdmin)->post(route('stock-adjustments.store'), [
            'supplier_product_id' => $product->id,
            'rack_id' => $rack->rak_kode,
            'adjustment_mode' => 'add',
            'qty' => 5,
            'notes' => 'Stock opname tambah',
        ])->assertRedirect(route('stock-adjustments.index'));

        $gp->refresh();
        $this->assertEquals(15, (int) $gp->qty);

        $this->actingAs($superAdmin)->post(route('stock-adjustments.store'), [
            'supplier_product_id' => $product->id,
            'rack_id' => $rack->rak_kode,
            'adjustment_mode' => 'subtract',
            'qty' => 3,
            'notes' => 'Barang rusak',
        ])->assertRedirect(route('stock-adjustments.index'));

        $gp->refresh();
        $this->assertEquals(12, (int) $gp->qty);

        $this->actingAs($superAdmin)->post(route('stock-adjustments.store'), [
            'supplier_product_id' => $product->id,
            'rack_id' => $rack->rak_kode,
            'adjustment_mode' => 'set',
            'qty' => 20,
            'notes' => 'Opname fisik akhir',
        ])->assertRedirect(route('stock-adjustments.index'));

        $gp->refresh();
        $this->assertEquals(20, (int) $gp->qty);

        $this->assertEquals(
            3,
            StockMutation::where('supplier_product_id', $product->id)
                ->where('reference_type', 'stock_adjustment')
                ->count()
        );
    }

    public function test_updating_faktur_rack_order_date_completed_status_and_warehouse_task_rack_updates_kartu_stok(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $this->actingAs($admin);

        $supplier = Supplier::create(['name' => 'Sup Faktur Update', 'status' => 'active']);
        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'item_name' => 'ECOFIT LEDtube 10W Test',
            'sku' => 'ECOFIT-UPD-01',
            'last_purchase_price' => 53479,
            'unit' => 'BTG',
        ]);

        $rackOld = Rak::create(['rak_kode' => 'A-00', 'location' => 'Gudang JS', 'gudang' => 'js']);
        $rackNew = Rak::create(['rak_kode' => 'L2 R14-1', 'location' => 'Gudang RK', 'gudang' => 'rk']);

        $gpOld = GudangProduct::create([
            'id' => 'GP-UPD-OLD',
            'supplier_product_id' => $product->id,
            'rack_id' => $rackOld->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 10,
            'price' => 53479,
            'discount' => 0,
            'status' => 'stored',
        ]);

        $gpNew = GudangProduct::create([
            'id' => 'GP-UPD-NEW',
            'supplier_product_id' => $product->id,
            'rack_id' => $rackNew->rak_kode,
            'gudang_type' => 'RK',
            'qty' => 140,
            'price' => 53479,
            'discount' => 0,
            'status' => 'stored',
        ]);

        $customer = Master_customer::create([
            'nama_customer' => 'INTI SEJAHTERA TEST',
            'kode_customer' => 'CUST-UPD-01',
            'tipe_customer' => 'Toko',
            'status' => 'active',
        ]);

        // 1. Create invoiced Faktur on rack A-00 (qty 1, date 2026-12-08)
        $this->post(route('sales-finance.store'), [
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-UPD-001',
            'order_date' => '2026-12-08',
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'items' => [[
                'product_code' => $product->id,
                'product_name' => $product->item_name,
                'rack_id' => $rackOld->rak_kode,
                'unit' => 'BTG',
                'quantity' => 1,
                'unit_price' => 45500,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $so = SalesOrder::with('items')->latest('id')->firstOrFail();
        $gpOld->refresh();
        $gpNew->refresh();
        $this->assertEquals(9, (int) $gpOld->qty);
        $this->assertEquals(140, (int) $gpNew->qty);
        $this->assertDatabaseHas('stock_mutations', [
            'reference_id' => $so->id,
            'reference_type' => 'sales_order',
            'rack_id' => 'A-00',
            'gudang_type' => 'JS',
            'qty_out' => 1,
        ]);

        // 2. Update Faktur: keep qty=1, change rack A-00 -> L2 R14-1 and change order_date 2026-12-08 -> 2026-12-09
        $this->put(route('sales-finance.update', $so), [
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-UPD-001',
            'order_date' => '2026-12-09',
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'items' => [[
                'product_code' => $product->id,
                'product_name' => $product->item_name,
                'rack_id' => $rackNew->rak_kode,
                'unit' => 'BTG',
                'quantity' => 1,
                'unit_price' => 45500,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $gpOld->refresh();
        $gpNew->refresh();
        // Deduction moved cleanly from A-00 (+1 restored -> 10) to L2 R14-1 (-1 deducted -> 139)
        $this->assertEquals(10, (int) $gpOld->qty);
        $this->assertEquals(139, (int) $gpNew->qty);

        $mut = StockMutation::where('reference_id', $so->id)
            ->where('reference_type', 'sales_order')
            ->firstOrFail();
        $this->assertEquals('L2 R14-1', $mut->rack_id);
        $this->assertEquals('RK', $mut->gudang_type);
        $this->assertEquals($gpNew->id, $mut->gudang_product_id);
        $this->assertEquals('2026-12-09', $mut->transaction_date->format('Y-m-d'));

        // 3. Edit a COMPLETED Faktur qty 1 -> 4 -> must still sync stock & Kartu Stok!
        $so->update(['order_status' => 'completed']);
        $this->put(route('sales-finance.update', $so), [
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-UPD-001',
            'order_date' => '2026-12-09',
            'sales_type' => 'js',
            'order_status' => 'completed',
            'items' => [[
                'product_code' => $product->id,
                'product_name' => $product->item_name,
                'rack_id' => $rackNew->rak_kode,
                'unit' => 'BTG',
                'quantity' => 4,
                'unit_price' => 45500,
            ]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $gpNew->refresh();
        $so->refresh();
        $this->assertEquals('completed', $so->order_status);
        $this->assertEquals(136, (int) $gpNew->qty);
        $this->assertEquals(
            4,
            (int) StockMutation::where('reference_id', $so->id)
                ->where('reference_type', 'sales_order')
                ->sum('qty_out')
        );

        // 4. Update item_racks via WarehouseTaskController::update -> moves deduction back to A-00 and updates Kartu Stok
        $task = WarehouseTask::where('sales_order_id', $so->id)->firstOrFail();
        $soItem = $so->items()->firstOrFail();
        $this->put(route('warehouse-task.update', $task), [
            'sales_order_id' => $so->id,
            'invoice_id' => $so->invoice_id,
            'status' => 'process',
            'note' => 'Pindah rak via task',
            'item_racks' => [
                $soItem->id => $rackOld->rak_kode,
            ],
        ])->assertRedirect(route('warehouse-task.index'));

        $gpOld->refresh();
        $gpNew->refresh();
        $this->assertEquals(6, (int) $gpOld->qty);
        $this->assertEquals(140, (int) $gpNew->qty);
        $this->assertEquals(
            0,
            StockMutation::where('reference_id', $so->id)
                ->where('reference_type', 'sales_order')
                ->where('rack_id', '!=', 'A-00')
                ->count()
        );
    }
}
