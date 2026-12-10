<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Master_customer;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BugsSaktindoRevisiTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $salesUser;
    protected Master_customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $salesRole = Role::create([
            'name' => 'Sales',
            'slug' => User::ROLE_SALES,
            'permissions' => [
                'dashboard',
                'sales_finance.view',
                'sales_finance.create',
                'sales_finance.edit',
                'sales_finance.delete',
            ],
        ]);

        $this->salesUser = User::factory()->create([
            'role' => User::ROLE_SALES,
        ]);

        $this->customer = Master_customer::create([
            'id' => 'CUST-REV-01',
            'nama_customer' => 'PT Nusantara Jaya',
            'nomor_hp' => '081234567890',
            'email' => 'nusantara@example.com',
            'alamat' => 'Jl. Sudirman No. 10',
            'kota' => 'Jakarta',
        ]);
    }

    public function test_item1_duplicate_po_number_is_rejected_case_insensitively(): void
    {
        SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-UNIK-001',
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'draft',
            'stock_status' => 'available',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
        ]);

        $response = $this->actingAs($this->superAdmin)->post(route('sales-finance.store'), [
            'customer_id' => $this->customer->id,
            'customer_po_number' => '  po-unik-001  ',
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'draft',
            'items' => [
                [
                    'product_code' => 'PRD-1',
                    'product_name' => 'Barang A',
                    'unit' => 'pcs',
                    'quantity' => 1,
                    'unit_price' => 100000,
                ],
            ],
        ]);

        $response->assertSessionHasErrors('customer_po_number');
    }

    public function test_item2_finance_ar_batch_payment_settles_multiple_invoices(): void
    {
        $so1 = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-BATCH-1',
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'stock_status' => 'available',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
        ]);
        $inv1 = Invoice::create([
            'sales_order_id' => $so1->id,
            'invoice_number' => 'INV-BATCH-001',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_non_pajak',
            'invoice_date' => now()->toDateString(),
            'status' => 'outstanding',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'paid_amount' => 0,
            'outstanding_amount' => 100000,
        ]);

        $so2 = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-BATCH-2',
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'stock_status' => 'available',
            'subtotal' => 250000,
            'tax_amount' => 0,
            'grand_total' => 250000,
        ]);
        $inv2 = Invoice::create([
            'sales_order_id' => $so2->id,
            'invoice_number' => 'INV-BATCH-002',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_non_pajak',
            'invoice_date' => now()->toDateString(),
            'status' => 'outstanding',
            'subtotal' => 250000,
            'tax_amount' => 0,
            'grand_total' => 250000,
            'paid_amount' => 0,
            'outstanding_amount' => 250000,
        ]);

        $response = $this->actingAs($this->superAdmin)->post(route('finance.payment.batch'), [
            'invoice_ids' => [$inv1->id, $inv2->id],
            'payment_date' => now()->toDateString(),
            'method' => 'transfer_bank',
            'receiving_account' => 'sjb',
            'reference_number' => 'BATCH-TRF-01',
        ]);

        $response->assertRedirect();
        $inv1->refresh();
        $inv2->refresh();

        $this->assertEquals('paid', $inv1->status);
        $this->assertEquals(0.0, (float) $inv1->outstanding_amount);
        $this->assertEquals('paid', $inv2->status);
        $this->assertEquals(0.0, (float) $inv2->outstanding_amount);
        $this->assertEquals(1, $inv1->payments()->count());
        $this->assertEquals(1, $inv2->payments()->count());
    }

    public function test_item3_multi_select_checkboxes_exist_across_sales_and_purchasing_lists(): void
    {
        $this->actingAs($this->superAdmin)->get(route('sales-finance.invoices.sjb'))
            ->assertOk()
            ->assertSee('select-all-js-invoices')
            ->assertSee('Print Terpilih');

        $this->actingAs($this->superAdmin)->get(route('finance.ar'))
            ->assertOk()
            ->assertSee('select-all-ar-invoices')
            ->assertSee('Pelunasan Sekaligus');

        $this->actingAs($this->superAdmin)->get(route('supplier-po.index'))
            ->assertOk()
            ->assertSee('select-all-supplier-po')
            ->assertSee('Print Faktur Terpilih');

        $this->actingAs($this->superAdmin)->get(route('internal-invoices.index'))
            ->assertOk()
            ->assertSee('select-all-internal-invoices');
    }

    public function test_item4_nearby_store_can_choose_pajak_or_non_pajak(): void
    {
        $supplier = Supplier::create([
            'name' => 'Supplier Test',
            'company_name' => 'PT Supplier Test',
            'phone' => '0812345',
            'email' => 'sup@test.com',
            'address' => 'Jakarta',
        ]);
        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'item_name' => 'Barang Nearby Test',
            'sku' => 'SKU-NEARBY-1',
            'unit' => 'pcs',
            'last_purchase_price' => 80000,
        ]);

        // Nearby Store dengan Pajak (PPN 11%)
        $resp1 = $this->actingAs($this->superAdmin)->post(route('sales-finance.store'), [
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-NEARBY-PAJAK',
            'order_date' => now()->toDateString(),
            'sales_type' => 'nearby_store',
            'nearby_tax_mode' => 'pajak',
            'apply_ppn' => '1',
            'order_status' => 'invoiced',
            'items' => [
                [
                    'product_code' => $product->id,
                    'product_name' => $product->item_name,
                    'unit' => 'pcs',
                    'quantity' => 1,
                    'unit_price' => 100000,
                ],
            ],
        ]);
        $resp1->assertSessionHasNoErrors();
        $resp1->assertRedirect();

        $soPajak = SalesOrder::where('customer_po_number', 'PO-NEARBY-PAJAK')->firstOrFail();
        $invPajak = Invoice::where('sales_order_id', $soPajak->id)->firstOrFail();
        $this->assertEquals('sjb_pajak', $invPajak->tax_type);
        $this->assertEquals(11000.0, (float) $invPajak->tax_amount);

        // Nearby Store Non Pajak (0%)
        $resp2 = $this->actingAs($this->superAdmin)->post(route('sales-finance.store'), [
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-NEARBY-NONPAJAK',
            'order_date' => now()->toDateString(),
            'sales_type' => 'nearby_store',
            'nearby_tax_mode' => 'non_pajak',
            'apply_ppn' => '0',
            'order_status' => 'invoiced',
            'items' => [
                [
                    'product_code' => $product->id,
                    'product_name' => $product->item_name,
                    'unit' => 'pcs',
                    'quantity' => 1,
                    'unit_price' => 100000,
                ],
            ],
        ]);
        $resp2->assertSessionHasNoErrors();
        $resp2->assertRedirect();

        $soNonPajak = SalesOrder::where('customer_po_number', 'PO-NEARBY-NONPAJAK')->firstOrFail();
        $invNonPajak = Invoice::where('sales_order_id', $soNonPajak->id)->firstOrFail();
        $this->assertEquals('sjb_non_pajak', $invNonPajak->tax_type);
        $this->assertEquals(0.0, (float) $invNonPajak->tax_amount);

        $this->actingAs($this->superAdmin)->get(route('sales-finance.invoices.nearby'))
            ->assertOk()
            ->assertSee('NEARBY PAJAK')
            ->assertSee('NEARBY NON PAJAK');
    }

    public function test_generate_invoice_dropdown_includes_nearby_options_and_generates_tt_nearby_invoice(): void
    {
        $draftNonPajak = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-GEN-NEARBY-1',
            'order_date' => now()->toDateString(),
            'sales_type' => 'js',
            'order_status' => 'draft',
            'stock_status' => 'available',
            'subtotal' => 200000,
            'tax_amount' => 0,
            'grand_total' => 200000,
        ]);

        // Show page dropdown must display Nearby Non Pajak & Nearby Pajak choices
        $this->actingAs($this->superAdmin)
            ->get(route('sales-finance.show', $draftNonPajak))
            ->assertOk()
            ->assertSee('Nearby Non Pajak (TT Nearby)')
            ->assertSee('Nearby Pajak (TT Nearby - PPN 11%)');

        // Generate Nearby Non Pajak invoice -> TT-YYMMXXXX, sales_type=nearby_store, tax=0
        $this->actingAs($this->superAdmin)
            ->post(route('sales-finance.invoice.generate', $draftNonPajak), [
                'tax_type' => 'nearby_non_pajak',
                'invoice_date' => now()->toDateString(),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $draftNonPajak->refresh();
        $inv1 = Invoice::findOrFail($draftNonPajak->invoice_id);
        $this->assertEquals('nearby_store', $draftNonPajak->sales_type);
        $this->assertStringStartsWith('TT-', $inv1->invoice_number);
        $this->assertEquals('sjb_non_pajak', $inv1->tax_type);
        $this->assertEquals(0.0, (float) $inv1->tax_amount);

        // Generate Nearby Pajak invoice -> TT-YYMMXXXX, sales_type=nearby_store, tax=11%, faktur_number populated
        $draftPajak = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-GEN-NEARBY-2',
            'order_date' => now()->toDateString(),
            'sales_type' => 'nearby_store',
            'order_status' => 'draft',
            'stock_status' => 'available',
            'subtotal' => 100000,
            'tax_amount' => 11000,
            'grand_total' => 111000,
        ]);

        $this->actingAs($this->superAdmin)
            ->post(route('sales-finance.invoice.generate', $draftPajak), [
                'tax_type' => 'nearby_pajak',
                'invoice_date' => now()->toDateString(),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $draftPajak->refresh();
        $inv2 = Invoice::findOrFail($draftPajak->invoice_id);
        $this->assertEquals('nearby_store', $draftPajak->sales_type);
        $this->assertStringStartsWith('TT-', $inv2->invoice_number);
        $this->assertEquals('sjb_pajak', $inv2->tax_type);
        $this->assertEquals(11000.0, (float) $inv2->tax_amount);
        $this->assertNotEmpty($inv2->faktur_number);
    }

    public function test_item5_and_item6_dashboard_due_ar_shows_customer_name_and_sidebar_shows_persediaan(): void
    {
        $so = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-DUE-001',
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'stock_status' => 'available',
            'subtotal' => 500000,
            'tax_amount' => 0,
            'grand_total' => 500000,
        ]);

        Invoice::create([
            'sales_order_id' => $so->id,
            'invoice_number' => 'INV-DUE-SOON-01',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_non_pajak',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(3)->toDateString(),
            'status' => 'outstanding',
            'subtotal' => 500000,
            'tax_amount' => 0,
            'grand_total' => 500000,
            'paid_amount' => 0,
            'outstanding_amount' => 500000,
        ]);

        $response = $this->actingAs($this->superAdmin)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('Nama Customer');
        $response->assertSee('PT Nusantara Jaya');
        $response->assertSee('INV-DUE-SOON-01');
        // Item 6: Sidebar Gudang -> Persediaan
        $response->assertSee('Persediaan');
    }

    public function test_item7_edit_and_cancel_invoiced_so_restricted_to_super_admin(): void
    {
        $so = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-INV-LOCK-01',
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'stock_status' => 'available',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
        ]);

        SalesOrderItem::create([
            'sales_order_id' => $so->id,
            'product_code' => 'PRD-L1',
            'product_name' => 'Barang Lock',
            'unit' => 'pcs',
            'quantity' => 1,
            'unit_price' => 100000,
            'line_total' => 100000,
        ]);

        $inv = Invoice::create([
            'sales_order_id' => $so->id,
            'invoice_number' => 'INV-LOCK-01',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_non_pajak',
            'invoice_date' => now()->toDateString(),
            'status' => 'outstanding',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'paid_amount' => 0,
            'outstanding_amount' => 100000,
        ]);
        $so->update(['invoice_id' => $inv->id]);

        // Super Admin sees Edit SO and Cancel SO and can access edit page
        $this->actingAs($this->superAdmin)->get(route('sales-finance.show', $so))
            ->assertOk()
            ->assertSee('Edit SO')
            ->assertSee('Cancel SO');

        $this->actingAs($this->superAdmin)->get(route('sales-finance.edit', $so))
            ->assertOk();

        // Non-Super Admin (Sales) does NOT see Edit SO / Cancel SO and gets 403 on edit/delete
        $this->actingAs($this->salesUser)->get(route('sales-finance.show', $so))
            ->assertOk()
            ->assertDontSee('Edit SO')
            ->assertDontSee('Cancel SO');

        $this->actingAs($this->salesUser)->get(route('sales-finance.edit', $so))
            ->assertStatus(403);

        $this->actingAs($this->salesUser)->delete(route('sales-finance.destroy', $so))
            ->assertStatus(403);
    }

    public function test_finance_settlement_reports_and_ap_receipt_can_be_printed_as_pdf(): void
    {
        $supplier = Supplier::create([
            'name' => 'PT Supplier Hutang',
            'company_name' => 'PT Supplier Hutang',
            'phone' => '0812999999',
            'email' => 'ap@supplier.com',
            'address' => 'Jakarta',
        ]);

        $supplierPo = \App\Models\SupplierPO::create([
            'id' => 'SPO-PRINT-01',
            'supplier_id' => $supplier->id,
            'po_number' => 'PO-SUP-PRINT-01',
            'order_date' => now()->toDateString(),
            'status' => 'received',
            'total_amount' => 400000,
            'paid_amount' => 400000,
            'outstanding_amount' => 0,
            'payment_status' => 'paid',
        ]);

        \App\Models\SupplierPoPayment::create([
            'supplier_po_id' => $supplierPo->id,
            'payment_number' => 'PAY-AP-001',
            'payment_date' => now()->toDateString(),
            'amount' => 400000,
            'payment_method' => 'transfer_bank',
            'bank_name' => 'BCA',
            'reference_number' => 'TRF-AP-01',
        ]);

        // Report page shows print buttons
        $this->actingAs($this->superAdmin)->get(route('finance.report'))
            ->assertOk()
            ->assertSee('Print Laporan Piutang (AR)')
            ->assertSee('Print Laporan Hutang (AP)')
            ->assertSee('Print Laporan AR');

        // Print AR+AP, AR only, AP only PDFs
        foreach (['all', 'ar', 'ap'] as $type) {
            $resp = $this->actingAs($this->superAdmin)->get(route('finance.report.print', ['type' => $type]));
            $resp->assertOk();
            $this->assertStringContainsString('application/pdf', (string) $resp->headers->get('content-type'));
        }

        // Print AP Bukti Pelunasan Hutang PDF
        $apReceipt = $this->actingAs($this->superAdmin)->get(route('finance.ap.receipt', $supplierPo));
        $apReceipt->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $apReceipt->headers->get('content-type'));
    }
}
