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

    public function test_stock_card_clamped_saldo_akhir_matches_physical_stock_and_reconcile_fixes_drift(): void
    {
        $this->actingAsSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Clamp', 'status' => 'active']);
        $rack = Rak::firstOrCreate(['rak_kode' => 'CLAMP-R1'], ['location' => 'Gudang RK', 'gudang' => 'rk']);

        // Case A: Outbound at 0 stock (-10, clamped to 0), then inbound (+10) -> physical=10, KPI saldoAkhir=10
        $spA = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-CLAMP-A',
            'item_name' => 'Produk Clamp Test',
            'last_purchase_price' => 10000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
        GudangProduct::create([
            'id' => 'GP-CLAMP-A',
            'supplier_product_id' => $spA->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'RK',
            'qty' => 10,
            'price' => 10000,
            'status' => 'stored',
        ]);
        StockMutationService::recordMutation([
            'supplier_product_id' => $spA->id,
            'rack_id' => $rack->rak_kode,
            'transaction_date' => now()->subHours(2),
            'mutation_type' => 'outbound',
            'reference_type' => 'sales_order',
            'reference_id' => 'SO-CLAMP-1',
            'reference_number' => 'SO-CLAMP-1',
            'qty_in' => 0,
            'qty_out' => 10,
            'unit_cost' => 10000,
        ]);
        StockMutationService::recordMutation([
            'supplier_product_id' => $spA->id,
            'rack_id' => $rack->rak_kode,
            'transaction_date' => now()->subHour(),
            'mutation_type' => 'inbound',
            'reference_type' => 'inbound',
            'reference_id' => 'INB-CLAMP-1',
            'reference_number' => 'P-CLAMP-1',
            'qty_in' => 10,
            'qty_out' => 0,
            'unit_cost' => 10000,
        ]);

        $res = $this->get(route('stock-cards.index', ['product_id' => $spA->id]));
        $res->assertStatus(200);
        $this->assertEquals(10, $res->viewData('saldoAkhirPeriode'));
        $this->assertEquals(10, $res->viewData('currentPhysicalStock'));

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
}
