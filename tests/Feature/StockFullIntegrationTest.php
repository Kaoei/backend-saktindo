<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\InBound;
use App\Models\Invoice;
use App\Models\OutBound;
use App\Models\Product;
use App\Models\Rak;
use App\Models\SalesOrder;
use App\Models\StockMutation;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\WarehouseTask;
use App\Services\StockMutationService;
use App\Services\StockSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockFullIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class]);
    }

    protected function actingAsSuperAdmin(): User
    {
        $user = User::firstOrCreate(
            ['email' => 'integration_admin@example.com'],
            [
                'name' => 'Integration Super Admin',
                'password' => bcrypt('password'),
                'role' => User::ROLE_SUPER_ADMIN,
                'status' => 'active',
            ]
        );
        $this->actingAs($user);
        return $user;
    }

    protected function assertThreeWayStockSynced(SupplierProduct $sp, int $expectedQty, string $context = ''): void
    {
        $sp->refresh();

        $gudangQty = (int) GudangProduct::where('supplier_product_id', $sp->id)->sum('qty');
        $catalog = Product::where('seller_sku', $sp->sku)->first();
        $muts = StockMutation::where('supplier_product_id', $sp->id)
            ->orderBy('transaction_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();
        $kartuStokBal = StockMutationService::simulateRunningBalance($muts);

        $this->assertEquals($expectedQty, $gudangQty, "GudangProduct mismatch [{$context}]");
        $this->assertNotNull($catalog, "Product catalog missing [{$context}]");
        $this->assertEquals($expectedQty, (int) $catalog->quantity, "Master Product catalog mismatch [{$context}]");
        $this->assertEquals($expectedQty, $kartuStokBal, "Kartu Stok running balance mismatch [{$context}]");
    }

    public function test_full_lifecycle_master_inbound_rack_outbound_keeps_all_stock_tables_identical(): void
    {
        $this->actingAsSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Integrasi', 'status' => 'active']);
        $rackA = Rak::firstOrCreate(['rak_kode' => 'INT-R1'], ['location' => 'Gudang JS', 'gudang' => 'js']);
        $rackB = Rak::firstOrCreate(['rak_kode' => 'INT-R2'], ['location' => 'Gudang SJB', 'gudang' => 'sjb']);

        // 1. Create Master Product with initial qty = 50 on rack A
        $this->post(route('products.store'), [
            'item_name' => 'Produk Integrasi Penuh',
            'sku' => 'SKU-INT-001',
            'price' => 25000,
            'unit' => 'pcs',
            'rack_id' => $rackA->rak_kode,
            'initial_qty' => 50,
        ])->assertRedirect(route('products.index'));

        $sp = SupplierProduct::where('sku', 'SKU-INT-001')->firstOrFail();
        $this->assertThreeWayStockSynced($sp, 50, 'after products.store');

        // 2. Edit Master Product: change rack A 50 -> 40 and add rack B = 20 (total 60)
        $gpA = GudangProduct::where('supplier_product_id', $sp->id)->where('rack_id', $rackA->rak_kode)->firstOrFail();
        $this->put(route('products.update', $sp->id), [
            'item_name' => 'Produk Integrasi Penuh',
            'sku' => 'SKU-INT-001',
            'price' => 25000,
            'unit' => 'pcs',
            'stock_allocations_submitted' => 1,
            'stock_allocations' => [
                ['id' => $gpA->id, 'rack_id' => $rackA->rak_kode, 'qty' => 40],
                ['rack_id' => $rackB->rak_kode, 'qty' => 20],
            ],
        ])->assertRedirect(route('products.index'));

        $this->assertThreeWayStockSynced($sp, 60, 'after products.update edit + add rack');

        // 3. Edit Master Product: remove rack B (20 pcs) -> total must drop to 40 across ALL tables!
        $this->put(route('products.update', $sp->id), [
            'item_name' => 'Produk Integrasi Penuh',
            'sku' => 'SKU-INT-001',
            'price' => 25000,
            'unit' => 'pcs',
            'stock_allocations_submitted' => 1,
            'stock_allocations' => [
                ['id' => $gpA->id, 'rack_id' => $rackA->rak_kode, 'qty' => 40],
            ],
        ])->assertRedirect(route('products.index'));

        $this->assertThreeWayStockSynced($sp, 40, 'after products.update remove rack');

        // 4. Create pending InBound (+30), then allocate via gudang-product.store multi-rack (20 -> R1, 10 -> R2)
        $pendingInb = InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $supplier->id,
            'supplier_product_id' => $sp->id,
            'qty_received' => 30,
            'qty_allocated' => 0,
            'hpp' => 25000,
            'received_date' => now()->toDateString(),
            'status' => 'pending',
        ]);

        $this->post(route('gudang-product.store'), [
            'in_bound_id' => $pendingInb->id,
            'allocations' => [
                ['rack_id' => $rackA->rak_kode, 'qty' => 20],
                ['rack_id' => $rackB->rak_kode, 'qty' => 10],
            ],
        ])->assertRedirect(route('gudang-product.index'));

        $this->assertThreeWayStockSynced($sp, 70, 'after gudang-product.store multi-rack allocation');

        // 5. Edit stored InBound qty: 30 -> 25 (-5)
        $this->put(route('inbound.update', $pendingInb->id), [
            'supplier_id' => $supplier->id,
            'supplier_product_id' => $sp->id,
            'qty_received' => 25,
            'hpp' => 25000,
            'received_date' => now()->toDateString(),
        ])->assertRedirect(route('inbound.index'));

        $this->assertThreeWayStockSynced($sp, 65, 'after inbound.update qty reduction');

        // 6. Manual stock add to EXISTING rack A (+15) -> must record +15 delta, NOT total rack qty!
        $this->post(route('gudang-product.storeManual'), [
            'item_name' => $sp->item_name,
            'sku' => $sp->sku,
            'rack_id' => $rackA->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 15,
            'price' => 25000,
        ])->assertRedirect(route('gudang-product.index'));

        $this->assertThreeWayStockSynced($sp, 80, 'after gudang-product.store-manual delta on existing rack');

        // 7. OutBound (-12) from rack A and then delete OutBound (+12 reversal)
        $so = SalesOrder::create([
            'customer_name' => 'Customer Integrasi',
            'customer_po_number' => 'PO-INT-001',
            'order_date' => now()->toDateString(),
            'sales_type' => 'normal',
            'toko' => 'JS',
            'order_status' => 'invoiced',
            'subtotal' => 300000,
            'grand_total' => 300000,
        ]);
        $invoice = Invoice::create([
            'sales_order_id' => $so->id,
            'invoice_number' => 'INV-INT-001',
            'customer_name' => 'Customer Integrasi',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 300000,
            'grand_total' => 300000,
            'status' => 'unpaid',
        ]);
        $task = WarehouseTask::create([
            'id' => WarehouseTask::generateId(),
            'sales_order_id' => $so->id,
            'invoice_id' => $invoice->id,
            'toko' => 'js',
            'task_type' => 'warehouse',
            'status' => 'process',
        ]);
        $gpA->refresh();
        $this->post(route('outbound.store'), [
            'warehouse_task_id' => $task->id,
            'gudang_product_id' => $gpA->id,
            'qty' => 12,
            'outbound_date' => now()->toDateString(),
            'delivery_type' => 'full',
            'note' => 'Pengiriman Test',
        ])->assertRedirect(route('outbound.index'));

        $this->assertThreeWayStockSynced($sp, 68, 'after outbound.store');

        $out = OutBound::where('warehouse_task_id', $task->id)->firstOrFail();
        $this->delete(route('outbound.destroy', $out->id))->assertRedirect();
        $this->assertThreeWayStockSynced($sp, 80, 'after outbound.destroy reversal');

        // 8. Delete rack B GudangProduct (5 pcs remaining after step 5 reduction) -> total drops to 75 across ALL tables!
        $gpB = GudangProduct::where('supplier_product_id', $sp->id)->where('rack_id', $rackB->rak_kode)->firstOrFail();
        $this->assertEquals(5, (int) $gpB->qty);
        $this->delete(route('gudang-product.destroy', $gpB->id))->assertRedirect(route('gudang-product.index'));
        $this->assertThreeWayStockSynced($sp, 75, 'after gudang-product.destroy');

        // 9. Running reconcileAllStock() MUST NOT double stock or create bogus Auto Reconcile rows
        StockSyncService::reconcileAllStock();
        $this->assertThreeWayStockSynced($sp, 75, 'after reconcileAllStock');
    }

    public function test_stock_card_signed_saldo_akhir_matches_physical_stock_and_reconcile_fixes_drift(): void
    {
        $this->actingAsSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Signed Flow', 'status' => 'active']);
        $rack = Rak::firstOrCreate(['rak_kode' => 'SIGNED-R1'], ['location' => 'Gudang RK', 'gudang' => 'rk']);

        // Case A: SalesOrder at 0 stock (-10 -> -10 across all 3 tables), then inbound (+10 -> 0 across all 3 tables)
        $spA = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-SIGNED-A',
            'item_name' => 'Produk Signed Balance Test',
            'last_purchase_price' => 10000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
        GudangProduct::create([
            'id' => 'GP-SIGNED-A',
            'supplier_product_id' => $spA->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'RK',
            'qty' => 0,
            'price' => 10000,
            'status' => 'stored',
        ]);

        $so = SalesOrder::create([
            'customer_name' => 'Customer Signed Test',
            'customer_po_number' => 'PO-SIGN-1',
            'order_date' => now()->subDay()->toDateString(),
            'sales_type' => 'normal',
            'toko' => 'RK',
            'order_status' => 'invoiced',
            'subtotal' => 100000,
            'grand_total' => 100000,
        ]);
        $so->items()->create([
            'product_code' => $spA->id,
            'product_name' => $spA->item_name,
            'rack_id' => $rack->rak_kode,
            'quantity' => 10,
            'unit' => 'pcs',
            'unit_price' => 10000,
            'subtotal' => 100000,
            'total_price' => 100000,
        ]);

        StockSyncService::syncSalesOrderStock($so);
        $this->assertThreeWayStockSynced($spA, -10, 'after SO deducted below zero');

        // Inbound +10 offsets -10 back to 0 cleanly
        $inb = InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $supplier->id,
            'supplier_product_id' => $spA->id,
            'qty_received' => 10,
            'qty_allocated' => 10,
            'hpp' => 10000,
            'received_date' => now()->toDateString(),
            'status' => 'pending',
        ]);
        StockSyncService::storeInboundToRack($inb, $rack->rak_kode, 'RK', 10);
        $this->assertThreeWayStockSynced($spA, 0, 'after inbound offsets negative balance to 0');

        $res = $this->get(route('stock-cards.index', ['product_id' => $spA->id]));
        $res->assertStatus(200);
        $this->assertEquals(0, $res->viewData('saldoAkhirPeriode'));
        $this->assertEquals(0, $res->viewData('currentPhysicalStock'));

        // Reversing an oversold SO at 0 stock MUST return to 0 (no phantom +1 stock)
        $spC = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-SIGNED-REV',
            'item_name' => 'Produk Reverse Oversold Test',
            'last_purchase_price' => 10000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
        GudangProduct::create([
            'id' => 'GP-SIGNED-REV',
            'supplier_product_id' => $spC->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'RK',
            'qty' => 0,
            'price' => 10000,
            'status' => 'stored',
        ]);
        $soRev = SalesOrder::create([
            'customer_name' => 'Customer Rev Test',
            'customer_po_number' => 'PO-REV-1',
            'order_date' => now()->toDateString(),
            'sales_type' => 'normal',
            'toko' => 'RK',
            'order_status' => 'invoiced',
            'subtotal' => 10000,
            'grand_total' => 10000,
        ]);
        $soRev->items()->create([
            'product_code' => $spC->id,
            'product_name' => $spC->item_name,
            'rack_id' => $rack->rak_kode,
            'quantity' => 1,
            'unit' => 'pcs',
            'unit_price' => 10000,
            'subtotal' => 10000,
            'total_price' => 10000,
        ]);
        StockSyncService::syncSalesOrderStock($soRev);
        $this->assertThreeWayStockSynced($spC, -1, 'after oversold SO before reversal');
        StockSyncService::reverseSalesOrderStock($soRev, 'Test cancel oversold SO');
        $this->assertThreeWayStockSynced($spC, 0, 'after reversing oversold SO must be 0 with no phantom stock');

        // Case B: Product with ADJ-PRODUCT-EDIT (+48) + bogus Auto Reconcile (+48) -> reconcileWithPhysicalStock removes dup
        $spB = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-DRIFT-B',
            'item_name' => 'Produk Drift AutoReconcile',
            'last_purchase_price' => 15000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
        GudangProduct::create([
            'id' => 'GP-DRIFT-B',
            'supplier_product_id' => $spB->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'RK',
            'qty' => 48,
            'price' => 15000,
            'status' => 'stored',
        ]);
        StockMutation::create([
            'mutation_code' => StockMutation::generateMutationCode(),
            'supplier_product_id' => $spB->id,
            'rack_id' => $rack->rak_kode,
            'transaction_date' => now()->subHours(3),
            'mutation_type' => 'adjustment',
            'reference_type' => 'adjustment',
            'reference_number' => 'ADJ-PRODUCT-EDIT',
            'qty_in' => 48,
            'qty_out' => 0,
            'balance' => 48,
            'unit_cost' => 15000,
            'total_cost' => 720000,
            'balance_value' => 720000,
            'notes' => 'Edit Produk di Rak (+48)',
        ]);
        StockMutation::create([
            'mutation_code' => StockMutation::generateMutationCode(),
            'supplier_product_id' => $spB->id,
            'transaction_date' => now()->subHours(2),
            'mutation_type' => 'inbound',
            'reference_type' => 'inbound',
            'reference_id' => 'INB-BOGUS-1',
            'reference_number' => 'SALDO-AWAL',
            'qty_in' => 48,
            'qty_out' => 0,
            'balance' => 96,
            'unit_cost' => 15000,
            'total_cost' => 720000,
            'balance_value' => 1440000,
            'notes' => 'Saldo Awal Stok (Auto Reconcile)',
        ]);

        $reconcileStats = StockMutationService::reconcileWithPhysicalStock();
        $this->assertEquals(1, $reconcileStats['deduplicated']);
        $this->assertThreeWayStockSynced($spB, 48, 'after reconcileWithPhysicalStock removes dup auto-reconcile');
    }

    public function test_deleting_stock_mutation_reverses_gudang_product_qty_and_keeps_three_way_sync(): void
    {
        $this->actingAsSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Mut Del', 'status' => 'active']);
        $rack = Rak::firstOrCreate(['rak_kode' => 'TR DPN 20'], ['location' => 'RK Depan', 'gudang' => 'rk']);

        $sp = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-MUTDEL-01',
            'item_name' => 'PIPA TEST DELETE MUTASI',
            'last_purchase_price' => 12000,
            'unit' => 'BTG',
            'status' => 'active',
        ]);

        // Add +800 via inbound and +292 via stock adjustment
        $inb = InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $supplier->id,
            'supplier_product_id' => $sp->id,
            'qty_received' => 800,
            'qty_allocated' => 800,
            'hpp' => 12000,
            'received_date' => now()->toDateString(),
            'status' => 'pending',
        ]);
        StockSyncService::storeInboundToRack($inb, $rack->rak_kode, 'RK', 800);
        $this->assertThreeWayStockSynced($sp, 800, 'after inbound 800');

        $this->post(route('stock-adjustments.store'), [
            'supplier_product_id' => $sp->id,
            'rack_id' => $rack->rak_kode,
            'adjustment_mode' => 'add',
            'qty' => 292,
            'notes' => 'STOK AWAL',
        ])->assertRedirect(route('stock-adjustments.index'));
        $this->assertThreeWayStockSynced($sp, 1092, 'after adjust +292');

        // Delete the +292 mutation from Kartu Stok -> gudang_products.qty & catalog MUST also drop back to 800!
        $adjMut = StockMutation::where('supplier_product_id', $sp->id)
            ->where('mutation_type', 'adjustment')
            ->firstOrFail();

        $this->delete(route('stock-cards.mutations.destroy', $adjMut->id))->assertRedirect();
        $this->assertThreeWayStockSynced($sp, 800, 'after deleting +292 mutation from Kartu Stok');
    }

    public function test_sync_gudang_qty_from_mutations_repairs_clamping_and_multi_rack_drift(): void
    {
        $this->actingAsSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Drift Fix', 'status' => 'active']);
        $rackA = Rak::firstOrCreate(['rak_kode' => 'DRIFT-R1'], ['location' => 'RK 1', 'gudang' => 'rk']);
        $rackB = Rak::firstOrCreate(['rak_kode' => 'DRIFT-R2'], ['location' => 'RK 2', 'gudang' => 'rk']);

        // Simulate PIPA 20MM PUTIH LEGRAND scenario: mutations net = 505, physical gp drifted to 1584
        $sp1 = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-DRIFT-1',
            'item_name' => 'Produk Drift Single Rak',
            'last_purchase_price' => 12000,
            'unit' => 'BTG',
            'status' => 'active',
        ]);
        $gp1 = GudangProduct::create([
            'id' => 'GP-DRIFT-1',
            'supplier_product_id' => $sp1->id,
            'rack_id' => $rackA->rak_kode,
            'gudang_type' => 'RK',
            'qty' => 1584,
            'price' => 12000,
            'status' => 'stored',
        ]);
        StockMutationService::recordMutation([
            'supplier_product_id' => $sp1->id,
            'gudang_product_id' => $gp1->id,
            'rack_id' => $rackA->rak_kode,
            'mutation_type' => 'inbound',
            'qty_in' => 1292,
            'qty_out' => 0,
        ]);
        StockMutationService::recordMutation([
            'supplier_product_id' => $sp1->id,
            'gudang_product_id' => $gp1->id,
            'rack_id' => $rackA->rak_kode,
            'mutation_type' => 'outbound',
            'qty_in' => 0,
            'qty_out' => 787,
        ]);

        $res = StockSyncService::syncGudangQtyFromMutations($sp1->id);
        $this->assertTrue($res['adjusted']);
        $this->assertSame(1584, $res['before']);
        $this->assertSame(505, $res['after']);
        $this->assertThreeWayStockSynced($sp1, 505, 'after single-rack drift sync');

        // Multi-rack product with drift + unallocated outbound (-5)
        $sp2 = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-DRIFT-2',
            'item_name' => 'Produk Drift Multi Rak',
            'last_purchase_price' => 10000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
        $gp2a = GudangProduct::create([
            'id' => 'GP-DRIFT-2A',
            'supplier_product_id' => $sp2->id,
            'rack_id' => $rackA->rak_kode,
            'gudang_type' => 'RK',
            'qty' => 50,
            'price' => 10000,
            'status' => 'stored',
        ]);
        $gp2b = GudangProduct::create([
            'id' => 'GP-DRIFT-2B',
            'supplier_product_id' => $sp2->id,
            'rack_id' => $rackB->rak_kode,
            'gudang_type' => 'RK',
            'qty' => 30,
            'price' => 10000,
            'status' => 'stored',
        ]);
        StockMutationService::recordMutation([
            'supplier_product_id' => $sp2->id,
            'gudang_product_id' => $gp2a->id,
            'rack_id' => $rackA->rak_kode,
            'mutation_type' => 'inbound',
            'qty_in' => 50,
            'qty_out' => 0,
        ]);
        StockMutationService::recordMutation([
            'supplier_product_id' => $sp2->id,
            'gudang_product_id' => $gp2b->id,
            'rack_id' => $rackB->rak_kode,
            'mutation_type' => 'inbound',
            'qty_in' => 30,
            'qty_out' => 0,
        ]);
        StockMutationService::recordMutation([
            'supplier_product_id' => $sp2->id,
            'gudang_product_id' => $gp2a->id,
            'rack_id' => $rackA->rak_kode,
            'mutation_type' => 'outbound',
            'qty_in' => 0,
            'qty_out' => 15,
        ]);
        StockMutationService::recordMutation([
            'supplier_product_id' => $sp2->id,
            'rack_id' => null,
            'mutation_type' => 'outbound',
            'qty_in' => 0,
            'qty_out' => 5,
        ]);

        // Net = 50 + 30 - 15 - 5 = 60 (rackA = 35 - 5 unallocated = 30, rackB = 30)
        StockSyncService::syncAllGudangQtyFromMutations();
        $this->assertThreeWayStockSynced($sp2, 60, 'after multi-rack drift sync');
        $this->assertSame(30, (int) $gp2a->fresh()->qty);
        $this->assertSame(30, (int) $gp2b->fresh()->qty);
    }

    public function test_stock_adjustment_subtract_allows_negative_and_stays_three_way_synced(): void
    {
        $this->actingAsSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Neg Adj', 'status' => 'active']);
        $rack = Rak::firstOrCreate(['rak_kode' => 'NEG-ADJ-1'], ['location' => 'Gudang', 'gudang' => 'js']);
        $sp = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-NEG-ADJ',
            'item_name' => 'Produk Adjust Minus',
            'last_purchase_price' => 5000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
        GudangProduct::create([
            'id' => 'GP-NEG-ADJ',
            'supplier_product_id' => $sp->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 0,
            'price' => 5000,
            'status' => 'stored',
        ]);

        $this->post(route('stock-adjustments.store'), [
            'supplier_product_id' => $sp->id,
            'rack_id' => $rack->rak_kode,
            'adjustment_mode' => 'subtract',
            'qty' => 5,
            'notes' => 'Koreksi minus 5',
        ])->assertRedirect(route('stock-adjustments.index'));

        $this->assertThreeWayStockSynced($sp, -5, 'after subtract below zero');
    }
}
