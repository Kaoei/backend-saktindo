<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Master_customer;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\WarehouseTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Bugs25RevisiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Master_customer $customer;
    private SupplierProduct $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $this->customer = Master_customer::create([
            'nama_customer' => 'ANANDA ELEKTRIK',
            'alamat' => 'Jakarta',
            'kota' => 'Jakarta',
            'tipe_customer' => 'Regular',
            'telepon' => '08123456789',
        ]);

        $supplier = Supplier::create([
            'name' => 'Supplier Test',
            'code' => 'SUP-01',
        ]);

        $this->product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'item_name' => 'TL 36W 70K',
            'sku' => 'INT8G008',
            'unit' => 'pcs',
            'last_purchase_price' => 50000,
        ]);
    }

    public function test_bug3_bug4_bug19_bug20_bug21_so_order_date_faktur_number_and_rack_persist(): void
    {
        // Buat SO Draft dengan tanggal order bulan 11 (30/11/2026), faktur pajak, dan pilihan rak
        $this->actingAs($this->admin)->post(route('sales-finance.store'), [
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'F-26110362',
            'order_date' => '2026-11-30',
            'order_status' => 'draft',
            'sales_type' => 'sjb',
            'faktur_number' => '04.0026.00.48098.8182',
            'apply_ppn' => 1,
            'items' => [[
                'product_code' => $this->product->id,
                'product_name' => $this->product->item_name,
                'rack_id' => 'R-16',
                'unit' => 'pcs',
                'quantity' => 2,
                'unit_price' => 100000,
            ]],
        ])->assertRedirect();

        $so = SalesOrder::firstOrFail();
        $this->assertEquals('04.0026.00.48098.8182', $so->faktur_number);
        $this->assertEquals('R-16', $so->items()->first()->rack_id);

        // Buka form edit -> pastikan pilihan rak dan faktur pajak tetap tampil
        $this->actingAs($this->admin)->get(route('sales-finance.edit', $so))
            ->assertOk()
            ->assertSee('04.0026.00.48098.8182')
            ->assertSee('R-16');

        // Ubah status dari Draft menjadi Invoice -> nomor & tanggal invoice harus bulan 11 & faktur pajak terhubung
        $this->actingAs($this->admin)->put(route('sales-finance.update', $so), [
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'F-26110362',
            'order_date' => '2026-11-30',
            'order_status' => 'invoice',
            'sales_type' => 'sjb',
            'faktur_number' => '04.0026.00.48098.8182',
            'apply_ppn' => 1,
            'items' => [[
                'product_code' => $this->product->id,
                'product_name' => $this->product->item_name,
                'rack_id' => 'R-16',
                'unit' => 'pcs',
                'quantity' => 2,
                'unit_price' => 100000,
            ]],
        ])->assertRedirect();

        $so->refresh();
        $invoice = Invoice::findOrFail($so->invoice_id);
        $this->assertStringStartsWith('F-2026-11-', $invoice->invoice_number);
        $this->assertEquals('2026-11-30', $invoice->invoice_date->format('Y-m-d'));
        $this->assertEquals('04.0026.00.48098.8182', $invoice->faktur_number);
        $this->assertEquals('R-16', $so->items()->first()->rack_id);
    }

    public function test_bug1_bug6_bug12_bug22_finance_ar_filters_4_banks_faktur_pajak_and_grouped_report(): void
    {
        $so = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-AR-01',
            'order_date' => '2026-12-01',
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'subtotal' => 1000000,
            'tax_amount' => 110000,
            'grand_total' => 1110000,
        ]);

        $invoice = Invoice::create([
            'sales_order_id' => $so->id,
            'invoice_number' => 'F-2026-12-0001',
            'tax_type' => 'sjb_pajak',
            'invoice_date' => '2026-12-01',
            'status' => 'outstanding',
            'subtotal' => 1000000,
            'tax_amount' => 110000,
            'grand_total' => 1110000,
            'paid_amount' => 0,
            'outstanding_amount' => 1110000,
        ]);

        // Bug #6: Filter PPN & update No. Faktur Pajak dari Finance
        $this->actingAs($this->admin)->get(route('finance.ar', ['ppn_type' => 'ppn']))
            ->assertOk()
            ->assertSee('F-2026-12-0001')
            ->assertSee('BCA SJB')
            ->assertSee('Mandiri SJB')
            ->assertSee('BCA JS')
            ->assertSee('Mandiri JS');

        $this->actingAs($this->admin)->post(route('finance.invoices.update-faktur', $invoice), [
            'faktur_number' => '04.0026.00.99999.0001',
        ])->assertRedirect();

        $this->assertEquals('04.0026.00.99999.0001', $invoice->fresh()->faktur_number);

        // Bug #12: Pelunasan menggunakan BCA SJB tersimpan sebagai receiving_account=sjb & bank_name=BCA SJB
        $this->actingAs($this->admin)->post(route('finance.payment.store', $invoice), [
            'type' => 'ar',
            'id' => $invoice->id,
            'amount' => 1110000,
            'payment_date' => '2026-12-04',
            'payment_method' => 'transfer_bank',
            'receiving_account' => 'bca_sjb',
            'reference_number' => 'TRF-BCA-SJB-01',
        ])->assertRedirect();

        $payment = InvoicePayment::where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertEquals('sjb', $payment->receiving_account);
        $this->assertEquals('BCA SJB', $payment->bank_name);

        // Bug #1: Cetak laporan pelunasan dikelompokkan & filter per metode pembayaran
        $this->actingAs($this->admin)->get(route('finance.report', ['payment_group' => 'transfer_sjb']))
            ->assertOk()
            ->assertSee('Mencakup semua metode pembayaran');

        $this->actingAs($this->admin)->get(route('finance.report.print', ['type' => 'ar', 'payment_group' => 'transfer_sjb']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_bug2_bug5_warehouse_task_shows_single_invoice_number_and_date(): void
    {
        $so = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-WT-01',
            'order_date' => '2026-11-30',
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'subtotal' => 500000,
            'tax_amount' => 0,
            'grand_total' => 500000,
        ]);

        $invoice = Invoice::create([
            'sales_order_id' => $so->id,
            'invoice_number' => 'J-2026-11-0001',
            'tax_type' => 'js',
            'invoice_date' => '2026-11-30',
            'status' => 'outstanding',
            'subtotal' => 500000,
            'tax_amount' => 0,
            'grand_total' => 500000,
            'paid_amount' => 0,
            'outstanding_amount' => 500000,
        ]);

        $task = WarehouseTask::create([
            'id' => 'WTASK-000001',
            'sales_order_id' => $so->id,
            'invoice_id' => $invoice->id,
            'status' => 'waiting',
        ]);

        $this->actingAs($this->admin)->get(route('warehouse-task.edit', $task))
            ->assertOk()
            ->assertSee('J-2026-11-0001')
            ->assertDontSee($invoice->id . ' - J-2026-11-0001')
            ->assertSee('30/11/2026');
    }

    public function test_bug10_bug11_transferred_sjb_invoice_prints_saktindo_header_and_b5_support(): void
    {
        $so = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-SJB-10',
            'order_date' => '2026-12-01',
            'sales_type' => 'js', // sengaja masih js untuk menguji override
            'order_status' => 'invoiced',
            'subtotal' => 576000,
            'tax_amount' => 0,
            'grand_total' => 576000,
        ]);

        $invoice = Invoice::create([
            'sales_order_id' => $so->id,
            'invoice_number' => 'C-2026-12-0001',
            'tax_type' => 'sjb_non_pajak',
            'invoice_date' => '2026-12-01',
            'status' => 'paid',
            'subtotal' => 576000,
            'tax_amount' => 0,
            'grand_total' => 576000,
            'paid_amount' => 576000,
            'outstanding_amount' => 0,
        ]);

        $this->actingAs($this->admin)
            ->get(route('sales-finance.invoices.pdf', [$invoice, 'action' => 'print_html', 'paper_size' => 'b5_landscape']))
            ->assertOk()
            ->assertSee('PT. SAKTINDO JAYA BERSAMA')
            ->assertDontSee('JAYA SAKTI');
    }

    public function test_bug13_bug14_bug15_bug17_bug25_nearby_tt_tab_selective_merge_and_draft_print(): void
    {
        // Buat 2 TT Nearby
        foreach (['PO-NB-01', 'PO-NB-02'] as $poNo) {
            $this->actingAs($this->admin)->post(route('sales-finance.store'), [
                'customer_id' => $this->customer->id,
                'customer_name' => $this->customer->nama_customer,
                'customer_po_number' => $poNo,
                'order_date' => '2026-12-05',
                'order_status' => 'invoice',
                'sales_type' => 'nearby_store',
                'nearby_tax_mode' => 'non_pajak',
                'apply_ppn' => 0,
                'items' => [[
                    'product_code' => $this->product->id,
                    'product_name' => $this->product->item_name,
                    'unit' => 'pcs',
                    'quantity' => 1,
                    'unit_price' => 150000,
                ]],
            ])->assertRedirect();
        }

        $ttInvoices = Invoice::where('invoice_number', 'like', 'TT-2612%')->get();
        $this->assertCount(2, $ttInvoices);

        // Muncul di tab Nearby, tidak muncul di tab SJB
        $this->actingAs($this->admin)->get(route('sales-finance.invoices.nearby'))
            ->assertOk()
            ->assertSee($ttInvoices[0]->invoice_number)
            ->assertSee($ttInvoices[1]->invoice_number);

        $this->actingAs($this->admin)->get(route('sales-finance.invoices.sjb'))
            ->assertOk()
            ->assertDontSee($ttInvoices[0]->invoice_number);

        // Bug #17: Gabung selektif hanya 1 TT Nearby (tidak harus semua)
        $this->actingAs($this->admin)->post(route('sales-finance.invoices.merge-nearby'), [
            'invoice_ids' => [$ttInvoices[0]->id],
            'target_tax_type' => 'sjb_non_pajak',
            'invoice_date' => '2026-12-06',
        ])->assertRedirect(route('sales-finance.invoices.nearby'));

        $this->assertEquals('cancelled', $ttInvoices[0]->fresh()->status);
        $this->assertEquals('outstanding', $ttInvoices[1]->fresh()->status);

        // Bug #25: Checkbox di tab Order Draft aktif & Print Draft (satuan + batch gabungan) berfungsi
        $draftSo = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-DRAFT-25',
            'order_date' => '2026-12-07',
            'sales_type' => 'js',
            'order_status' => 'draft',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
        ]);

        $draftSo2 = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-DRAFT-25B',
            'order_date' => '2026-12-07',
            'sales_type' => 'sjb',
            'order_status' => 'draft',
            'subtotal' => 250000,
            'tax_amount' => 0,
            'grand_total' => 250000,
        ]);

        $this->actingAs($this->admin)->get(route('sales-finance.index'))
            ->assertOk()
            ->assertSee('Print Draft Terpilih')
            ->assertSee('value="DRAFT-' . $draftSo->id . '"', false)
            ->assertSee('data-order-id="' . $draftSo->id . '"', false);

        $this->actingAs($this->admin)->get(route('sales-finance.draft.print', $draftSo))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->admin)->get(route('sales-finance.draft.print-batch', ['ids' => $draftSo->id . ',' . $draftSo2->id]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
