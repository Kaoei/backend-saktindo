<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\InBound;
use App\Models\OutBound;
use App\Models\Rak;
use App\Models\Role;
use App\Models\StockMutation;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\WarehouseTask;
use App\Services\StockMutationService;
use App\Services\StockSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class]);
    }

    protected function authenticateSuperAdmin(): User
    {
        $user = User::firstOrCreate(
            ['email' => 'superadmin_test@example.com'],
            [
                'name' => 'Super Admin Test',
                'password' => bcrypt('password'),
                'role' => User::ROLE_SUPER_ADMIN,
                'status' => 'active'
            ]
        );
        $this->actingAs($user);
        return $user;
    }

    public function test_stock_card_index_page_is_accessible(): void
    {
        $this->authenticateSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Test SC', 'status' => 'active']);
        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-SC-001',
            'item_name' => 'Produk Kartu Stok Test',
            'last_purchase_price' => 50000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        $rack = Rak::firstOrCreate(['rak_kode' => 'RAK-SC-01'], ['location' => 'Gudang Utama', 'gudang' => 'js']);

        $gp = GudangProduct::create([
            'id' => 'GP-SC-001',
            'supplier_product_id' => $product->id,
            'rack_id' => $rack->rak_kode,
            'qty' => 100,
            'price' => 50000,
            'status' => 'stored',
        ]);

        // Record initial mutation
        StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'gudang_product_id'   => $gp->id,
            'rack_id'             => $rack->rak_kode,
            'transaction_date'    => now()->subDays(5),
            'mutation_type'       => 'initial_stock',
            'reference_number'    => 'INIT-001',
            'qty_in'              => 100,
            'qty_out'             => 0,
            'unit_cost'           => 50000,
            'notes'               => 'Saldo Awal Test',
        ]);

        $response = $this->get(route('stock-cards.index', ['product_id' => $product->id]));
        $response->assertStatus(200);
        $response->assertSee('Kartu Stok Persediaan Barang');
        $response->assertSee('Produk Kartu Stok Test');
        $response->assertSee('SKU-SC-001');
        $response->assertSee('Saldo Awal');
    }

    public function test_stock_card_running_balance_and_valuation(): void
    {
        $this->authenticateSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Test Balance', 'status' => 'active']);
        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-SC-BAL',
            'item_name' => 'Produk Perhitungan Saldo',
            'last_purchase_price' => 100000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        // Mutation 1: Initial stock = 50 pcs @ 100.000
        StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'transaction_date'    => now()->subDays(10),
            'mutation_type'       => 'initial_stock',
            'reference_number'    => 'INIT-BAL',
            'qty_in'              => 50,
            'qty_out'             => 0,
            'unit_cost'           => 100000,
            'notes'               => 'Saldo Awal',
        ]);

        // Mutation 2: Inbound = 30 pcs @ 100.000 (Balance should be 80)
        StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'transaction_date'    => now()->subDays(5),
            'mutation_type'       => 'inbound',
            'reference_number'    => 'INB-TEST-01',
            'qty_in'              => 30,
            'qty_out'             => 0,
            'unit_cost'           => 100000,
            'notes'               => 'Barang Masuk',
        ]);

        // Mutation 3: Outbound = 20 pcs (Balance should be 60)
        StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'transaction_date'    => now()->subDays(2),
            'mutation_type'       => 'outbound',
            'reference_number'    => 'OUT-TEST-01',
            'qty_in'              => 0,
            'qty_out'             => 20,
            'unit_cost'           => 100000,
            'notes'               => 'Barang Keluar',
        ]);

        StockMutationService::recalculateBalances($product->id);

        $latestMutation = StockMutation::where('supplier_product_id', $product->id)
            ->orderBy('transaction_date', 'desc')
            ->first();

        $this->assertEquals(60, $latestMutation->balance);
        $this->assertEquals(6000000, (float)$latestMutation->balance_value);

        // Verify index page reflects the balance
        $response = $this->get(route('stock-cards.index', [
            'product_id' => $product->id,
            'start_date' => now()->subDays(15)->format('Y-m-d'),
            'end_date'   => now()->format('Y-m-d'),
        ]));

        $response->assertStatus(200);
        $response->assertSee('Produk Perhitungan Saldo');
    }

    public function test_stock_card_print_and_export(): void
    {
        $this->authenticateSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Test Print', 'status' => 'active']);
        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-SC-PRINT',
            'item_name' => 'Produk Cetak Kartu Stok',
            'last_purchase_price' => 75000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'transaction_date'    => now(),
            'mutation_type'       => 'inbound',
            'reference_number'    => 'INB-PRINT-01',
            'qty_in'              => 15,
            'qty_out'             => 0,
            'unit_cost'           => 75000,
            'notes'               => 'Barang Masuk Cetak',
        ]);

        // Test Print View
        $printResponse = $this->get(route('stock-cards.print', ['product_id' => $product->id]));
        $printResponse->assertStatus(200);
        $printResponse->assertSee('KARTU STOK PERSEDIAAN BARANG');
        $printResponse->assertSee('Produk Cetak Kartu Stok');

        // Test CSV Export
        $exportResponse = $this->get(route('stock-cards.export-excel', ['product_id' => $product->id]));
        $exportResponse->assertStatus(200);
        $this->assertStringContainsString('text/csv', $exportResponse->headers->get('content-type'));
    }

    public function test_recalculate_route(): void
    {
        $this->authenticateSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Test Recalc', 'status' => 'active']);
        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-SC-RECALC',
            'item_name' => 'Produk Recalculate Test',
            'last_purchase_price' => 20000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        $response = $this->post(route('stock-cards.recalculate'), [
            'product_id' => $product->id,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');
    }

    public function test_stock_card_filter_by_warehouse_and_rack_without_product(): void
    {
        $this->authenticateSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Test WhRack', 'status' => 'active']);
        $productA = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-WHRACK-A',
            'item_name' => 'Barang WhRack A',
            'last_purchase_price' => 30000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
        $productB = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-WHRACK-B',
            'item_name' => 'Barang WhRack B',
            'last_purchase_price' => 45000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        $rack = Rak::firstOrCreate(['rak_kode' => 'L1 R1-1'], ['location' => 'Gudang JS Lantai 1', 'gudang' => 'js']);

        StockMutationService::recordMutation([
            'supplier_product_id' => $productA->id,
            'rack_id'             => $rack->rak_kode,
            'transaction_date'    => now()->subDay(),
            'mutation_type'       => 'inbound',
            'reference_number'    => 'INB-RACK-01',
            'qty_in'              => 50,
            'qty_out'             => 0,
            'unit_cost'           => 30000,
            'notes'               => 'Masuk Barang A ke Rak L1 R1-1',
        ]);

        StockMutationService::recordMutation([
            'supplier_product_id' => $productB->id,
            'rack_id'             => $rack->rak_kode,
            'transaction_date'    => now(),
            'mutation_type'       => 'inbound',
            'reference_number'    => 'INB-RACK-02',
            'qty_in'              => 25,
            'qty_out'             => 0,
            'unit_cost'           => 45000,
            'notes'               => 'Masuk Barang B ke Rak L1 R1-1',
        ]);

        // Filter purely by warehouse and rack (no product_id)
        $response = $this->get(route('stock-cards.index', [
            'gudang_type' => 'JS',
            'rack_id' => 'L1 R1-1',
        ]));

        $response->assertStatus(200);
        $response->assertSee('LOKASI RAK: L1 R1-1');
        $response->assertSee('Barang WhRack A');
        $response->assertSee('Barang WhRack B');

        // Test Print by Rack
        $printResponse = $this->get(route('stock-cards.print', [
            'gudang_type' => 'JS',
            'rack_id' => 'L1 R1-1',
        ]));
        $printResponse->assertStatus(200);
        $printResponse->assertSee('Rak L1 R1-1');

        // Test Export by Rack
        $exportResponse = $this->get(route('stock-cards.export-excel', [
            'gudang_type' => 'JS',
            'rack_id' => 'L1 R1-1',
        ]));
        $exportResponse->assertStatus(200);
        $this->assertStringContainsString('text/csv', $exportResponse->headers->get('content-type'));
    }

    public function test_stock_card_separates_inbound_and_outbound_transaction_totals(): void
    {
        $this->authenticateSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Test Separate Totals', 'status' => 'active']);
        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-SEP-TOT',
            'item_name' => 'MCB 1 P 20A Test',
            'last_purchase_price' => 55929,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        // Inbound: +3 @ 28,757 = Rp 86,271
        StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'transaction_date'    => now()->subDay(),
            'mutation_type'       => 'inbound',
            'reference_number'    => 'P-26/12/0020',
            'qty_in'              => 3,
            'qty_out'             => 0,
            'unit_cost'           => 28757,
            'notes'               => 'Barang Masuk PO',
        ]);

        // Outbound: -3 @ 55,929 = Rp 167,787
        StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'transaction_date'    => now(),
            'mutation_type'       => 'outbound',
            'reference_number'    => 'SO-202612-0093',
            'qty_in'              => 0,
            'qty_out'             => 3,
            'unit_cost'           => 55929,
            'notes'               => 'Barang Keluar SO',
        ]);

        // Index view must separate inbound (+Rp 86.271) and outbound (-Rp 167.787) and NOT sum them (Rp 254.058)
        $response = $this->get(route('stock-cards.index', ['product_id' => $product->id]));
        $response->assertStatus(200);
        $response->assertSee('+Rp 86.271');
        $response->assertSee('-Rp 167.787');
        $response->assertDontSee('254.058');

        // Print view must also separate inbound and outbound totals and NOT sum them
        $printResponse = $this->get(route('stock-cards.print', ['product_id' => $product->id]));
        $printResponse->assertStatus(200);
        $printResponse->assertSee('+Rp 86.271');
        $printResponse->assertSee('-Rp 167.787');
        $printResponse->assertDontSee('254.058');

        // CSV export must have separate Nilai Masuk and Nilai Keluar columns
        $exportResponse = $this->get(route('stock-cards.export-excel', ['product_id' => $product->id]));
        $exportResponse->assertStatus(200);
        $csvContent = $exportResponse->streamedContent();
        $this->assertStringContainsString('Nilai Masuk (Rp)', $csvContent);
        $this->assertStringContainsString('Nilai Keluar (Rp)', $csvContent);
        $this->assertStringContainsString('86271', $csvContent);
        $this->assertStringContainsString('167787', $csvContent);
    }

    public function test_backfill_does_not_duplicate_saldo_awal_from_auto_reconcile_inbound(): void
    {
        $this->authenticateSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Auto Reconcile Dedup', 'status' => 'active']);
        $rack = Rak::firstOrCreate(['rak_kode' => 'SB 2-5'], ['location' => 'Gudang SJB', 'gudang' => 'sjb']);

        $productA = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-DEDUP-A',
            'item_name' => 'WEJP 1131-7W Test Dedup',
            'last_purchase_price' => 30350,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        GudangProduct::create([
            'id' => 'GP-DEDUP-A',
            'supplier_product_id' => $productA->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'SJB',
            'qty' => 96,
            'price' => 30350,
            'status' => 'stored',
        ]);

        // Step 1: First backfill creates manual initial_stock (+96)
        StockMutationService::backfillHistoricalMovements();
        $this->assertEquals(1, StockMutation::where('supplier_product_id', $productA->id)->count());

        // Step 2: Reconcile creates synthetic Auto Reconcile InBound (+96)
        $autoInb = InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $supplier->id,
            'supplier_product_id' => $productA->id,
            'qty_received' => 96,
            'hpp' => 30350,
            'received_date' => now()->toDateString(),
            'status' => 'stored',
            'notes' => 'Saldo Awal Stok (Auto Reconcile)',
        ]);

        // Step 3: Second backfill MUST NOT create a duplicate mutation for $autoInb
        StockMutationService::backfillHistoricalMovements();
        $mutsA = StockMutation::where('supplier_product_id', $productA->id)->get();
        $this->assertCount(1, $mutsA);
        $this->assertEquals('initial_stock', $mutsA->first()->mutation_type);
        $this->assertEquals(96, (int) $mutsA->first()->qty_in);

        // Step 4: Simulate an existing duplicate Auto Reconcile row + outbound (-16) after initial_stock and verify deduplication
        StockMutation::create([
            'mutation_code' => StockMutation::generateMutationCode(),
            'supplier_product_id' => $productA->id,
            'transaction_date' => now()->addMinutes(5),
            'mutation_type' => 'inbound',
            'reference_type' => 'inbound',
            'reference_id' => $autoInb->id,
            'reference_number' => 'SALDO-AWAL',
            'qty_in' => 96,
            'qty_out' => 0,
            'balance' => 192,
            'unit_cost' => 30350,
            'total_cost' => 96 * 30350,
            'balance_value' => 192 * 30350,
            'notes' => 'Saldo Awal Stok (Auto Reconcile)',
        ]);

        StockMutation::create([
            'mutation_code' => StockMutation::generateMutationCode(),
            'supplier_product_id' => $productA->id,
            'transaction_date' => now()->addMinutes(10),
            'mutation_type' => 'outbound',
            'reference_type' => 'sales_order',
            'reference_id' => 'SO-TEST-0143',
            'reference_number' => 'SO-TEST-0143',
            'qty_in' => 0,
            'qty_out' => 16,
            'balance' => 176,
            'unit_cost' => 30350,
            'total_cost' => 16 * 30350,
            'balance_value' => 176 * 30350,
            'notes' => 'Penjualan SO-TEST-0143',
        ]);

        // Product B only has a single Auto Reconcile inbound row (NO initial_stock) -> MUST NOT be deleted
        $productB = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-DEDUP-B',
            'item_name' => 'Produk Single Auto Reconcile',
            'last_purchase_price' => 10000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        $autoInbB = InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $supplier->id,
            'supplier_product_id' => $productB->id,
            'qty_received' => 50,
            'hpp' => 10000,
            'received_date' => now()->toDateString(),
            'status' => 'stored',
            'notes' => 'Saldo Awal Stok (Auto Reconcile)',
        ]);

        StockMutation::create([
            'mutation_code' => StockMutation::generateMutationCode(),
            'supplier_product_id' => $productB->id,
            'transaction_date' => now()->subHours(2),
            'mutation_type' => 'inbound',
            'reference_type' => 'inbound',
            'reference_id' => $autoInbB->id,
            'reference_number' => 'SALDO-AWAL',
            'qty_in' => 50,
            'qty_out' => 0,
            'balance' => 50,
            'unit_cost' => 10000,
            'total_cost' => 500000,
            'balance_value' => 500000,
            'notes' => 'Saldo Awal Stok (Auto Reconcile)',
        ]);

        // Run deduplication
        $dedupResult = StockMutationService::deduplicateAutoReconcileInitialStock();
        $this->assertEquals(1, $dedupResult['removed_count']);
        $this->assertContains($productA->id, $dedupResult['affected_products']);

        // Product A now has 2 mutations (initial +96, outbound -16) and balance = 80
        $finalMutsA = StockMutation::where('supplier_product_id', $productA->id)
            ->orderBy('transaction_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();
        $this->assertCount(2, $finalMutsA);
        $this->assertEquals(96, (int) $finalMutsA->sum('qty_in'));
        $this->assertEquals(16, (int) $finalMutsA->sum('qty_out'));
        $this->assertEquals(80, (int) $finalMutsA->last()->balance);

        // Product B's single Auto Reconcile row remains untouched
        $this->assertEquals(1, StockMutation::where('supplier_product_id', $productB->id)->count());
    }

    public function test_stock_card_all_products_view_computes_nonzero_per_product_valuation(): void
    {
        $this->authenticateSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier Valuasi Global', 'status' => 'active']);
        $prodA = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-VAL-A',
            'item_name' => 'Barang Valuasi A',
            'last_purchase_price' => 10000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);
        $prodB = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-VAL-B',
            'item_name' => 'Barang Valuasi B',
            'last_purchase_price' => 25000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        // Opening stock before period: Prod A = 5 @ 10.000 = 50.000
        StockMutationService::recordMutation([
            'supplier_product_id' => $prodA->id,
            'transaction_date' => now()->subDays(90),
            'mutation_type' => 'initial_stock',
            'reference_number' => 'SALDO-AWAL',
            'qty_in' => 5,
            'qty_out' => 0,
            'unit_cost' => 10000,
        ]);

        // In period: Prod A +10, Prod B +4 @ 25.000 = 100.000
        StockMutationService::recordMutation([
            'supplier_product_id' => $prodA->id,
            'transaction_date' => now()->subDays(2),
            'mutation_type' => 'inbound',
            'reference_number' => 'PO-VAL-A',
            'qty_in' => 10,
            'qty_out' => 0,
            'unit_cost' => 10000,
        ]);
        StockMutationService::recordMutation([
            'supplier_product_id' => $prodB->id,
            'transaction_date' => now()->subDay(),
            'mutation_type' => 'inbound',
            'reference_number' => 'PO-VAL-B',
            'qty_in' => 4,
            'qty_out' => 0,
            'unit_cost' => 25000,
        ]);

        // Expected: Saldo Awal = 5 pcs (Rp 50.000), Saldo Akhir = 19 pcs (15*10.000 + 4*25.000 = Rp 250.000)
        $res = $this->get(route('stock-cards.index'));
        $res->assertOk();
        $this->assertEquals(5, $res->viewData('saldoAwalQty'));
        $this->assertEquals(50000.0, (float) $res->viewData('saldoAwalValue'));
        $this->assertEquals(19, $res->viewData('saldoAkhirPeriode'));
        $this->assertEquals(250000.0, (float) $res->viewData('totalValuasiSaldo'));
        $res->assertSee('Rp 50.000');
        $res->assertSee('Rp 250.000');

        $printRes = $this->get(route('stock-cards.print'));
        $printRes->assertOk();
        $this->assertEquals(250000.0, (float) $printRes->viewData('totalValuasiSaldo'));
        $printRes->assertSee('Rp 250.000');
    }

    public function test_stock_card_allows_negative_running_balance_and_offsets_to_zero_even_when_backdated(): void
    {
        $this->authenticateSuperAdmin();

        $supplier = Supplier::create(['name' => 'Supplier CHINT Test', 'status' => 'active']);
        $rack = Rak::firstOrCreate(['rak_kode' => 'NEARBY'], ['location' => 'Gudang NEARBY', 'gudang' => 'NEARBY']);

        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-NEG-FLOW-01',
            'item_name' => 'MCB 1 P 20A [6KA] CHINT TEST',
            'last_purchase_price' => 55929,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        $gp = GudangProduct::create([
            'id' => 'GP-NEG-FLOW-01',
            'supplier_product_id' => $product->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'NEARBY',
            'qty' => 0,
            'price' => 28757,
            'status' => 'stored',
        ]);

        // Record in the exact out-of-order entry sequence that occurred in production:
        // 1. P-26/12/0020 (+3) dated 2026-12-08
        StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'gudang_product_id' => $gp->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'NEARBY',
            'transaction_date' => '2026-12-08 00:00:00',
            'mutation_type' => 'inbound',
            'reference_type' => 'inbound',
            'reference_number' => 'P-26/12/0020',
            'qty_in' => 3,
            'qty_out' => 0,
            'unit_cost' => 28757,
        ]);

        // 2. SO-202612-0093 (-3) backdated 2026-12-05
        StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'gudang_product_id' => $gp->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'NEARBY',
            'transaction_date' => '2026-12-05 22:06:33',
            'mutation_type' => 'outbound',
            'reference_type' => 'sales_order',
            'reference_number' => 'SO-202612-0093',
            'qty_in' => 0,
            'qty_out' => 3,
            'unit_cost' => 55929,
        ]);

        // 3. SO-202612-0101 (-1) backdated 2026-12-07 22:11
        StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'gudang_product_id' => $gp->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'NEARBY',
            'transaction_date' => '2026-12-07 22:11:07',
            'mutation_type' => 'outbound',
            'reference_type' => 'sales_order',
            'reference_number' => 'SO-202612-0101',
            'qty_in' => 0,
            'qty_out' => 1,
            'unit_cost' => 55929,
        ]);

        // 4. P-26/12/0021 (+1) backdated 2026-12-07 00:00
        StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'gudang_product_id' => $gp->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'NEARBY',
            'transaction_date' => '2026-12-07 00:00:00',
            'mutation_type' => 'inbound',
            'reference_type' => 'inbound',
            'reference_number' => 'P-26/12/0021',
            'qty_in' => 1,
            'qty_out' => 0,
            'unit_cost' => 28757,
        ]);

        // Verify stored DB chronological running balances: -3, -2, -3, 0
        $ordered = StockMutation::where('supplier_product_id', $product->id)
            ->orderBy('transaction_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $this->assertSame([-3, -2, -3, 0], $ordered->pluck('balance')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(0, StockMutationService::simulateRunningBalance($ordered));

        // Verify index view running balances & ending KPI
        $res = $this->get(route('stock-cards.index', [
            'product_id' => $product->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-10',
        ]));
        $res->assertOk();
        $this->assertEquals(0, $res->viewData('saldoAwalQty'));
        $this->assertEquals(4, $res->viewData('totalMasukPeriode'));
        $this->assertEquals(4, $res->viewData('totalKeluarPeriode'));
        $this->assertEquals(0, $res->viewData('saldoAkhirPeriode'));
        $this->assertEquals(0.0, (float) $res->viewData('totalValuasiSaldo'));

        $viewMutations = $res->viewData('mutations');
        $this->assertSame(
            [-3, -2, -3, 0],
            collect($viewMutations->items())->pluck('calculated_balance')->map(fn ($v) => (int) $v)->all()
        );

        // Verify print view
        $printRes = $this->get(route('stock-cards.print', [
            'product_id' => $product->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-10',
        ]));
        $printRes->assertOk();
        $this->assertEquals(0, $printRes->viewData('saldoAkhirPeriode'));
        $this->assertSame(
            [-3, -2, -3, 0],
            $printRes->viewData('mutations')->pluck('calculated_balance')->map(fn ($v) => (int) $v)->all()
        );

        // Verify CSV export contains -3, -2, -3, 0
        $exportRes = $this->get(route('stock-cards.export-excel', [
            'product_id' => $product->id,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-10',
        ]));
        $exportRes->assertOk();
        $csv = $exportRes->streamedContent();
        $this->assertStringContainsString(',0,3,-3,', $csv);
        $this->assertStringContainsString(',1,0,-2,', $csv);
        $this->assertStringContainsString(',0,1,-3,', $csv);
        $this->assertStringContainsString(',3,0,0,', $csv);
    }
}
