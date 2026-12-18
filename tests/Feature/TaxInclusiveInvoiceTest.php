<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Master_customer;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TaxInclusiveInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function seedBase(): array
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'name' => 'Super Admin',
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-INC-001',
            'name' => 'Supplier Test',
            'status' => 'active',
        ]);

        $customer = Master_customer::create([
            'nama_customer' => 'PT. Customer Test',
            'alamat' => 'Jl. Kenari No. 1',
            'kota' => 'Jakarta Pusat',
            'termin' => 14,
        ]);

        $productA = SupplierProduct::create([
            'id' => 'SPR-INC-001',
            'supplier_id' => $supplier->id,
            'item_name' => 'Z41611S-S SAKLAR 1G 1W',
            'sku' => 'SKU-INC-001',
            'unit' => 'pcs',
            'last_purchase_price' => 30000,
            'status' => 'active',
        ]);

        $productB = SupplierProduct::create([
            'id' => 'SPR-INC-002',
            'supplier_id' => $supplier->id,
            'item_name' => 'LAMPU LED 10W',
            'sku' => 'SKU-INC-002',
            'unit' => 'pcs',
            'last_purchase_price' => 20000,
            'status' => 'active',
        ]);

        return compact('admin', 'customer', 'productA', 'productB');
    }

    public function test_tax_inclusive_invoice_keeps_exact_40000_total_and_prints_without_39999_drift(): void
    {
        $data = $this->seedBase();

        $resp = $this->actingAs($data['admin'])->post(route('sales-finance.store'), [
            'customer_id' => $data['customer']->id,
            'customer_name' => $data['customer']->nama_customer,
            'sales_type' => 'sjb',
            'order_date' => '2026-12-18',
            'order_status' => 'invoiced',
            'apply_ppn' => '1',
            'is_tax_inclusive' => '1',
            'items' => [
                [
                    'product_code' => $data['productA']->id,
                    'product_name' => $data['productA']->item_name,
                    'unit' => 'pcs',
                    'quantity' => 1,
                    'unit_price' => 40000,
                    'discount_1' => 0,
                ],
            ],
        ]);

        $resp->assertRedirect();

        $order = SalesOrder::with(['items', 'invoice'])->latest('created_at')->first();
        $this->assertNotNull($order);
        $this->assertTrue((bool) $order->is_tax_inclusive);
        $this->assertEquals(36036.04, (float) $order->subtotal);
        $this->assertEquals(3963.96, (float) $order->tax_amount);
        $this->assertEquals(40000.00, (float) $order->grand_total);

        $item = $order->items->first();
        $this->assertEquals(36036.04, (float) $item->unit_price);
        $this->assertEquals(40000.00, (float) $item->inclusive_unit_price);
        $this->assertEquals(36036.04, (float) $item->line_total);

        $invoice = $order->invoice ?? Invoice::where('sales_order_id', $order->id)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals(36036.04, (float) $invoice->subtotal);
        $this->assertEquals(3963.96, (float) $invoice->tax_amount);
        $this->assertEquals(40000.00, (float) $invoice->grand_total);
        $this->assertEquals(40000.00, (float) $invoice->outstanding_amount);

        // Print HTML output must show exact 40.000,00 and never 39.999
        $print = $this->actingAs($data['admin'])->get(route('sales-finance.invoices.pdf', [
            'invoice' => $invoice->id,
            'action' => 'print_html',
        ]));
        $print->assertOk();
        $print->assertSee('36.036,04', false);
        $print->assertSee('3.963,96', false);
        $print->assertSee('40.000,00', false);
        $print->assertSee('Empat Puluh Ribu Rupiah', false);
        $print->assertDontSee('39.999', false);

        // Re-opening Edit form must restore 40000 (not 36036.04) and re-saving must not double-divide
        $editView = $this->actingAs($data['admin'])->get(route('sales-finance.edit', $order->id));
        $editView->assertOk();
        $editView->assertSee('value="40000"', false);
        $editView->assertSee('id="tax_inclusive_toggle"', false);

        $updateResp = $this->actingAs($data['admin'])->put(route('sales-finance.update', $order->id), [
            'customer_id' => $data['customer']->id,
            'customer_name' => $data['customer']->nama_customer,
            'sales_type' => 'sjb',
            'order_date' => '2026-12-18',
            'order_status' => 'invoiced',
            'apply_ppn' => '1',
            'is_tax_inclusive' => '1',
            'items' => [
                [
                    'product_code' => $data['productA']->id,
                    'product_name' => $data['productA']->item_name,
                    'unit' => 'pcs',
                    'quantity' => 1,
                    'unit_price' => 40000,
                    'discount_1' => 0,
                ],
            ],
        ]);
        $updateResp->assertRedirect();

        $order->refresh();
        $invoice->refresh();
        $this->assertEquals(36036.04, (float) $order->subtotal);
        $this->assertEquals(3963.96, (float) $order->tax_amount);
        $this->assertEquals(40000.00, (float) $order->grand_total);
        $this->assertEquals(40000.00, (float) $invoice->grand_total);
    }

    public function test_tax_inclusive_multi_item_and_draft_generate_invoice_preserve_exact_round_total(): void
    {
        $data = $this->seedBase();

        // Mirrors live F-2026-12-0078: 30 x 34,100 = 1,023,000 exact
        $this->actingAs($data['admin'])->post(route('sales-finance.store'), [
            'customer_id' => $data['customer']->id,
            'customer_name' => $data['customer']->nama_customer,
            'sales_type' => 'sjb',
            'order_date' => '2026-12-18',
            'order_status' => 'draft',
            'apply_ppn' => '1',
            'is_tax_inclusive' => '1',
            'items' => [
                [
                    'product_code' => $data['productA']->id,
                    'product_name' => $data['productA']->item_name,
                    'unit' => 'pcs',
                    'quantity' => 30,
                    'unit_price' => 34100,
                    'discount_1' => 0,
                ],
                [
                    'product_code' => $data['productB']->id,
                    'product_name' => $data['productB']->item_name,
                    'unit' => 'pcs',
                    'quantity' => 40,
                    'unit_price' => 25000,
                    'discount_1' => 0,
                ],
            ],
        ])->assertRedirect();

        $order = SalesOrder::latest('created_at')->first();
        $this->assertNotNull($order);
        $this->assertEquals(2023000.00, (float) $order->grand_total);
        $this->assertEquals(
            2023000.00,
            round((float) $order->subtotal + (float) $order->tax_amount, 2)
        );

        // Generate invoice from draft preserves exact 2,023,000.00 without .98 drift
        $gen = $this->actingAs($data['admin'])->post(route('sales-finance.generate-invoice', $order->id), [
            'tax_type' => 'sjb_pajak',
            'invoice_date' => '2026-12-18',
        ]);
        $gen->assertRedirect();

        $invoice = Invoice::where('sales_order_id', $order->id)->first();
        $this->assertNotNull($invoice);
        $this->assertEquals(2023000.00, (float) $invoice->grand_total);
        $this->assertEquals(
            2023000.00,
            round((float) $invoice->subtotal + (float) $invoice->tax_amount, 2)
        );
    }

    public function test_tax_exclusive_ppn_mode_remains_unchanged(): void
    {
        $data = $this->seedBase();

        $this->actingAs($data['admin'])->post(route('sales-finance.store'), [
            'customer_id' => $data['customer']->id,
            'customer_name' => $data['customer']->nama_customer,
            'sales_type' => 'sjb',
            'order_date' => '2026-12-18',
            'order_status' => 'invoiced',
            'apply_ppn' => '1',
            'is_tax_inclusive' => '0',
            'items' => [
                [
                    'product_code' => $data['productA']->id,
                    'product_name' => $data['productA']->item_name,
                    'unit' => 'pcs',
                    'quantity' => 1,
                    'unit_price' => 100000,
                    'discount_1' => 0,
                ],
            ],
        ])->assertRedirect();

        $order = SalesOrder::with('items')->latest('created_at')->first();
        $this->assertFalse((bool) $order->is_tax_inclusive);
        $this->assertEquals(100000.00, (float) $order->subtotal);
        $this->assertEquals(11000.00, (float) $order->tax_amount);
        $this->assertEquals(111000.00, (float) $order->grand_total);
        $this->assertNull($order->items->first()->inclusive_unit_price);
    }
}
