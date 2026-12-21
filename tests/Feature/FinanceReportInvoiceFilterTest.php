<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierPoPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceReportInvoiceFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_report_filters_ar_and_ap_by_invoice_and_faktur_number_and_propagates_to_pdf_links(): void
    {
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE]);

        $so1 = SalesOrder::create([
            'customer_name' => 'PT MAJU JAYA',
            'customer_po_number' => 'PO-CUST-0101',
            'order_date' => '2026-12-10',
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'subtotal' => 250000,
            'tax_amount' => 27500,
            'grand_total' => 277500,
        ]);

        $inv1 = Invoice::create([
            'sales_order_id' => $so1->id,
            'invoice_number' => 'SJB-26120101',
            'faktur_number' => '010.000-26.88880001',
            'transferred_from_invoice_number' => 'JS-26120055',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_pajak',
            'invoice_date' => '2026-12-10',
            'status' => 'paid',
            'subtotal' => 250000,
            'tax_amount' => 27500,
            'grand_total' => 277500,
            'paid_amount' => 277500,
            'outstanding_amount' => 0,
        ]);

        InvoicePayment::create([
            'invoice_id' => $inv1->id,
            'payment_number' => 'PAY-202612-0101',
            'payment_date' => '2026-12-11',
            'method' => 'transfer_bank',
            'receiving_account' => 'sjb',
            'bank_name' => 'BCA SJB',
            'amount' => 277500,
        ]);

        $so2 = SalesOrder::create([
            'customer_name' => 'CV SUMBER REJEKI',
            'customer_po_number' => 'PO-CUST-0999',
            'order_date' => '2026-12-12',
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'subtotal' => 500000,
            'tax_amount' => 0,
            'grand_total' => 500000,
        ]);

        $inv2 = Invoice::create([
            'sales_order_id' => $so2->id,
            'invoice_number' => 'JS-26120999',
            'invoice_type' => 'normal',
            'tax_type' => 'js',
            'invoice_date' => '2026-12-12',
            'status' => 'paid',
            'subtotal' => 500000,
            'tax_amount' => 0,
            'grand_total' => 500000,
            'paid_amount' => 500000,
            'outstanding_amount' => 0,
        ]);

        InvoicePayment::create([
            'invoice_id' => $inv2->id,
            'payment_number' => 'PAY-202612-0999',
            'payment_date' => '2026-12-13',
            'method' => 'cash',
            'receiving_account' => 'js',
            'amount' => 500000,
        ]);

        $supplier = Supplier::create(['name' => 'PT SUPPLIER UTAMA', 'status' => 'active']);

        $po1 = SupplierPO::create([
            'id' => 'SPO-FLT-001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0501',
            'reference_number' => 'FAK-SUP-7701',
            'faktur_pajak_number' => '010.000-26.77770001',
            'order_date' => '2026-12-10',
            'subtotal' => 400000,
            'total_amount' => 400000,
            'paid_amount' => 400000,
            'outstanding_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'received',
        ]);

        SupplierPoPayment::create([
            'supplier_po_id' => $po1->id,
            'payment_number' => 'PAY-AP-202612-0501',
            'payment_date' => '2026-12-11',
            'amount' => 400000,
            'payment_method' => 'transfer_bank',
            'bank_name' => 'BCA SJB',
        ]);

        $po2 = SupplierPO::create([
            'id' => 'SPO-FLT-002',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0502',
            'reference_number' => 'FAK-SUP-9999',
            'order_date' => '2026-12-12',
            'subtotal' => 610000,
            'total_amount' => 610000,
            'paid_amount' => 610000,
            'outstanding_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'received',
        ]);

        SupplierPoPayment::create([
            'supplier_po_id' => $po2->id,
            'payment_number' => 'PAY-AP-202612-0502',
            'payment_date' => '2026-12-13',
            'amount' => 610000,
            'payment_method' => 'cash',
        ]);

        // 1. Filter by AR invoice_number
        $resAr = $this->actingAs($finance)->get(route('finance.report', ['invoice_number' => 'SJB-26120101']));
        $resAr->assertOk()
            ->assertSee('SJB-26120101')
            ->assertSee('PAY-202612-0101')
            ->assertSee('277.500')
            ->assertDontSee('JS-26120999')
            ->assertDontSee('PAY-202612-0999')
            ->assertDontSee('PAY-AP-202612-0501')
            ->assertSee('invoice_number=SJB-26120101', false);

        // 2. Filter by AR No. Faktur Pajak
        $this->actingAs($finance)
            ->get(route('finance.report', ['invoice_number' => '88880001']))
            ->assertOk()
            ->assertSee('SJB-26120101')
            ->assertDontSee('JS-26120999');

        // 3. Filter by transferred JS invoice number
        $this->actingAs($finance)
            ->get(route('finance.report', ['invoice_number' => 'JS-26120055']))
            ->assertOk()
            ->assertSee('SJB-26120101')
            ->assertDontSee('JS-26120999');

        // 4. Filter by AP Supplier Faktur (reference_number) and Supplier Faktur Pajak
        $this->actingAs($finance)
            ->get(route('finance.report', ['invoice_number' => 'FAK-SUP-7701']))
            ->assertOk()
            ->assertSee('P-26/12/0501')
            ->assertSee('PAY-AP-202612-0501')
            ->assertSee('400.000')
            ->assertDontSee('PAY-AP-202612-0502')
            ->assertDontSee('PAY-202612-0101');

        $this->actingAs($finance)
            ->get(route('finance.report', ['invoice_number' => '77770001']))
            ->assertOk()
            ->assertSee('P-26/12/0501')
            ->assertDontSee('P-26/12/0502');

        // 5. PDF print endpoint works with invoice_number filter
        $pdfRes = $this->actingAs($finance)->get(route('finance.report.print', [
            'type' => 'all',
            'invoice_number' => 'SJB-26120101',
        ]));
        $pdfRes->assertOk();
        $this->assertStringContainsString('pdf', strtolower((string) $pdfRes->headers->get('content-type')));
    }

    public function test_finance_report_filters_by_ar_ap_entity_period_method_and_user_and_renders_print_layout(): void
    {
        $userA = User::factory()->create(['name' => 'Ceceh Finance', 'role' => User::ROLE_FINANCE]);
        $userB = User::factory()->create(['name' => 'Rina Finance', 'role' => User::ROLE_FINANCE]);

        $soSjb = SalesOrder::create([
            'created_by' => $userA->id,
            'customer_name' => 'PT ELEKTRIK SJB',
            'customer_po_number' => 'PO-SJB-10',
            'order_date' => '2026-12-05',
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'subtotal' => 300000,
            'tax_amount' => 33000,
            'grand_total' => 333000,
        ]);
        $invSjb = Invoice::create([
            'sales_order_id' => $soSjb->id,
            'invoice_number' => 'SJB-26120801',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_pajak',
            'invoice_date' => '2026-12-05',
            'status' => 'outstanding',
            'subtotal' => 300000,
            'tax_amount' => 33000,
            'grand_total' => 333000,
            'paid_amount' => 0,
            'outstanding_amount' => 333000,
        ]);

        // Record AR payment as userA via storePayment (TF BCA SJB) -> should auto-record created_by = userA->id
        $this->actingAs($userA)->post(route('finance.payment.store', $invSjb), [
            'type' => 'ar',
            'id' => $invSjb->id,
            'amount' => 200000,
            'payment_date' => '2026-12-06',
            'payment_method' => 'transfer_bank',
            'receiving_account' => 'bca_sjb',
        ])->assertRedirect();

        $payBca = InvoicePayment::where('invoice_id', $invSjb->id)->firstOrFail();
        $this->assertSame($userA->id, $payBca->created_by);

        // Record second AR payment on JS entity by userB via MANDIRI JS on a later date
        $soJs = SalesOrder::create([
            'created_by' => $userB->id,
            'customer_name' => 'TOKO JAYA JS',
            'customer_po_number' => 'PO-JS-20',
            'order_date' => '2026-12-18',
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'subtotal' => 450000,
            'tax_amount' => 0,
            'grand_total' => 450000,
        ]);
        $invJs = Invoice::create([
            'sales_order_id' => $soJs->id,
            'invoice_number' => 'JS-26120802',
            'invoice_type' => 'normal',
            'tax_type' => 'js',
            'invoice_date' => '2026-12-18',
            'status' => 'paid',
            'subtotal' => 450000,
            'tax_amount' => 0,
            'grand_total' => 450000,
            'paid_amount' => 450000,
            'outstanding_amount' => 0,
        ]);
        $payMandiri = InvoicePayment::create([
            'invoice_id' => $invJs->id,
            'payment_number' => 'PAY-MANDIRI-802',
            'payment_date' => '2026-12-19',
            'method' => 'transfer_bank',
            'receiving_account' => 'js',
            'bank_name' => 'Mandiri JS',
            'amount' => 450000,
            'created_by' => $userB->id,
        ]);

        // AP payment by userA via QRIS
        $supplier = Supplier::create(['name' => 'SUPPLIER KABEL', 'status' => 'active']);
        $po = SupplierPO::create([
            'id' => 'SPO-FLT-801',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0801',
            'reference_number' => 'INV-SUP-801',
            'order_date' => '2026-12-06',
            'subtotal' => 175000,
            'tax_type' => 'pajak',
            'tax_amount' => 19250,
            'total_amount' => 194250,
            'paid_amount' => 194250,
            'outstanding_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'received',
        ]);
        $apPayQris = SupplierPoPayment::create([
            'supplier_po_id' => $po->id,
            'payment_number' => 'PAY-AP-QRIS-801',
            'payment_date' => '2026-12-07',
            'amount' => 194250,
            'payment_method' => 'qris',
            'created_by' => $userA->id,
        ]);

        // Filter 1: AR only -> hides AP payment
        $this->actingAs($userA)->get(route('finance.report', ['type' => 'ar']))
            ->assertOk()
            ->assertSee($payBca->payment_number)
            ->assertSee($payMandiri->payment_number)
            ->assertDontSee($apPayQris->payment_number);

        // Filter 2: AP only -> hides AR payments
        $this->actingAs($userA)->get(route('finance.report', ['type' => 'ap']))
            ->assertOk()
            ->assertSee($apPayQris->payment_number)
            ->assertDontSee($payBca->payment_number)
            ->assertDontSee($payMandiri->payment_number);

        // Filter 3: Entitas = sjb -> shows SJB AR & AP, hides JS AR
        $this->actingAs($userA)->get(route('finance.report', ['entity' => 'sjb']))
            ->assertOk()
            ->assertSee($payBca->payment_number)
            ->assertSee($apPayQris->payment_number)
            ->assertDontSee($payMandiri->payment_number);

        // Filter 4: Periode (2026-12-01..2026-12-10) -> excludes 2026-12-19 Mandiri payment
        $this->actingAs($userA)->get(route('finance.report', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-10',
        ]))
            ->assertOk()
            ->assertSee($payBca->payment_number)
            ->assertDontSee($payMandiri->payment_number);

        // Filter 5: Metode = tf_bca vs tf_mandiri vs qris
        $this->actingAs($userA)->get(route('finance.report', ['payment_group' => 'tf_bca']))
            ->assertOk()
            ->assertSee($payBca->payment_number)
            ->assertDontSee($payMandiri->payment_number)
            ->assertDontSee($apPayQris->payment_number);

        $this->actingAs($userA)->get(route('finance.report', ['payment_group' => 'tf_mandiri']))
            ->assertOk()
            ->assertSee($payMandiri->payment_number)
            ->assertDontSee($payBca->payment_number);

        $this->actingAs($userA)->get(route('finance.report', ['payment_group' => 'qris']))
            ->assertOk()
            ->assertSee($apPayQris->payment_number)
            ->assertDontSee($payBca->payment_number);

        // Filter 6: User = userA -> shows userA's AR & AP payments, hides userB's payment
        $this->actingAs($userA)->get(route('finance.report', ['user_id' => $userA->id]))
            ->assertOk()
            ->assertSee('Ceceh Finance')
            ->assertSee($payBca->payment_number)
            ->assertSee($apPayQris->payment_number)
            ->assertDontSee($payMandiri->payment_number);

        // Verify settlement-report blade HTML renders exact requested columns & totals
        $renderedHtml = view('finance.pdf.settlement-report', [
            'type' => 'ar',
            'reportType' => 'ar',
            'entity' => 'sjb',
            'entityLabel' => 'SJB (Semua)',
            'startDate' => '2026-12-01',
            'endDate' => '2026-12-10',
            'paymentGroup' => 'tf_bca',
            'paymentGroupLabel' => 'TF BCA',
            'userId' => $userA->id,
            'userLabel' => $userA->name,
            'invoiceNumber' => '',
            'arPayments' => collect([$payBca->load('invoice.salesOrder')]),
            'apPayments' => collect(),
            'summary' => [
                'ar_payments_total' => 200000,
                'ar_payments_count' => 1,
                'ap_payments_total' => 0,
                'ap_payments_count' => 0,
            ],
            'printedBy' => $userA->name,
            'printedAt' => now(),
        ])->render();

        $this->assertStringContainsString('No. Payment', $renderedHtml);
        $this->assertStringContainsString('Tanggal', $renderedHtml);
        $this->assertStringContainsString('No. Inv', $renderedHtml);
        $this->assertStringContainsString('Customer', $renderedHtml);
        $this->assertStringContainsString('Nominal', $renderedHtml);
        $this->assertStringContainsString('TOTAL Penerimaan', $renderedHtml);
        $this->assertStringContainsString('Rp. 200.000', $renderedHtml);
        $this->assertStringContainsString('Total Pembayaran', $renderedHtml);
        $this->assertStringContainsString('TF BCA', $renderedHtml);
        $this->assertStringContainsString('Ceceh Finance', $renderedHtml);

        // PDF stream with combined filters returns 200 application/pdf
        $this->actingAs($userA)->get(route('finance.report.print', [
            'type' => 'ar',
            'entity' => 'sjb',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-10',
            'payment_group' => 'tf_bca',
            'user_id' => $userA->id,
        ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
