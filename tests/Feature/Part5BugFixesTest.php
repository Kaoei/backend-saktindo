<?php

namespace Tests\Feature;

use App\Models\InBound;
use App\Models\Invoice;
use App\Models\Rak;
use App\Models\SalesOrder;
use App\Models\StockMutation;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Services\StockMutationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Part5BugFixesTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_ar_payment_writeoff_rounding_settles_tiny_residual(): void
    {
        $finance = $this->makeUser(User::ROLE_FINANCE);

        $so = SalesOrder::create([
            'id' => 'SO-TEST-RND-001',
            'customer_name' => 'PT Uji Pembulatan',
            'customer_po_number' => 'PO-TEST-RND-001',
            'order_date' => '2026-12-01',
            'order_status' => 'invoiced',
            'sales_type' => 'sjb',
            'subtotal' => 989000.06,
            'tax_amount' => 0,
            'grand_total' => 989000.06,
        ]);

        $invoice = Invoice::create([
            'sales_order_id' => $so->id,
            'invoice_number' => 'C-2026-12-9001',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_pajak',
            'invoice_date' => '2026-12-01',
            'status' => 'outstanding',
            'subtotal' => 989000.06,
            'tax_amount' => 0,
            'grand_total' => 989000.06,
            'paid_amount' => 989000.00,
            'outstanding_amount' => 0.06,
        ]);

        $resp = $this->actingAs($finance)->post(route('finance.payment.store', $invoice->id), [
            'payment_date' => '2026-12-10',
            'method' => 'cash',
            'receiving_account' => 'sjb',
            'amount' => 0,
            'rounding_type' => 'underpayment',
            'rounding_amount' => 0.06,
            'notes' => 'Hapus sisa pembulatan',
        ]);

        $resp->assertRedirect();
        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals(0.0, (float) $invoice->outstanding_amount);
    }

    public function test_inbound_toggle_check_updates_is_checked(): void
    {
        $gudang = $this->makeUser(User::ROLE_GUDANG);
        $supplier = Supplier::create([
            'id' => 'SUP-CHK-001',
            'name' => 'Supplier Cek',
        ]);
        $product = SupplierProduct::create([
            'id' => 'SPR-CHK-001',
            'supplier_id' => $supplier->id,
            'item_name' => 'Barang Cek',
            'sku' => 'SKU-CHK-001',
            'unit' => 'pcs',
            'status' => 'active',
        ]);
        $inbound = InBound::create([
            'id' => 'INB-990001',
            'supplier_id' => $supplier->id,
            'supplier_product_id' => $product->id,
            'qty_received' => 10,
            'received_date' => '2026-12-10',
            'status' => 'stored',
        ]);

        $resp = $this->actingAs($gudang)->patch(route('inbound.toggle-check', $inbound->id));
        $resp->assertRedirect();
        $inbound->refresh();
        $this->assertTrue((bool) $inbound->is_checked);
        $this->assertNotNull($inbound->checked_at);

        // AJAX toggle off returns JSON without redirect and clears checked state
        $ajaxOff = $this->actingAs($gudang)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->patchJson(route('inbound.toggle-check', $inbound->id));
        $ajaxOff->assertOk()->assertJson([
            'success' => true,
            'is_checked' => false,
            'checked_by' => null,
            'checked_at' => null,
        ]);

        // AJAX toggle back on returns JSON with checker metadata
        $ajaxOn = $this->actingAs($gudang)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->patchJson(route('inbound.toggle-check', $inbound->id));
        $ajaxOn->assertOk()->assertJson([
            'success' => true,
            'is_checked' => true,
            'checked_by' => $gudang->name,
        ]);

        // Index page uses AJAX checklist handler class (prevents scroll jump on reload)
        $index = $this->actingAs($gudang)->get(route('inbound.index'));
        $index->assertOk();
        $index->assertSee('form-toggle-check-inbound', false);
        $index->assertSee('btn-toggle-check-inbound', false);
    }

    public function test_global_stock_adjustment_and_super_admin_mutation_delete(): void
    {
        $superAdmin = $this->makeUser(User::ROLE_SUPER_ADMIN);
        $gudang = $this->makeUser(User::ROLE_GUDANG);
        $supplier = Supplier::create(['id' => 'SUP-GLB-001', 'name' => 'Supplier Global']);
        $product = SupplierProduct::create([
            'id' => 'SPR-GLB-001',
            'supplier_id' => $supplier->id,
            'item_name' => 'WESJP 11233W',
            'sku' => 'SKU-GLB-001',
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        $mut = StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'rack_id' => null,
            'mutation_type' => 'initial_stock',
            'reference_number' => 'SALDO-AWAL',
            'qty_in' => 128,
            'qty_out' => 0,
            'notes' => 'Saldo Awal Global',
        ]);

        // Adjust Global to 0
        $adjResp = $this->actingAs($superAdmin)->post(route('stock-adjustments.store'), [
            'supplier_product_id' => $product->id,
            'rack_id' => '__GLOBAL__',
            'adjustment_mode' => 'set',
            'qty' => 0,
            'notes' => 'Koreksi saldo global',
        ]);
        $adjResp->assertRedirect(route('stock-adjustments.index'));

        $globalBal = (int) StockMutation::where('supplier_product_id', $product->id)
            ->whereNull('rack_id')
            ->selectRaw('COALESCE(SUM(qty_in) - SUM(qty_out), 0) as bal')
            ->value('bal');
        $this->assertSame(0, $globalBal);

        // Non-super-admin cannot delete mutation
        $this->actingAs($gudang)->delete(route('stock-cards.mutations.destroy', $mut->id))->assertForbidden();

        // Super admin can delete mutation
        $this->actingAs($superAdmin)->delete(route('stock-cards.mutations.destroy', $mut->id))->assertRedirect();
        $this->assertDatabaseMissing('stock_mutations', ['id' => $mut->id]);
    }

    public function test_reconcile_does_not_inject_sync_reconcile_mutation(): void
    {
        $supplier = Supplier::create(['id' => 'SUP-REC-001', 'name' => 'Supplier Rec']);
        $product = SupplierProduct::create([
            'id' => 'SPR-REC-001',
            'supplier_id' => $supplier->id,
            'item_name' => 'Barang Reconcile',
            'sku' => 'SKU-REC-001',
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        StockMutationService::recordMutation([
            'supplier_product_id' => $product->id,
            'rack_id' => null,
            'mutation_type' => 'outbound',
            'reference_number' => 'SO-TEST-REC',
            'qty_in' => 0,
            'qty_out' => 2,
            'notes' => 'Penjualan minus',
        ]);

        StockMutationService::reconcileWithPhysicalStock();

        $this->assertDatabaseMissing('stock_mutations', [
            'supplier_product_id' => $product->id,
            'reference_number' => 'SYNC-RECONCILE',
        ]);
    }

    public function test_nearby_rack_option_available_even_when_stock_is_zero(): void
    {
        $superAdmin = $this->makeUser(User::ROLE_SUPER_ADMIN);
        Rak::create(['rak_kode' => 'NEARBY', 'gudang' => 'js', 'location' => 'Nearby Store']);
        $supplier = Supplier::create(['id' => 'SUP-NBY-001', 'name' => 'Supplier Nearby']);
        SupplierProduct::create([
            'id' => 'SPR-NBY-001',
            'supplier_id' => $supplier->id,
            'item_name' => 'LX-16 TANG PRESS SCHOEN',
            'sku' => 'SKU-NBY-001',
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        $resp = $this->actingAs($superAdmin)->get(route('sales-finance.create'));
        $resp->assertOk();
        $resp->assertSee('NEARBY');
    }

    public function test_ap_payment_writeoff_settles_decimal_residual_like_100_009(): void
    {
        $finance = $this->makeUser(User::ROLE_FINANCE);
        $supplier = Supplier::create(['id' => 'SUP-AP-RND', 'name' => 'Supplier Selisih']);
        $po = \App\Models\SupplierPO::create([
            'id' => 'SPO-RND-001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/9901',
            'order_date' => '2026-12-01',
            'total_amount' => 1000100.01,
            'paid_amount' => 1000000.00,
            'outstanding_amount' => 100.01,
            'payment_status' => 'partial',
            'status' => 'received',
        ]);

        $resp = $this->actingAs($finance)->post(route('finance.payment.store'), [
            'type' => 'ap',
            'id' => $po->id,
            'payment_date' => '2026-12-10',
            'payment_method' => 'transfer',
            'amount' => 0,
            'rounding_type' => 'underpayment',
            'rounding_amount' => 100.009,
            'notes' => 'Hapus selisih 100,009',
        ]);

        $resp->assertRedirect();
        $po->refresh();
        $this->assertSame('paid', $po->payment_status);
        $this->assertEquals(0.0, (float) $po->outstanding_amount);
    }

    public function test_inbound_saves_pic_gudang_and_displays_on_supplier_po_show(): void
    {
        $picGudang = User::factory()->create([
            'name' => 'Budi PIC Gudang',
            'role' => User::ROLE_GUDANG,
        ]);
        $supplier = Supplier::create(['id' => 'SUP-PIC-001', 'name' => 'Supplier PIC']);
        $product = SupplierProduct::create([
            'id' => 'SPR-PIC-001',
            'supplier_id' => $supplier->id,
            'item_name' => 'Kabel NYM 2x1.5',
            'sku' => 'SKU-PIC-001',
            'unit' => 'roll',
            'status' => 'active',
        ]);
        $po = \App\Models\SupplierPO::create([
            'id' => 'SPO-PIC-001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/9902',
            'order_date' => '2026-12-10',
            'total_amount' => 500000,
            'outstanding_amount' => 500000,
            'payment_status' => 'unpaid',
            'status' => 'pending',
        ]);

        $this->actingAs($picGudang)->post(route('inbound.store'), [
            'supplier_id' => $supplier->id,
            'supplier_po_id' => $po->id,
            'received_date' => '2026-12-10',
            'pic_name' => 'Budi PIC Gudang',
            'items' => [
                [
                    'is_checked' => '1',
                    'supplier_product_id' => $product->id,
                    'qty_received' => 5,
                    'qty_damaged' => 0,
                    'qty_missing' => 0,
                    'hpp' => 100000,
                ],
            ],
        ])->assertRedirect(route('inbound.index'));

        $this->assertDatabaseHas('in_bounds', [
            'supplier_po_id' => $po->id,
            'created_by' => $picGudang->id,
            'pic_name' => 'Budi PIC Gudang',
        ]);

        $superAdmin = $this->makeUser(User::ROLE_SUPER_ADMIN);
        $this->actingAs($superAdmin)
            ->get(route('supplier-po.show', $po->id))
            ->assertOk()
            ->assertSee('Budi PIC Gudang')
            ->assertSee('Riwayat Barang Masuk Gudang');
    }

    public function test_finance_report_shows_edit_buttons_only_for_super_admin(): void
    {
        $superAdmin = $this->makeUser(User::ROLE_SUPER_ADMIN);
        $finance = $this->makeUser(User::ROLE_FINANCE);

        $so = SalesOrder::create([
            'id' => 'SO-REP-001',
            'customer_name' => 'PT Laporan',
            'customer_po_number' => 'PO-REP-001',
            'order_date' => '2026-12-10',
            'order_status' => 'invoiced',
            'sales_type' => 'sjb',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
        ]);
        $invoice = Invoice::create([
            'sales_order_id' => $so->id,
            'invoice_number' => 'C-2026-12-9910',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_non_pajak',
            'invoice_date' => '2026-12-10',
            'status' => 'paid',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'paid_amount' => 100000,
            'outstanding_amount' => 0,
        ]);
        $pay = \App\Models\InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'payment_number' => 'PAY-202612-9910',
            'payment_date' => '2026-12-10',
            'method' => 'cash',
            'receiving_account' => 'sjb',
            'amount' => 100000,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('finance.report'))
            ->assertOk()
            ->assertSee('editReportArPayment-' . $pay->id);

        $this->actingAs($finance)
            ->get(route('finance.report'))
            ->assertOk()
            ->assertDontSee('editReportArPayment-' . $pay->id);
    }
}
