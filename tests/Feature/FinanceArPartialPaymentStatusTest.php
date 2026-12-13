<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FinanceArPartialPaymentStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoices_status_column_is_string_type_supporting_partial_and_cancelled(): void
    {
        $columnType = strtolower((string) Schema::getColumnType('invoices', 'status'));

        $this->assertContains($columnType, ['varchar', 'string', 'text'], "Expected string-compatible column type for invoices.status, got: {$columnType}");
    }

    public function test_finance_ar_can_record_partial_then_full_payment(): void
    {
        $financeUser = User::factory()->create([
            'role' => User::ROLE_FINANCE,
            'name' => 'Tim Finance',
        ]);

        $so = SalesOrder::create([
            'id' => 'SO-202612-9001',
            'customer_name' => 'CASH 1',
            'customer_po_number' => 'PO-TEST-9001',
            'order_date' => '2026-12-12',
            'sales_type' => 'sales',
            'order_status' => 'invoiced',
            'subtotal' => 123000,
            'tax_amount' => 0,
            'grand_total' => 123000,
            'total_amount' => 123000,
        ]);

        $invoice = Invoice::create([
            'id' => 'INV-202612-9001',
            'sales_order_id' => $so->id,
            'invoice_number' => 'C-2026-12-9001',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_non_pajak',
            'invoice_date' => '2026-12-12',
            'status' => 'outstanding',
            'subtotal' => 123000,
            'tax_amount' => 0,
            'grand_total' => 123000,
            'paid_amount' => 0,
            'outstanding_amount' => 123000,
        ]);

        // 1. Partial payment via Finance AR
        $partialResponse = $this->actingAs($financeUser)->post(route('finance.payment.store', $invoice->id), [
            'type' => 'ar',
            'id' => $invoice->id,
            'payment_date' => '2026-12-12',
            'method' => 'cash',
            'receiving_account' => 'sjb',
            'amount' => 50000,
        ]);

        $partialResponse->assertRedirect();
        $partialResponse->assertSessionHas('status');

        $invoice->refresh();
        $this->assertSame('partial', $invoice->status);
        $this->assertEquals(50000.0, (float) $invoice->paid_amount);
        $this->assertEquals(73000.0, (float) $invoice->outstanding_amount);

        // AR page still shows Konfirmasi Pelunasan for partial invoice and uses Bootstrap 5.0.0-alpha3 safe modal open
        $arPage = $this->actingAs($financeUser)->get(route('finance.ar'));
        $arPage->assertOk();
        $arPage->assertSee('C-2026-12-9001');
        $arPage->assertSee('Konfirmasi Pelunasan');
        $arPage->assertSee('bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl)', false);

        // 2. Remaining payment settles invoice to paid
        $fullResponse = $this->actingAs($financeUser)->post(route('finance.payment.store', $invoice->id), [
            'type' => 'ar',
            'id' => $invoice->id,
            'payment_date' => '2026-12-12',
            'method' => 'transfer_bank',
            'receiving_account' => 'bca_sjb',
            'amount' => 73000,
        ]);

        $fullResponse->assertRedirect();
        $fullResponse->assertSessionHas('status');

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals(123000.0, (float) $invoice->paid_amount);
        $this->assertEquals(0.0, (float) $invoice->outstanding_amount);
    }
}
