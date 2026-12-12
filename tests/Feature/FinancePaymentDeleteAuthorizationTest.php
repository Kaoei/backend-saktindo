<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Master_customer;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierPoPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancePaymentDeleteAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function createArFixture(): array
    {
        $customer = Master_customer::create([
            'id' => 'CUST-DELPAY-01',
            'nama_customer' => 'PT Customer Hapus Bayar',
            'nama_pic' => 'Andi',
            'nomor_hp' => '08123456789',
            'alamat' => 'Jakarta',
            'kota' => 'Jakarta',
        ]);

        $so = SalesOrder::create([
            'id' => 'SO-DELPAY-01',
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-DELPAY-01',
            'order_date' => now()->toDateString(),
            'sales_type' => 'js',
            'order_status' => 'completed',
            'subtotal' => 1000000,
            'grand_total' => 1000000,
        ]);

        $invoice = Invoice::create([
            'id' => 'INV-DELPAY-01',
            'sales_order_id' => $so->id,
            'invoice_number' => 'J-2026-12-8801',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'subtotal' => 1000000,
            'grand_total' => 1000000,
            'paid_amount' => 1000000,
            'outstanding_amount' => 0,
            'status' => 'paid',
        ]);

        $so->update(['invoice_id' => $invoice->id]);

        $payment = InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'payment_number' => 'PAY-202612-8801',
            'payment_date' => now()->toDateString(),
            'method' => 'transfer_bank',
            'receiving_account' => 'js',
            'amount' => 1000000,
        ]);

        return [$so, $invoice, $payment];
    }

    private function createApFixture(): array
    {
        $supplier = Supplier::create([
            'name' => 'Supplier Hapus Bayar',
            'status' => 'active',
        ]);

        $po = SupplierPO::create([
            'id' => 'SPO-DELPAY-01',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/8801',
            'order_date' => now()->toDateString(),
            'total_amount' => 1000000,
            'paid_amount' => 1000000,
            'outstanding_amount' => 0,
            'payment_status' => 'paid',
            'status' => 'received',
        ]);

        $pay1 = SupplierPoPayment::create([
            'supplier_po_id' => $po->id,
            'payment_number' => 'PAY-AP-202612-8801',
            'payment_date' => now()->toDateString(),
            'amount' => 400000,
            'payment_method' => 'transfer_bank',
        ]);

        $pay2 = SupplierPoPayment::create([
            'supplier_po_id' => $po->id,
            'payment_number' => 'PAY-AP-202612-8802',
            'payment_date' => now()->toDateString(),
            'amount' => 600000,
            'payment_method' => 'cash',
        ]);

        return [$po, $pay1, $pay2];
    }

    public function test_super_admin_can_see_delete_buttons_and_delete_ar_and_ap_payments(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        [$so, $invoice, $arPayment] = $this->createArFixture();
        [$po, $apPay1, $apPay2] = $this->createApFixture();

        $arDeleteUrl = route('finance.ar.payments.destroy', [$invoice->id, $arPayment->id]);
        $apDeleteUrl = route('finance.ap.payments.destroy', [$po->id, $apPay2->id]);

        // Super Admin sees delete button on all 4 views
        $this->actingAs($superAdmin)->get(route('finance.showPiutang', $invoice->id))
            ->assertOk()
            ->assertSee($arDeleteUrl, false);

        $this->actingAs($superAdmin)->get(route('sales-finance.show', $so->id))
            ->assertOk()
            ->assertSee($arDeleteUrl, false);

        $this->actingAs($superAdmin)->get(route('finance.ap.show', $po->id))
            ->assertOk()
            ->assertSee($apDeleteUrl, false);

        $this->actingAs($superAdmin)->get(route('finance.report'))
            ->assertOk()
            ->assertSee($arDeleteUrl, false)
            ->assertSee($apDeleteUrl, false);

        // Delete AR payment -> recalculates invoice to outstanding & reverts completed SO to invoiced
        $this->actingAs($superAdmin)
            ->delete($arDeleteUrl)
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('invoice_payments', ['id' => $arPayment->id]);
        $invoice->refresh();
        $so->refresh();
        $this->assertEquals(0.0, (float) $invoice->paid_amount);
        $this->assertEquals(1000000.0, (float) $invoice->outstanding_amount);
        $this->assertEquals('outstanding', $invoice->status);
        $this->assertEquals('invoiced', $so->order_status);

        // Delete 2nd AP payment (600k) -> PO becomes partial (paid 400k, outstanding 600k)
        $this->actingAs($superAdmin)
            ->delete($apDeleteUrl)
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('supplier_po_payments', ['id' => $apPay2->id]);
        $po->refresh();
        $this->assertEquals(400000.0, (float) $po->paid_amount);
        $this->assertEquals(600000.0, (float) $po->outstanding_amount);
        $this->assertEquals('partial', $po->payment_status);

        // Delete 1st AP payment (400k) -> PO becomes unpaid (paid 0, outstanding 1M)
        $this->actingAs($superAdmin)
            ->delete(route('finance.ap.payments.destroy', [$po->id, $apPay1->id]))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('supplier_po_payments', ['id' => $apPay1->id]);
        $po->refresh();
        $this->assertEquals(0.0, (float) $po->paid_amount);
        $this->assertEquals(1000000.0, (float) $po->outstanding_amount);
        $this->assertEquals('unpaid', $po->payment_status);
    }

    public function test_non_super_admin_cannot_see_or_execute_payment_delete(): void
    {
        [$so, $invoice, $arPayment] = $this->createArFixture();
        [$po, $apPay1] = $this->createApFixture();

        \App\Models\Role::create([
            'name' => 'Sales',
            'slug' => User::ROLE_SALES,
            'permissions' => ['sales_finance.view', 'sales_finance.create', 'sales_finance.edit'],
        ]);

        $arDeleteUrl = route('finance.ar.payments.destroy', [$invoice->id, $arPayment->id]);
        $apDeleteUrl = route('finance.ap.payments.destroy', [$po->id, $apPay1->id]);

        foreach ([User::ROLE_FINANCE, User::ROLE_SALES, User::ROLE_GUDANG] as $role) {
            $user = User::factory()->create(['role' => $role]);

            // Direct DELETE requests are strictly forbidden (403)
            $this->actingAs($user)->delete($arDeleteUrl)->assertForbidden();
            $this->actingAs($user)->delete($apDeleteUrl)->assertForbidden();

            // Finance/Sales views must not expose the delete action URL to non-Super Admin
            if ($role === User::ROLE_FINANCE) {
                $this->actingAs($user)->get(route('finance.showPiutang', $invoice->id))
                    ->assertOk()
                    ->assertDontSee($arDeleteUrl, false);

                $this->actingAs($user)->get(route('finance.ap.show', $po->id))
                    ->assertOk()
                    ->assertDontSee($apDeleteUrl, false);

                $this->actingAs($user)->get(route('finance.report'))
                    ->assertOk()
                    ->assertDontSee($arDeleteUrl, false)
                    ->assertDontSee($apDeleteUrl, false);
            }

            if ($role === User::ROLE_SALES) {
                $this->actingAs($user)->get(route('sales-finance.show', $so->id))
                    ->assertOk()
                    ->assertDontSee($arDeleteUrl, false);
            }
        }

        // Both payments remain intact in database
        $this->assertDatabaseHas('invoice_payments', ['id' => $arPayment->id]);
        $this->assertDatabaseHas('supplier_po_payments', ['id' => $apPay1->id]);
    }

    public function test_delete_rejects_mismatched_parent_invoice_or_supplier_po(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        [, $invoice, $arPayment] = $this->createArFixture();
        [$po, $apPay1] = $this->createApFixture();

        $otherInvoice = Invoice::create([
            'id' => 'INV-DELPAY-OTHER',
            'invoice_number' => 'J-2026-12-8899',
            'invoice_date' => now()->toDateString(),
            'subtotal' => 500000,
            'grand_total' => 500000,
            'paid_amount' => 0,
            'outstanding_amount' => 500000,
            'status' => 'outstanding',
        ]);

        $otherPo = SupplierPO::create([
            'id' => 'SPO-DELPAY-OTHER',
            'supplier_id' => $po->supplier_id,
            'po_number' => 'P-26/12/8899',
            'order_date' => now()->toDateString(),
            'total_amount' => 500000,
            'paid_amount' => 0,
            'outstanding_amount' => 500000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $this->actingAs($superAdmin)
            ->delete(route('finance.ar.payments.destroy', [$otherInvoice->id, $arPayment->id]))
            ->assertNotFound();

        $this->actingAs($superAdmin)
            ->delete(route('finance.ap.payments.destroy', [$otherPo->id, $apPay1->id]))
            ->assertNotFound();

        $this->assertDatabaseHas('invoice_payments', ['id' => $arPayment->id]);
        $this->assertDatabaseHas('supplier_po_payments', ['id' => $apPay1->id]);
    }
}
