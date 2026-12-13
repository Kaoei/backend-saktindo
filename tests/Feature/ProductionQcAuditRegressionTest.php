<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\Invoice;
use App\Models\Rak;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductionQcAuditRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_update_invoiced_so_with_regenerate_invoice_number_without_class_not_found_500(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $supplier = Supplier::create([
            'name' => 'PT QC Supplier',
            'status' => 'active',
        ]);

        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'item_name' => 'Produk QC Regenerate',
            'sku' => 'SKU-QC-REGEN',
            'unit' => 'pcs',
            'last_purchase_price' => 50000,
            'status' => 'active',
        ]);

        $so = SalesOrder::create([
            'id' => 'SO-202612-8801',
            'customer_name' => 'PT Customer QC',
            'customer_po_number' => 'PO-QC-8801',
            'order_date' => '2026-12-12',
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'total_amount' => 100000,
        ]);

        SalesOrderItem::create([
            'sales_order_id' => $so->id,
            'product_code' => $product->id,
            'product_name' => $product->item_name,
            'unit' => 'pcs',
            'quantity' => 2,
            'unit_price' => 50000,
            'line_total' => 100000,
        ]);

        $invoice = Invoice::create([
            'id' => 'INV-202612-8801',
            'sales_order_id' => $so->id,
            'invoice_number' => 'C-2026-12-8801',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_non_pajak',
            'invoice_date' => '2026-12-12',
            'status' => 'outstanding',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'paid_amount' => 0,
            'outstanding_amount' => 100000,
        ]);

        $so->update(['invoice_id' => $invoice->id]);

        $response = $this->actingAs($superAdmin)->put(route('sales-finance.update', $so), [
            'customer_name' => 'PT Customer QC',
            'customer_po_number' => 'PO-QC-8801',
            'order_date' => '2026-12-12',
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'regenerate_invoice_number' => '1',
            'items' => [
                [
                    'product_code' => $product->id,
                    'product_name' => $product->item_name,
                    'unit' => 'pcs',
                    'quantity' => 3,
                    'unit_price' => 50000,
                    'discount_1' => 0,
                    'discount_2' => 0,
                    'discount_3' => 0,
                    'discount_4' => 0,
                ],
            ],
        ]);

        $response->assertRedirect(route('sales-finance.show', $so));
        $response->assertSessionHas('status');
    }

    public function test_supplier_po_number_uses_max_sequence_and_does_not_collide_after_deletion(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $supplier = Supplier::create([
            'name' => 'PT Supplier PO Seq',
            'status' => 'active',
        ]);

        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'item_name' => 'Barang PO Seq',
            'sku' => 'SKU-POSEQ-1',
            'unit' => 'pcs',
            'last_purchase_price' => 10000,
            'status' => 'active',
        ]);

        $year = now()->format('y');
        $month = now()->format('m');

        // Simulate gap where PO 0001 was deleted and PO 0002 still exists (count = 1, max = 2)
        SupplierPO::create([
            'id' => 'SPO-SEQ-0002',
            'supplier_id' => $supplier->id,
            'po_number' => "P-{$year}/{$month}/0002",
            'order_date' => now()->toDateString(),
            'subtotal' => 10000,
            'total_amount' => 10000,
            'outstanding_amount' => 10000,
            'status' => 'pending',
        ]);

        $response = $this->actingAs($superAdmin)->post(route('supplier-po.store'), [
            'supplier_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'tax_type' => 'non_pajak',
            'items' => [
                [
                    'product_id' => $product->id,
                    'qty' => 2,
                    'price' => 10000,
                    'discount_1' => 0,
                ],
            ],
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('supplier_pos', [
            'po_number' => "P-{$year}/{$month}/0003",
        ]);
    }

    public function test_rak_kode_can_be_renamed_when_referenced_by_gudang_products(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $supplier = Supplier::create([
            'name' => 'PT Rak Supplier',
            'status' => 'active',
        ]);

        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'item_name' => 'Barang Di Rak',
            'sku' => 'SKU-RAK-1',
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        Rak::create([
            'rak_kode' => 'L3 DP KM',
            'location' => 'Lantai 3 Depan',
            'gudang' => 'sjb',
        ]);

        GudangProduct::create([
            'id' => 'GPROD-RAK-001',
            'supplier_product_id' => $product->id,
            'rack_id' => 'L3 DP KM',
            'gudang_type' => 'sjb',
            'qty' => 12,
            'price' => 50000,
            'status' => 'stored',
        ]);

        $response = $this->actingAs($superAdmin)->put(route('rak.update', 'L3 DP KM'), [
            'rak_kode' => 'L3 DPN KM',
            'location' => 'Lantai 3 Depan Kamar',
            'gudang' => 'sjb',
        ]);

        $response->assertRedirect(route('rak.index'));
        $this->assertDatabaseHas('raks', ['rak_kode' => 'L3 DPN KM', 'location' => 'Lantai 3 Depan Kamar']);
        $this->assertDatabaseMissing('raks', ['rak_kode' => 'L3 DP KM']);
        $this->assertSame('L3 DPN KM', DB::table('gudang_products')->where('id', 'GPROD-RAK-001')->value('rack_id'));
    }

    public function test_dashboard_layout_includes_bootstrap_alpha3_compatibility_bridge(): void
    {
        $superAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $response = $this->actingAs($superAdmin)->get(route('finance.ar'));

        $response->assertOk();
        $response->assertSee("Ctor.getOrCreateInstance = function", false);
        $response->assertSee('[data-bs-dismiss="alert"]:not([data-dismiss="alert"])', false);
        $response->assertSee('[data-bs-toggle="dropdown"]:not([data-toggle="dropdown"])', false);
        $response->assertSee('[data-bs-toggle="modal"]:not([data-toggle="modal"])', false);
    }
}
