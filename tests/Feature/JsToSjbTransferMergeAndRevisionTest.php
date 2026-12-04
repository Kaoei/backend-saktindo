<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Master_customer;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JsToSjbTransferMergeAndRevisionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Master_customer $customerA;
    protected Master_customer $customerB;
    protected Invoice $invoiceJs1;
    protected Invoice $invoiceJs2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $this->customerA = Master_customer::create([
            'id' => 'CUST-JS-A',
            'nama_customer' => 'PT Alpha Mandiri',
            'nomor_hp' => '0811111111',
            'email' => 'alpha@example.com',
            'alamat' => 'Jl. Alpha No. 1',
            'kota' => 'Jakarta',
        ]);

        $this->customerB = Master_customer::create([
            'id' => 'CUST-JS-B',
            'nama_customer' => 'CV Beta Sejahtera',
            'nomor_hp' => '0822222222',
            'email' => 'beta@example.com',
            'alamat' => 'Jl. Beta No. 2',
            'kota' => 'Bandung',
        ]);

        $order1 = SalesOrder::create([
            'customer_id' => $this->customerA->id,
            'customer_name' => $this->customerA->nama_customer,
            'customer_po_number' => 'PO-JS-001',
            'order_date' => now()->toDateString(),
            'po_date' => now()->toDateString(),
            'sales_type' => 'js',
            'toko' => 'js',
            'order_status' => 'invoiced',
            'stock_status' => 'available',
            'subtotal' => 200000,
            'tax_amount' => 0,
            'grand_total' => 200000,
        ]);

        SalesOrderItem::create([
            'sales_order_id' => $order1->id,
            'product_code' => 'PRD-1',
            'product_name' => 'Lampu LED 12W',
            'quantity' => 2,
            'unit' => 'pcs',
            'unit_price' => 100000,
            'line_total' => 200000,
        ]);

        $this->invoiceJs1 = Invoice::create([
            'sales_order_id' => $order1->id,
            'invoice_number' => 'INV-JS-TEST-001',
            'invoice_type' => 'normal',
            'tax_type' => 'js',
            'invoice_date' => now()->toDateString(),
            'status' => 'outstanding',
            'subtotal' => 200000,
            'tax_amount' => 0,
            'grand_total' => 200000,
            'paid_amount' => 50000,
            'outstanding_amount' => 150000,
        ]);
        $order1->update(['invoice_id' => $this->invoiceJs1->id]);

        InvoicePayment::create([
            'invoice_id' => $this->invoiceJs1->id,
            'payment_number' => 'PAY-JS-001',
            'payment_date' => now()->toDateString(),
            'method' => 'transfer_bank',
            'receiving_account' => 'js',
            'amount' => 50000,
            'reference_number' => 'TRF-DP-01',
        ]);

        $order2 = SalesOrder::create([
            'customer_id' => $this->customerB->id,
            'customer_name' => $this->customerB->nama_customer,
            'customer_po_number' => 'PO-JS-002',
            'order_date' => now()->toDateString(),
            'po_date' => now()->toDateString(),
            'sales_type' => 'js',
            'toko' => 'js',
            'order_status' => 'invoiced',
            'stock_status' => 'available',
            'subtotal' => 300000,
            'tax_amount' => 0,
            'grand_total' => 300000,
        ]);

        SalesOrderItem::create([
            'sales_order_id' => $order2->id,
            'product_code' => 'PRD-2',
            'product_name' => 'Saklar Ganda',
            'quantity' => 3,
            'unit' => 'pcs',
            'unit_price' => 100000,
            'line_total' => 300000,
        ]);

        $this->invoiceJs2 = Invoice::create([
            'sales_order_id' => $order2->id,
            'invoice_number' => 'INV-JS-TEST-002',
            'invoice_type' => 'normal',
            'tax_type' => 'js',
            'invoice_date' => now()->toDateString(),
            'status' => 'outstanding',
            'subtotal' => 300000,
            'tax_amount' => 0,
            'grand_total' => 300000,
            'paid_amount' => 0,
            'outstanding_amount' => 300000,
        ]);
        $order2->update(['invoice_id' => $this->invoiceJs2->id]);
    }

    public function test_admin_can_transfer_and_merge_multiple_js_invoices_across_customers_to_sjb_and_print_in_finance(): void
    {
        $response = $this->actingAs($this->admin)
            ->post(route('sales-finance.invoices.transfer-merge-js-to-sjb'), [
                'invoice_ids' => [$this->invoiceJs1->id, $this->invoiceJs2->id],
                'target_type' => 'sjb_pajak',
                'customer_id' => $this->customerB->id,
                'invoice_date' => now()->toDateString(),
                'reason' => 'Penggabungan tagihan JS ke SJB Pajak untuk penagihan Finance',
            ]);

        $newSjbInvoice = Invoice::where('tax_type', 'sjb_pajak')->latest('created_at')->first();
        $this->assertNotNull($newSjbInvoice);

        $response->assertRedirect(route('finance.showPiutang', $newSjbInvoice));

        // Subtotal = 200,000 + 300,000 = 500,000; PPN 11% = 55,000; Grand Total = 555,000
        // Paid transferred = 50,000; Outstanding = 505,000
        $this->assertEquals('gabungan', $newSjbInvoice->invoice_type);
        $this->assertEquals(500000.00, (float) $newSjbInvoice->subtotal);
        $this->assertEquals(55000.00, (float) $newSjbInvoice->tax_amount);
        $this->assertEquals(555000.00, (float) $newSjbInvoice->grand_total);
        $this->assertEquals(50000.00, (float) $newSjbInvoice->paid_amount);
        $this->assertEquals(505000.00, (float) $newSjbInvoice->outstanding_amount);
        $this->assertEquals('outstanding', $newSjbInvoice->status);
        $this->assertTrue((bool) $newSjbInvoice->is_revised);
        $this->assertStringContainsString('INV-JS-TEST-001', (string) $newSjbInvoice->transferred_from_display);
        $this->assertStringContainsString('INV-JS-TEST-002', (string) $newSjbInvoice->transferred_from_display);
        $this->assertEquals($this->customerB->nama_customer, $newSjbInvoice->salesOrder->customer_name);

        // Source JS invoices are cancelled, linked, and marked revised
        $this->invoiceJs1->refresh();
        $this->invoiceJs2->refresh();
        $this->assertEquals('cancelled', $this->invoiceJs1->status);
        $this->assertEquals('cancelled', $this->invoiceJs2->status);
        $this->assertEquals($newSjbInvoice->id, $this->invoiceJs1->merged_into_invoice_id);
        $this->assertEquals($newSjbInvoice->id, $this->invoiceJs2->merged_into_invoice_id);
        $this->assertTrue((bool) $this->invoiceJs1->is_revised);
        $this->assertTrue((bool) $this->invoiceJs2->is_revised);

        // Finance AR shows the new SJB invoice with revision badge and hides cancelled JS invoices
        $arResponse = $this->actingAs($this->admin)->get(route('finance.ar'));
        $arResponse->assertOk();
        $arResponse->assertSee($newSjbInvoice->invoice_number);
        $arResponse->assertSee('Sudah Diubah');

        // Finance can print the SJB invoice PDF
        $printInvResponse = $this->actingAs($this->admin)->get(route('finance.invoices.print', $newSjbInvoice));
        $printInvResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $printInvResponse->headers->get('content-type'));

        // Finance can print the Bukti Pelunasan (Invoice Receipt) PDF
        $printReceiptResponse = $this->actingAs($this->admin)->get(route('finance.invoices.receipt', $newSjbInvoice));
        $printReceiptResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $printReceiptResponse->headers->get('content-type'));

        // Finance can print the individual payment Kwitansi PDF
        $transferredPayment = $newSjbInvoice->payments()->first();
        $this->assertNotNull($transferredPayment);
        $printPayResponse = $this->actingAs($this->admin)->get(route('finance.payments.receipt', $transferredPayment));
        $printPayResponse->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $printPayResponse->headers->get('content-type'));
    }

    public function test_updating_faktur_pajak_marks_invoice_as_revised(): void
    {
        $this->assertFalse((bool) $this->invoiceJs1->is_revised);

        $response = $this->actingAs($this->admin)
            ->post(route('sales-finance.invoices.update-faktur', $this->invoiceJs1), [
                'faktur_number' => '010.001-26.00001234',
                'revision_reason' => 'Koreksi nomor faktur pajak',
            ]);

        $response->assertRedirect();
        $this->invoiceJs1->refresh();
        $this->assertTrue((bool) $this->invoiceJs1->is_revised);
        $this->assertEquals(1, (int) $this->invoiceJs1->revision_count);
        $this->assertStringContainsString('010.001-26.00001234', (string) $this->invoiceJs1->revision_note);
    }
}
