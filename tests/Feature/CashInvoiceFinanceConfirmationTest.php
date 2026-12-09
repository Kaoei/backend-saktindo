<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CashInvoiceFinanceConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private User $salesUser;
    private User $financeUser;
    private SupplierProduct $product;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create([
            'name' => 'Sales',
            'slug' => User::ROLE_SALES,
            'permissions' => ['dashboard', 'sales_finance.view', 'sales_finance.create', 'sales_finance.edit'],
            'is_system' => true,
        ]);

        Role::create([
            'name' => 'Finance',
            'slug' => User::ROLE_FINANCE,
            'permissions' => ['dashboard', 'sales_finance.view', 'sales_finance.create', 'sales_finance.edit'],
            'is_system' => true,
        ]);

        $this->salesUser = User::factory()->create(['role' => User::ROLE_SALES]);
        $this->financeUser = User::factory()->create(['role' => User::ROLE_FINANCE]);

        $supplier = Supplier::create(['name' => 'Supplier Test Cash', 'status' => 'active']);
        $this->product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-CASH-01',
            'item_name' => 'Sonic Bulb 15W CDL Hannochs',
            'unit' => 'pcs',
            'purchase_price' => 15000,
            'selling_price' => 25000,
            'stock' => 100,
        ]);
    }

    public function test_cash_customer_invoice_stays_outstanding_until_finance_confirms_payment_method(): void
    {
        // 1. Sales saves SO with customer "CASH 3" and status "invoice" (auto-provisioned invoice)
        $this->actingAs($this->salesUser)
            ->post(route('sales-finance.store'), [
                'customer_id' => '',
                'customer_name' => 'CASH 3',
                'is_walk_in' => '1',
                'order_date' => now()->toDateString(),
                'order_status' => 'invoice',
                'sales_type' => 'js',
                'items' => [[
                    'product_code' => $this->product->id,
                    'unit' => 'pcs',
                    'quantity' => 2,
                    'unit_price' => 25000,
                ]],
            ])
            ->assertRedirect();

        $so = SalesOrder::where('customer_name', 'CASH 3')->latest('id')->firstOrFail();
        $invoice = Invoice::findOrFail($so->invoice_id);

        // Must NOT be auto-paid
        $this->assertEquals('outstanding', $invoice->status);
        $this->assertEquals(0.0, (float) $invoice->paid_amount);
        $this->assertEquals(50000.0, (float) $invoice->outstanding_amount);
        $this->assertDatabaseMissing('invoice_payments', [
            'invoice_id' => $invoice->id,
        ]);

        // 2. Sales cannot see quick confirm button and gets 403 if trying to POST payment
        $this->actingAs($this->salesUser)
            ->get(route('sales-finance.invoices.js'))
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertDontSee('btn-sf-confirm-payment');

        $this->actingAs($this->salesUser)
            ->post(route('finance.payment.store', $invoice->id), [
                'type' => 'ar',
                'id' => $invoice->id,
                'payment_date' => now()->toDateString(),
                'method' => 'cash',
                'receiving_account' => 'js',
                'amount' => 50000,
            ])
            ->assertStatus(403);

        // 3. Finance must choose a valid payment method from dropdown
        $this->actingAs($this->financeUser)
            ->post(route('finance.payment.store', $invoice->id), [
                'type' => 'ar',
                'id' => $invoice->id,
                'payment_date' => now()->toDateString(),
                'method' => '',
                'receiving_account' => 'js',
                'amount' => 50000,
            ])
            ->assertSessionHasErrors('payment_method');

        $this->assertEquals('outstanding', $invoice->fresh()->status);

        // 4. Finance confirms payment via dropdown (e.g., QRIS)
        $this->actingAs($this->financeUser)
            ->post(route('finance.payment.store', $invoice->id), [
                'type' => 'ar',
                'id' => $invoice->id,
                'payment_date' => now()->toDateString(),
                'method' => 'qris',
                'receiving_account' => 'bca_js',
                'amount' => 50000,
                'notes' => 'Pembayaran QRIS dikonfirmasi Finance',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $invoice->refresh();
        $this->assertEquals('paid', $invoice->status);
        $this->assertEquals(50000.0, (float) $invoice->paid_amount);
        $this->assertEquals(0.0, (float) $invoice->outstanding_amount);

        $this->assertDatabaseHas('invoice_payments', [
            'invoice_id' => $invoice->id,
            'method' => 'qris',
            'receiving_account' => 'js',
            'bank_name' => 'BCA JS',
            'amount' => 50000.0,
        ]);
    }

    public function test_manual_generate_invoice_for_cash_customer_is_not_auto_paid(): void
    {
        $so = SalesOrder::create([
            'customer_name' => 'CASH 2',
            'customer_po_number' => 'PO-CASH2-MANUAL',
            'po_date' => now()->toDateString(),
            'order_date' => now()->toDateString(),
            'sales_type' => 'js',
            'order_status' => 'confirmed',
            'stock_status' => 'available',
            'subtotal' => 75000,
            'tax_amount' => 0,
            'grand_total' => 75000,
        ]);

        $this->actingAs($this->salesUser)
            ->post(route('sales-finance.invoice.generate', $so), [
                'tax_type' => 'js',
                'invoice_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('sales-finance.show', $so));

        $invoice = Invoice::findOrFail($so->fresh()->invoice_id);
        $this->assertEquals('outstanding', $invoice->status);
        $this->assertEquals(0.0, (float) $invoice->paid_amount);
        $this->assertEquals(75000.0, (float) $invoice->outstanding_amount);
        $this->assertDatabaseMissing('invoice_payments', [
            'invoice_id' => $invoice->id,
        ]);
    }
}
