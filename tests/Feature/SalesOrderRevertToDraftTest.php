<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Master_customer;
use App\Models\Rak;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\WarehouseTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesOrderRevertToDraftTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private Master_customer $customer;
    private SupplierProduct $product;
    private Rak $rak;
    private GudangProduct $gudangProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $this->customer = Master_customer::create([
            'nama_customer' => 'SINAR HARAPAN INDAH',
            'email' => 'sinar@example.com',
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-000001',
            'name' => 'PT Supplier Test',
        ]);

        $this->product = SupplierProduct::create([
            'id' => 'SP-000001',
            'supplier_id' => $supplier->id,
            'item_name' => 'INDS605 ROUND IB 18W 65K 2F1',
            'sku' => 'INDS605R18W65KPK',
            'last_purchase_price' => 150000,
            'unit' => 'pcs',
        ]);

        $this->rak = Rak::create([
            'rak_kode' => 'A-01',
            'location' => 'Lantai 1',
            'gudang' => 'js',
        ]);

        $this->gudangProduct = GudangProduct::create([
            'id' => 'GP-000001',
            'supplier_product_id' => $this->product->id,
            'rack_id' => $this->rak->rak_kode,
            'qty' => 20,
            'gudang_type' => 'js',
        ]);
    }

    private function createInvoicedOrder(string $poNumber = 'JS F-26120125'): SalesOrder
    {
        $response = $this->actingAs($this->superAdmin)->post(route('sales-finance.store'), [
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => $poNumber,
            'po_date' => '2026-12-09',
            'order_date' => '2026-12-09',
            'order_status' => 'invoice',
            'sales_type' => 'js',
            'apply_ppn' => 0,
            'items' => [
                [
                    'product_code' => $this->product->id,
                    'product_name' => $this->product->item_name,
                    'rack_id' => $this->rak->rak_kode,
                    'unit' => 'pcs',
                    'quantity' => 5,
                    'unit_price' => 181400,
                    'discount_1' => 0,
                ],
            ],
        ]);

        $response->assertRedirect();

        return SalesOrder::where('customer_po_number', $poNumber)->firstOrFail();
    }

    public function test_super_admin_can_revert_invoiced_sales_order_back_to_draft_and_restore_stock(): void
    {
        $order = $this->createInvoicedOrder('JS-REVERT-001');
        $invoiceId = $order->invoice_id;
        $taskId = $order->warehouse_task_reference;

        $this->assertEquals('invoiced', $order->order_status);
        $this->assertNotNull($invoiceId);
        $this->assertNotNull($taskId);

        // Stock was deducted by 5 (20 -> 15)
        $this->gudangProduct->refresh();
        $this->assertEquals(15, (int) $this->gudangProduct->qty);

        // Super Admin edits the invoiced SO and switches status back to Draft
        $response = $this->actingAs($this->superAdmin)->put(route('sales-finance.update', $order), [
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'JS-REVERT-001',
            'po_date' => '2026-12-09',
            'order_date' => '2026-12-09',
            'order_status' => 'draft',
            'sales_type' => 'js',
            'apply_ppn' => 0,
            'items' => [
                [
                    'product_code' => $this->product->id,
                    'product_name' => $this->product->item_name,
                    'rack_id' => $this->rak->rak_kode,
                    'unit' => 'pcs',
                    'quantity' => 5,
                    'unit_price' => 181400,
                    'discount_1' => 0,
                ],
            ],
        ]);

        $response->assertRedirect(route('sales-finance.show', $order));
        $response->assertSessionHas('status');

        $order->refresh();
        $this->assertEquals('draft', $order->order_status);
        $this->assertNull($order->invoice_id);
        $this->assertNull($order->warehouse_task_reference);

        // Unpaid invoice and waiting warehouse task should be cleaned up
        $this->assertNull(Invoice::find($invoiceId));
        $this->assertNull(WarehouseTask::find($taskId));

        // Stock should be restored back to 20
        $this->gudangProduct->refresh();
        $this->assertEquals(20, (int) $this->gudangProduct->qty);
    }

    public function test_super_admin_cannot_revert_invoiced_order_to_draft_if_invoice_has_payments(): void
    {
        $order = $this->createInvoicedOrder('JS-PAID-001');
        $invoice = Invoice::findOrFail($order->invoice_id);

        InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'payment_number' => 'PAY-TEST-001',
            'payment_date' => '2026-12-09',
            'method' => 'cash',
            'receiving_account' => 'js',
            'amount' => 100000,
        ]);
        $invoice->update([
            'paid_amount' => 100000,
            'outstanding_amount' => max(0, (float) $invoice->grand_total - 100000),
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->from(route('sales-finance.edit', $order))
            ->put(route('sales-finance.update', $order), [
                'customer_id' => $this->customer->id,
                'customer_name' => $this->customer->nama_customer,
                'customer_po_number' => 'JS-PAID-001',
                'po_date' => '2026-12-09',
                'order_date' => '2026-12-09',
                'order_status' => 'draft',
                'sales_type' => 'js',
                'apply_ppn' => 0,
                'items' => [
                    [
                        'product_code' => $this->product->id,
                        'product_name' => $this->product->item_name,
                        'rack_id' => $this->rak->rak_kode,
                        'unit' => 'pcs',
                        'quantity' => 5,
                        'unit_price' => 181400,
                        'discount_1' => 0,
                    ],
                ],
            ]);

        $response->assertRedirect(route('sales-finance.edit', $order));
        $response->assertSessionHas('error');

        $order->refresh();
        $this->assertEquals('invoiced', $order->order_status);
        $this->assertEquals($invoice->id, $order->invoice_id);
    }

    public function test_non_super_admin_cannot_revert_invoiced_order_to_draft(): void
    {
        $order = $this->createInvoicedOrder('JS-FORBID-001');

        // Super Admin DOES see Edit link on invoiced SO detail page
        $this->actingAs($this->superAdmin)
            ->get(route('sales-finance.show', $order))
            ->assertOk()
            ->assertSee(route('sales-finance.edit', $order), false);

        foreach ([User::ROLE_SALES, User::ROLE_FINANCE, User::ROLE_GUDANG, User::ROLE_ADMIN] as $role) {
            $user = User::factory()->create(['role' => $role]);

            // Non-Super Admin must NOT see Edit button on invoiced SO (even if they can view the page)
            $showResp = $this->actingAs($user)->get(route('sales-finance.show', $order));
            if ($showResp->status() === 200) {
                $showResp->assertDontSee(route('sales-finance.edit', $order), false);
            }

            $this->actingAs($user)
                ->get(route('sales-finance.edit', $order))
                ->assertForbidden();

            $this->actingAs($user)
                ->put(route('sales-finance.update', $order), [
                    'customer_id' => $this->customer->id,
                    'customer_name' => $this->customer->nama_customer,
                    'customer_po_number' => 'JS-FORBID-001',
                    'order_date' => '2026-12-09',
                    'order_status' => 'draft',
                    'sales_type' => 'js',
                    'items' => [
                        [
                            'product_code' => $this->product->id,
                            'product_name' => $this->product->item_name,
                            'rack_id' => $this->rak->rak_kode,
                            'unit' => 'pcs',
                            'quantity' => 5,
                            'unit_price' => 181400,
                        ],
                    ],
                ])
                ->assertForbidden();
        }
    }
}
