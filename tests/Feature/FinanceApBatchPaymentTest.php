<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierPoPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceApBatchPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_ap_page_renders_batch_payment_controls_only_for_authorized_users(): void
    {
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE]);
        $sales = User::factory()->create(['role' => User::ROLE_SALES]);
        $supplier = Supplier::create(['name' => 'JAYA SENTOSA AKS', 'status' => 'active']);

        SupplierPO::create([
            'id' => 'SPO-APBATCH-UI1',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0095',
            'reference_number' => '6.12.16.008',
            'order_date' => '2026-12-16',
            'subtotal' => 190000,
            'total_amount' => 190000,
            'paid_amount' => 0,
            'outstanding_amount' => 190000,
            'payment_status' => 'unpaid',
            'status' => 'pending',
        ]);

        $this->actingAs($finance)
            ->get(route('finance.ap'))
            ->assertOk()
            ->assertSee('Bayar Tagihan Sekaligus')
            ->assertSee('id="apBatchPaymentModal"', false)
            ->assertSee('class="form-check-input ap-po-checkbox"', false);

        $this->actingAs($sales)
            ->get(route('finance.ap'))
            ->assertOk()
            ->assertDontSee('id="apBatchPaymentModal"', false)
            ->assertDontSee('ap-po-checkbox', false);
    }

    public function test_finance_or_super_admin_can_pay_multiple_supplier_pos_in_one_batch(): void
    {
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE]);
        $supplier = Supplier::create(['name' => 'JAYA SENTOSA AKS', 'status' => 'active']);

        $po1 = SupplierPO::create([
            'id' => 'SPO-BATCH-001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0095',
            'reference_number' => '6.12.16.008',
            'order_date' => '2026-12-16',
            'subtotal' => 190000,
            'total_amount' => 190000,
            'paid_amount' => 0,
            'outstanding_amount' => 190000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $po2 = SupplierPO::create([
            'id' => 'SPO-BATCH-002',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0096',
            'reference_number' => '6.12.14.009',
            'order_date' => '2026-12-14',
            'subtotal' => 340000,
            'total_amount' => 340000,
            'paid_amount' => 40000,
            'outstanding_amount' => 300000,
            'payment_status' => 'partial',
            'status' => 'received',
        ]);

        $response = $this->actingAs($finance)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$po1->id, $po2->id],
            'payment_date' => '2026-12-17',
            'payment_method' => 'transfer_bank',
            'bank_name' => 'BCA SJB',
            'reference_number' => 'TRF-JAYA-530',
            'notes' => 'Pelunasan gabung 2 PO Jaya Sentosa',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $po1->refresh();
        $po2->refresh();

        $this->assertSame('paid', $po1->payment_status);
        $this->assertEquals(190000.0, (float) $po1->paid_amount);
        $this->assertEquals(0.0, (float) $po1->outstanding_amount);

        $this->assertSame('paid', $po2->payment_status);
        $this->assertEquals(340000.0, (float) $po2->paid_amount);
        $this->assertEquals(0.0, (float) $po2->outstanding_amount);

        $pay1 = SupplierPoPayment::where('supplier_po_id', $po1->id)->firstOrFail();
        $pay2 = SupplierPoPayment::where('supplier_po_id', $po2->id)->firstOrFail();

        $this->assertEquals(190000.0, (float) $pay1->amount);
        $this->assertEquals(300000.0, (float) $pay2->amount);
        $this->assertNotSame($pay1->payment_number, $pay2->payment_number);
        $this->assertStringStartsWith('PAY-AP-', $pay1->payment_number);
        $this->assertStringStartsWith('PAY-AP-', $pay2->payment_number);
        $this->assertSame('TRF-JAYA-530', $pay1->reference_number);
        $this->assertSame('BCA SJB', $pay2->bank_name);
    }

    public function test_unauthorized_user_cannot_submit_ap_batch_payment(): void
    {
        $sales = User::factory()->create(['role' => User::ROLE_SALES]);
        $supplier = Supplier::create(['name' => 'PT Sup', 'status' => 'active']);
        $po = SupplierPO::create([
            'id' => 'SPO-BATCH-403',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0999',
            'order_date' => '2026-12-17',
            'subtotal' => 100000,
            'total_amount' => 100000,
            'paid_amount' => 0,
            'outstanding_amount' => 100000,
            'payment_status' => 'unpaid',
            'status' => 'pending',
        ]);

        $this->actingAs($sales)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$po->id],
            'payment_date' => '2026-12-17',
            'payment_method' => 'cash',
        ])->assertForbidden();
    }

    public function test_ap_batch_payment_rejects_cancelled_po_cleanly_without_partial_writes(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $supplier = Supplier::create(['name' => 'PT Cancel Sup', 'status' => 'active']);

        $activePo = SupplierPO::create([
            'id' => 'SPO-BATCH-ACT',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0801',
            'order_date' => '2026-12-17',
            'subtotal' => 100000,
            'total_amount' => 100000,
            'paid_amount' => 0,
            'outstanding_amount' => 100000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $cancelledPo = SupplierPO::create([
            'id' => 'SPO-BATCH-CAN',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0802',
            'order_date' => '2026-12-17',
            'subtotal' => 200000,
            'total_amount' => 200000,
            'paid_amount' => 0,
            'outstanding_amount' => 200000,
            'payment_status' => 'unpaid',
            'status' => 'cancelled',
        ]);

        $response = $this->actingAs($superAdmin)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$activePo->id, $cancelledPo->id],
            'payment_date' => '2026-12-17',
            'payment_method' => 'transfer_bank',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');

        $activePo->refresh();
        $this->assertSame('unpaid', $activePo->payment_status);
        $this->assertEquals(0, SupplierPoPayment::count());
    }

    public function test_ap_batch_payment_supports_partial_amount_and_writeoff_rounding(): void
    {
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE]);
        $supplier = Supplier::create(['name' => 'PT Jaya Sakti', 'status' => 'active']);

        // Scenario 1: Write-off rounding (total 530.000, actual TF 529.500, hapus selisih 500)
        $po1 = SupplierPO::create([
            'id' => 'SPO-WO-001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0911',
            'order_date' => '2026-12-14',
            'subtotal' => 190000,
            'total_amount' => 190000,
            'paid_amount' => 0,
            'outstanding_amount' => 190000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);
        $po2 = SupplierPO::create([
            'id' => 'SPO-WO-002',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0912',
            'order_date' => '2026-12-16',
            'subtotal' => 340000,
            'total_amount' => 340000,
            'paid_amount' => 0,
            'outstanding_amount' => 340000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $resp = $this->actingAs($finance)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$po1->id, $po2->id],
            'amount' => 529500,
            'rounding_type' => 'underpayment',
            'rounding_amount' => 500,
            'payment_date' => '2026-12-17',
            'payment_method' => 'transfer_bank',
            'bank_name' => 'BCA SJB',
            'reference_number' => 'TRF-WO-529500',
        ]);

        $resp->assertRedirect();
        $resp->assertSessionHas('status');

        $po1->refresh();
        $po2->refresh();
        $this->assertSame('paid', $po1->payment_status);
        $this->assertSame('paid', $po2->payment_status);
        $this->assertEquals(0.0, (float) $po1->outstanding_amount);
        $this->assertEquals(0.0, (float) $po2->outstanding_amount);

        $pay1 = SupplierPoPayment::where('supplier_po_id', $po1->id)->firstOrFail();
        $pay2 = SupplierPoPayment::where('supplier_po_id', $po2->id)->firstOrFail();
        $this->assertEquals(190000.0, (float) $pay1->amount);
        $this->assertEquals(339500.0, (float) $pay2->amount);
        $this->assertStringContainsString('Penghapusan Selisih', (string) $pay2->notes);

        // Scenario 2: Partial batch TF (total 300.000 across 2 POs, actual TF 200.000 without writeoff -> PO3 paid, PO4 partial 100k)
        $po3 = SupplierPO::create([
            'id' => 'SPO-PART-001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0913',
            'order_date' => '2026-12-14',
            'subtotal' => 150000,
            'total_amount' => 150000,
            'paid_amount' => 0,
            'outstanding_amount' => 150000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);
        $po4 = SupplierPO::create([
            'id' => 'SPO-PART-002',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0914',
            'order_date' => '2026-12-16',
            'subtotal' => 150000,
            'total_amount' => 150000,
            'paid_amount' => 0,
            'outstanding_amount' => 150000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $respPartial = $this->actingAs($finance)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$po3->id, $po4->id],
            'amount' => 200000,
            'rounding_type' => 'none',
            'rounding_amount' => 0,
            'payment_date' => '2026-12-17',
            'payment_method' => 'transfer_bank',
            'bank_name' => 'BCA SJB',
        ]);

        $respPartial->assertRedirect();
        $respPartial->assertSessionHas('status');

        $po3->refresh();
        $po4->refresh();
        $this->assertSame('paid', $po3->payment_status);
        $this->assertEquals(0.0, (float) $po3->outstanding_amount);
        $this->assertSame('partial', $po4->payment_status);
        $this->assertEquals(50000.0, (float) $po4->paid_amount);
        $this->assertEquals(100000.0, (float) $po4->outstanding_amount);
    }

    public function test_ap_batch_payment_rejects_excess_amount_without_overpayment_rounding(): void
    {
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE]);
        $supplier = Supplier::create(['name' => 'PT Over Limit', 'status' => 'active']);
        $po = SupplierPO::create([
            'id' => 'SPO-OVR-001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0915',
            'order_date' => '2026-12-16',
            'subtotal' => 100000,
            'total_amount' => 100000,
            'paid_amount' => 0,
            'outstanding_amount' => 100000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $resp = $this->actingAs($finance)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$po->id],
            'amount' => 150000,
            'rounding_type' => 'none',
            'rounding_amount' => 0,
            'payment_date' => '2026-12-17',
            'payment_method' => 'transfer_bank',
        ]);

        $resp->assertRedirect();
        $resp->assertSessionHas('error');
        $this->assertSame('unpaid', $po->fresh()->payment_status);
    }

    public function test_ap_batch_payment_generates_shared_batch_code_and_combined_receipt_pdf(): void
    {
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE]);
        $supplier = Supplier::create(['name' => 'JAYA SENTOSA AKS', 'status' => 'active']);

        $po1 = SupplierPO::create([
            'id' => 'SPO-RCP-001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0995',
            'reference_number' => 'SI.2026.12.16.008',
            'order_date' => '2026-12-16',
            'subtotal' => 190000,
            'total_amount' => 190000,
            'paid_amount' => 0,
            'outstanding_amount' => 190000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $po2 = SupplierPO::create([
            'id' => 'SPO-RCP-002',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0996',
            'reference_number' => 'SI.2026.12.14.009',
            'order_date' => '2026-12-14',
            'subtotal' => 340000,
            'total_amount' => 340000,
            'paid_amount' => 0,
            'outstanding_amount' => 340000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $resp = $this->actingAs($finance)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$po1->id, $po2->id],
            'amount' => 530000,
            'payment_date' => '2026-12-17',
            'payment_method' => 'transfer_bank',
            'bank_name' => 'BCA SJB',
            'reference_number' => 'MBLITE 261217124715145',
        ]);

        $resp->assertRedirect();
        $resp->assertSessionHas('ap_batch_code');
        $resp->assertSessionHas('ap_batch_receipt_url');

        $pay1 = SupplierPoPayment::where('supplier_po_id', $po1->id)->firstOrFail();
        $pay2 = SupplierPoPayment::where('supplier_po_id', $po2->id)->firstOrFail();

        $this->assertNotEmpty($pay1->batch_code);
        $this->assertSame($pay1->batch_code, $pay2->batch_code);

        // AP listing, showHutang, and finance report display combined batch receipt link
        $this->actingAs($finance)->get(route('finance.ap'))
            ->assertOk()
            ->assertSee('Bukti Gabungan')
            ->assertSee(route('finance.ap.batch-receipt', $pay1->batch_code), false);

        $this->actingAs($finance)->get(route('finance.ap.show', $po1->id))
            ->assertOk()
            ->assertSee('Print Bukti Gabungan 1x TF (PDF)')
            ->assertSee('Batch: ' . $pay1->batch_code);

        $this->actingAs($finance)->get(route('finance.report'))
            ->assertOk()
            ->assertSee(route('finance.ap.batch-receipt', $pay1->batch_code), false);

        // Combined batch receipt view contains BOTH POs and single combined transfer total Rp 530.000
        $batchPayments = SupplierPoPayment::with(['supplierPo.supplier', 'user'])
            ->where('batch_code', $pay1->batch_code)
            ->orderBy('id')
            ->get();
        $renderedHtml = view('finance.pdf.ap-batch-payment-receipt', [
            'batchCode' => $pay1->batch_code,
            'payments' => $batchPayments,
            'printedBy' => 'Finance',
            'printedAt' => now(),
        ])->render();
        $this->assertStringContainsString('P-26/12/0995', $renderedHtml);
        $this->assertStringContainsString('P-26/12/0996', $renderedHtml);
        $this->assertStringContainsString('Rp 530.000', $renderedHtml);
        $this->assertStringContainsString('Lima Ratus Tiga Puluh Ribu Rupiah', $renderedHtml);

        // Batch PDF route AND default per-PO receipt route return PDF cleanly; unknown batch -> 404
        $pdfBatch = $this->actingAs($finance)->get(route('finance.ap.batch-receipt', $pay1->batch_code));
        $pdfBatch->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfBatch->headers->get('content-type'));

        $pdfFromPo = $this->actingAs($finance)->get(route('finance.ap.receipt', $po1->id));
        $pdfFromPo->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfFromPo->headers->get('content-type'));

        $pdfSingle = $this->actingAs($finance)->get(route('finance.ap.receipt', ['supplierPo' => $po1->id, 'scope' => 'single']));
        $pdfSingle->assertOk();

        $this->actingAs($finance)->get(route('finance.ap.batch-receipt', 'BTH-AP-999999-9999'))
            ->assertNotFound();
    }

    public function test_ar_batch_payment_generates_shared_batch_code_and_combined_receipt_pdf(): void
    {
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE]);

        $so1 = \App\Models\SalesOrder::create([
            'customer_name' => 'PT Customer Gabungan',
            'customer_po_number' => 'PO-AR-RCP-1',
            'order_date' => '2026-12-16',
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'subtotal' => 150000,
            'tax_amount' => 0,
            'grand_total' => 150000,
        ]);
        $inv1 = \App\Models\Invoice::create([
            'sales_order_id' => $so1->id,
            'invoice_number' => 'INV-AR-RCP-001',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_non_pajak',
            'invoice_date' => '2026-12-16',
            'status' => 'outstanding',
            'subtotal' => 150000,
            'tax_amount' => 0,
            'grand_total' => 150000,
            'paid_amount' => 0,
            'outstanding_amount' => 150000,
        ]);

        $so2 = \App\Models\SalesOrder::create([
            'customer_name' => 'PT Customer Gabungan',
            'customer_po_number' => 'PO-AR-RCP-2',
            'order_date' => '2026-12-16',
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'subtotal' => 250000,
            'tax_amount' => 0,
            'grand_total' => 250000,
        ]);
        $inv2 = \App\Models\Invoice::create([
            'sales_order_id' => $so2->id,
            'invoice_number' => 'INV-AR-RCP-002',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_non_pajak',
            'invoice_date' => '2026-12-16',
            'status' => 'outstanding',
            'subtotal' => 250000,
            'tax_amount' => 0,
            'grand_total' => 250000,
            'paid_amount' => 0,
            'outstanding_amount' => 250000,
        ]);

        $resp = $this->actingAs($finance)->post(route('finance.payment.batch'), [
            'invoice_ids' => [$inv1->id, $inv2->id],
            'payment_date' => '2026-12-17',
            'method' => 'transfer_bank',
            'receiving_account' => 'bca_sjb',
            'reference_number' => 'TRF-AR-400',
        ]);

        $resp->assertRedirect();
        $resp->assertSessionHas('ar_batch_code');
        $resp->assertSessionHas('ar_batch_receipt_url');

        $pay1 = \App\Models\InvoicePayment::where('invoice_id', $inv1->id)->firstOrFail();
        $pay2 = \App\Models\InvoicePayment::where('invoice_id', $inv2->id)->firstOrFail();
        $this->assertNotEmpty($pay1->batch_code);
        $this->assertSame($pay1->batch_code, $pay2->batch_code);

        $pdfResp = $this->actingAs($finance)->get(route('finance.ar.batch-receipt', $pay1->batch_code));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));

        $this->actingAs($finance)->get(route('finance.invoices.receipt', $inv1->id))->assertOk();
    }
}
