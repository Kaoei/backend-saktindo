<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\WarehouseTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashPaymentWithChangeTest extends TestCase
{
    use RefreshDatabase;

    private User $financeUser;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(
            ['slug' => User::ROLE_FINANCE],
            [
                'name' => 'Finance',
                'permissions' => [
                    'dashboard',
                    'finance.view',
                    'finance.create',
                    'finance.edit',
                    'sales_finance.view',
                    'sales_finance.create',
                    'sales_finance.edit',
                ],
                'is_system' => true,
            ]
        );

        $this->financeUser = User::factory()->create([
            'role' => User::ROLE_FINANCE,
            'name' => 'Kasir Finance',
        ]);
    }

    private function createInvoice(string $suffix, float $total, string $taxType = 'js', bool $withCompletedWarehouseTask = false): array
    {
        $so = SalesOrder::create([
            'id' => 'SO-CASH-' . $suffix,
            'customer_name' => 'CASH CUSTOMER ' . $suffix,
            'customer_po_number' => 'PO-CASH-' . $suffix,
            'order_date' => '2026-12-17',
            'sales_type' => $taxType === 'js' ? 'js' : 'sales',
            'order_status' => 'invoiced',
            'subtotal' => $total,
            'tax_amount' => 0,
            'grand_total' => $total,
            'total_amount' => $total,
        ]);

        $invoice = Invoice::create([
            'id' => 'INV-CASH-' . $suffix,
            'sales_order_id' => $so->id,
            'invoice_number' => 'J-2026-12-' . $suffix,
            'invoice_type' => 'normal',
            'tax_type' => $taxType,
            'invoice_date' => '2026-12-17',
            'due_date' => '2026-12-31',
            'status' => 'outstanding',
            'subtotal' => $total,
            'tax_amount' => 0,
            'grand_total' => $total,
            'paid_amount' => 0,
            'outstanding_amount' => $total,
        ]);

        $so->update(['invoice_id' => $invoice->id]);

        if ($withCompletedWarehouseTask) {
            WarehouseTask::create([
                'id' => 'WTASK-CASH-' . $suffix,
                'sales_order_id' => $so->id,
                'invoice_id' => $invoice->id,
                'status' => 'completed',
            ]);
        }

        return [$so, $invoice];
    }

    public function test_finance_ar_cash_payment_exceeding_invoice_records_change_and_settles_exact_amount(): void
    {
        [$so, $invoice] = $this->createInvoice('001', 30000.00);

        $response = $this->actingAs($this->financeUser)->post(route('finance.payment.store', $invoice->id), [
            'type' => 'ar',
            'id' => $invoice->id,
            'payment_date' => '2026-12-17',
            'method' => 'cash',
            'receiving_account' => 'js',
            'amount' => 50000,
            'notes' => 'Bayar tunai pecahan 50rb',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status', function (string $msg) {
            return str_contains($msg, '50.000') && str_contains($msg, '20.000');
        });

        $invoice->refresh();
        $so->refresh();

        $this->assertSame('paid', $invoice->status);
        $this->assertEquals(30000.00, (float) $invoice->paid_amount);
        $this->assertEquals(0.00, (float) $invoice->outstanding_amount);
        $this->assertSame('completed', $so->order_status);

        $payment = InvoicePayment::where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertEquals(30000.00, (float) $payment->amount);
        $this->assertEquals(50000.00, (float) $payment->cash_received);
        $this->assertEquals(20000.00, (float) $payment->change_amount);

        // Detail Piutang & Laporan Pelunasan menampilkan info Tunai & Kembalian
        $showRes = $this->actingAs($this->financeUser)->get(route('finance.showPiutang', $invoice->id));
        $showRes->assertOk();
        $showRes->assertSee('Tunai: Rp 50.000');
        $showRes->assertSee('Kembalian: Rp 20.000');

        $reportRes = $this->actingAs($this->financeUser)->get(route('finance.report'));
        $reportRes->assertOk();
        $reportRes->assertSee('Tunai: Rp 50.000');
        $reportRes->assertSee('Kembalian: Rp 20.000');

        // Print Kwitansi PDF tidak error
        $pdfRes = $this->actingAs($this->financeUser)->get(route('finance.payments.receipt', $payment->id));
        $pdfRes->assertOk();
    }

    public function test_sales_finance_invoice_cash_payment_exceeding_invoice_records_change_and_settles_exact_amount(): void
    {
        [$so, $invoice] = $this->createInvoice('002', 30000.00, 'js', true);

        $response = $this->actingAs($this->financeUser)->post(route('invoices.payments.store', $invoice->id), [
            'payment_date' => '2026-12-17',
            'method' => 'cash',
            'receiving_account' => 'js',
            'amount' => 50000,
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('status', function (string $msg) {
            return str_contains($msg, '50.000') && str_contains($msg, '20.000');
        });

        $invoice->refresh();
        $so->refresh();

        $this->assertSame('paid', $invoice->status);
        $this->assertEquals(30000.00, (float) $invoice->paid_amount);
        $this->assertEquals(0.00, (float) $invoice->outstanding_amount);
        $this->assertSame('completed', $so->order_status);

        $payment = InvoicePayment::where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertEquals(30000.00, (float) $payment->amount);
        $this->assertEquals(50000.00, (float) $payment->cash_received);
        $this->assertEquals(20000.00, (float) $payment->change_amount);

        $soShow = $this->actingAs($this->financeUser)->get(route('sales-finance.show', $so->id));
        $soShow->assertOk();
        $soShow->assertSee('Tunai: Rp 50.000');
        $soShow->assertSee('Kembalian: Rp 20.000');
    }

    public function test_partial_then_cash_with_change_computes_exact_remaining_change(): void
    {
        [, $invoice] = $this->createInvoice('003', 30000.00);

        // 1. Bayar sebagian Rp 10.000
        $this->actingAs($this->financeUser)->post(route('finance.payment.store', $invoice->id), [
            'type' => 'ar',
            'id' => $invoice->id,
            'payment_date' => '2026-12-17',
            'method' => 'cash',
            'receiving_account' => 'js',
            'amount' => 10000,
        ])->assertRedirect()->assertSessionHas('status');

        $invoice->refresh();
        $this->assertSame('partial', $invoice->status);
        $this->assertEquals(20000.00, (float) $invoice->outstanding_amount);

        // 2. Lunasi sisa Rp 20.000 dengan uang tunai Rp 50.000 -> kembalian Rp 30.000
        $this->actingAs($this->financeUser)->post(route('finance.payment.store', $invoice->id), [
            'type' => 'ar',
            'id' => $invoice->id,
            'payment_date' => '2026-12-17',
            'method' => 'cash',
            'receiving_account' => 'js',
            'amount' => 50000,
        ])->assertRedirect()->assertSessionHas('status');

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals(30000.00, (float) $invoice->paid_amount);
        $this->assertEquals(0.00, (float) $invoice->outstanding_amount);

        $secondPayment = InvoicePayment::where('invoice_id', $invoice->id)->latest('id')->firstOrFail();
        $this->assertEquals(20000.00, (float) $secondPayment->amount);
        $this->assertEquals(50000.00, (float) $secondPayment->cash_received);
        $this->assertEquals(30000.00, (float) $secondPayment->change_amount);
    }

    public function test_decimal_precision_and_underpayment_rounding_with_cash_change(): void
    {
        [, $invoice1] = $this->createInvoice('004', 30000.25);

        $this->actingAs($this->financeUser)->post(route('finance.payment.store', $invoice1->id), [
            'type' => 'ar',
            'id' => $invoice1->id,
            'payment_date' => '2026-12-17',
            'method' => 'cash',
            'receiving_account' => 'js',
            'amount' => 50000,
        ])->assertRedirect()->assertSessionHas('status');

        $pay1 = InvoicePayment::where('invoice_id', $invoice1->id)->firstOrFail();
        $this->assertSame('30000.25', (string) $pay1->amount);
        $this->assertSame('50000.00', (string) $pay1->cash_received);
        $this->assertSame('19999.75', (string) $pay1->change_amount);

        [, $invoice2] = $this->createInvoice('005', 30000.50);

        $this->actingAs($this->financeUser)->post(route('finance.payment.store', $invoice2->id), [
            'type' => 'ar',
            'id' => $invoice2->id,
            'payment_date' => '2026-12-17',
            'method' => 'cash',
            'receiving_account' => 'js',
            'amount' => 50000,
            'rounding_type' => 'underpayment',
            'rounding_amount' => 0.50,
        ])->assertRedirect()->assertSessionHas('status');

        $invoice2->refresh();
        $this->assertSame('paid', $invoice2->status);
        $this->assertEquals(0.00, (float) $invoice2->outstanding_amount);

        $pay2 = InvoicePayment::where('invoice_id', $invoice2->id)->firstOrFail();
        $this->assertSame('30000.00', (string) $pay2->amount);
        $this->assertSame('50000.00', (string) $pay2->cash_received);
        $this->assertSame('20000.00', (string) $pay2->change_amount);
    }

    public function test_non_cash_payment_exceeding_invoice_is_still_rejected_on_both_endpoints(): void
    {
        [, $invoiceAr] = $this->createInvoice('006', 30000.00);
        [, $invoiceSf] = $this->createInvoice('007', 30000.00, 'js', true);

        // Finance AR transfer_bank > outstanding -> rejected
        $resAr = $this->actingAs($this->financeUser)->post(route('finance.payment.store', $invoiceAr->id), [
            'type' => 'ar',
            'id' => $invoiceAr->id,
            'payment_date' => '2026-12-17',
            'method' => 'transfer_bank',
            'receiving_account' => 'bca_js',
            'amount' => 50000,
        ]);
        $resAr->assertRedirect();
        $resAr->assertSessionHas('error');
        $this->assertDatabaseMissing('invoice_payments', ['invoice_id' => $invoiceAr->id]);

        // Sales Finance QRIS > outstanding -> rejected
        $resSf = $this->actingAs($this->financeUser)->post(route('invoices.payments.store', $invoiceSf->id), [
            'payment_date' => '2026-12-17',
            'method' => 'qris',
            'receiving_account' => 'bca_js',
            'amount' => 50000,
        ]);
        $resSf->assertRedirect();
        $resSf->assertSessionHasErrors('amount');
        $this->assertDatabaseMissing('invoice_payments', ['invoice_id' => $invoiceSf->id]);
    }

    public function test_all_five_payment_ui_views_render_cash_change_calculator(): void
    {
        [$so, $invoice] = $this->createInvoice('008', 30000.00, 'js', true);

        $this->actingAs($this->financeUser)->get(route('finance.ar'))
            ->assertOk()
            ->assertSee('ar-modal-cash-change-box')
            ->assertSee('btn-ar-modal-exact-cash')
            ->assertSee('batch-cash-fields')
            ->assertSee('batch-cash-received')
            ->assertDontSee('class="text-muted d-block mt-1" id="ar-modal-cash-hint"', false);

        $this->actingAs($this->financeUser)->get(route('finance.payment.form', $invoice->id))
            ->assertOk()
            ->assertSee('piutang-cash-change-box')
            ->assertSee('btn-piutang-exact-cash');

        $this->actingAs($this->financeUser)->get(route('finance.receivables'))
            ->assertOk()
            ->assertSee('ar-modal-cash-change-box')
            ->assertSee('btn-ar-modal-exact-cash')
            ->assertDontSee('class="text-muted d-block mt-1" id="ar-modal-cash-hint"', false);

        $this->actingAs($this->financeUser)->get(route('sales-finance.invoices.js'))
            ->assertOk()
            ->assertSee('sf-modal-cash-change-box')
            ->assertSee('btn-sf-modal-exact-cash')
            ->assertDontSee('class="text-muted d-block mt-1" id="sf-modal-cash-hint"', false);

        $this->actingAs($this->financeUser)->get(route('sales-finance.show', $so->id))
            ->assertOk()
            ->assertSee('so-cash-change-box')
            ->assertSee('btn-so-exact-cash')
            ->assertDontSee('class="text-muted d-block mt-1" id="so-cash-hint"', false);
    }

    public function test_ar_batch_cash_payment_records_exact_cash_received_and_change_without_double_counting(): void
    {
        [, $inv1] = $this->createInvoice('009', 10000.00);
        [, $inv2] = $this->createInvoice('010', 20000.00);

        // Underpayment for batch cash must be rejected cleanly with zero partial writes
        $rejectRes = $this->actingAs($this->financeUser)->post(route('finance.payment.batch'), [
            'invoice_ids' => [$inv1->id, $inv2->id],
            'payment_date' => '2026-12-24',
            'method' => 'cash',
            'receiving_account' => 'js',
            'cash_received' => 25000,
        ]);
        $rejectRes->assertRedirect()->assertSessionHas('error');
        $this->assertEquals(0, InvoicePayment::whereIn('invoice_id', [$inv1->id, $inv2->id])->count());

        // Exact example: total 30.000 paid with 50.000 cash -> kembalian 20.000
        $okRes = $this->actingAs($this->financeUser)->post(route('finance.payment.batch'), [
            'invoice_ids' => [$inv1->id, $inv2->id],
            'payment_date' => '2026-12-24',
            'method' => 'cash',
            'receiving_account' => 'js',
            'cash_received' => 50000,
        ]);
        $okRes->assertRedirect();
        $okRes->assertSessionHas('status', function (string $msg) {
            return str_contains($msg, '50.000') && str_contains($msg, '20.000');
        });

        $inv1->refresh();
        $inv2->refresh();
        $this->assertSame('paid', $inv1->status);
        $this->assertSame('paid', $inv2->status);

        $payments = InvoicePayment::whereIn('invoice_id', [$inv1->id, $inv2->id])->orderBy('id')->get();
        $this->assertCount(2, $payments);
        $this->assertSame('30000.00', number_format((float) $payments->sum('amount'), 2, '.', ''));
        $this->assertSame('50000.00', number_format((float) $payments->sum('cash_received'), 2, '.', ''));
        $this->assertSame('20000.00', number_format((float) $payments->sum('change_amount'), 2, '.', ''));

        $batchCode = (string) $payments->first()->batch_code;
        $this->assertNotSame('', $batchCode);
        $receiptRes = $this->actingAs($this->financeUser)->get(route('finance.ar.batch-receipt', $batchCode));
        $receiptRes->assertOk();
    }
}
