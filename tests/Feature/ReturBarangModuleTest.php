<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\Invoice;
use App\Models\Master_customer;
use App\Models\Product;
use App\Models\Rak;
use App\Models\Retur;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\StockMutation;
use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierPOItem;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReturBarangModuleTest extends TestCase
{
    use RefreshDatabase;

    private function seedFixtures(): array
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'name' => 'Super Admin',
        ]);

        $gudang = User::factory()->create([
            'role' => User::ROLE_GUDANG,
            'name' => 'PIC Gudang Andi',
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-202612-0501',
            'name' => 'PT. MITRA ELEKTRIK',
            'status' => 'active',
        ]);

        $customer = Master_customer::create([
            'nama_customer' => 'CV. CAHAYA ABADI',
        ]);

        $productA = SupplierProduct::create([
            'id' => 'SPR-202612-0501',
            'supplier_id' => $supplier->id,
            'item_name' => 'MCB SCHNEIDER 10A 1P',
            'sku' => 'SCH-MCB-10A',
            'unit' => 'pcs',
            'last_purchase_price' => 35000,
            'status' => 'active',
        ]);

        $productB = SupplierProduct::create([
            'id' => 'SPR-202612-0502',
            'supplier_id' => $supplier->id,
            'item_name' => 'STOP KONTAK OUTBOW',
            'sku' => 'STK-OB-01',
            'unit' => 'pcs',
            'last_purchase_price' => 18000,
            'status' => 'active',
        ]);

        $rack = Rak::create([
            'rak_kode' => 'R-RET1',
            'location' => 'Lantai 1',
            'gudang' => 'js',
        ]);

        $gpA = GudangProduct::create([
            'id' => GudangProduct::generateId($productA->sku),
            'supplier_product_id' => $productA->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 10,
            'price' => 35000,
            'status' => 'stored',
        ]);

        $gpB = GudangProduct::create([
            'id' => GudangProduct::generateId($productB->sku),
            'supplier_product_id' => $productB->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 5,
            'price' => 18000,
            'status' => 'stored',
        ]);

        $invoice = Invoice::create([
            'id' => 'INV-RET-001',
            'invoice_number' => 'JS-26120099',
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'invoice_date' => '2026-12-15',
            'subtotal' => 500000,
            'tax_amount' => 0,
            'grand_total' => 500000,
            'paid_amount' => 0,
            'outstanding_amount' => 500000,
            'status' => 'outstanding',
        ]);

        $so = SalesOrder::create([
            'customer_id' => $customer->id,
            'invoice_id' => $invoice->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-CUST-99',
            'order_date' => '2026-12-15',
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'subtotal' => 500000,
            'grand_total' => 500000,
        ]);

        SalesOrderItem::create([
            'sales_order_id' => $so->id,
            'product_code' => $productA->sku,
            'product_name' => $productA->item_name,
            'rack_id' => $rack->rak_kode,
            'unit' => 'pcs',
            'quantity' => 5,
            'unit_price' => 50000,
            'line_total' => 250000,
        ]);

        SalesOrderItem::create([
            'sales_order_id' => $so->id,
            'product_code' => $productB->sku,
            'product_name' => $productB->item_name,
            'rack_id' => $rack->rak_kode,
            'unit' => 'pcs',
            'quantity' => 5,
            'unit_price' => 25000,
            'line_total' => 125000,
        ]);

        $po = SupplierPO::create([
            'id' => 'SPO-000501',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0501',
            'order_date' => '2026-12-10',
            'subtotal' => 350000,
            'total_amount' => 350000,
            'outstanding_amount' => 350000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        SupplierPOItem::create([
            'supplier_po_id' => $po->id,
            'supplier_product_id' => $productA->id,
            'qty' => 10,
            'price' => 35000,
        ]);

        return compact('admin', 'gudang', 'supplier', 'customer', 'productA', 'productB', 'rack', 'gpA', 'gpB', 'invoice', 'so', 'po');
    }

    public function test_sales_return_adds_good_condition_stock_only_and_does_not_alter_invoice_ar(): void
    {
        $data = $this->seedFixtures();

        // API load SO items works
        $this->actingAs($data['gudang'])
            ->getJson(route('returs.api.sales-order-items', $data['so']->id))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'data.items');

        // Store sales retur with status = received:
        // Item 1 (Good): qty 3 -> adds +3 to rack R-RET1 (10 -> 13)
        // Item 2 (Damaged): qty 2 -> does NOT add sellable stock (stays 5)
        $resp = $this->actingAs($data['gudang'])->post(route('returs.store'), [
            'retur_type' => Retur::TYPE_SALES,
            'sales_order_id' => $data['so']->id,
            'customer_id' => $data['customer']->id,
            'return_date' => '2026-12-16',
            'status' => 'received',
            'pic_name' => 'PIC Gudang Andi',
            'notes' => 'Customer retur kelebihan dan 2 pcs pecah',
            'items' => [
                [
                    'is_checked' => '1',
                    'supplier_product_id' => $data['productA']->id,
                    'product_code' => $data['productA']->sku,
                    'product_name' => $data['productA']->item_name,
                    'unit' => 'pcs',
                    'qty' => 3,
                    'condition' => 'good',
                    'rack_id' => $data['rack']->rak_kode,
                    'unit_price' => 50000,
                    'reason' => 'Kelebihan kirim',
                ],
                [
                    'is_checked' => '1',
                    'supplier_product_id' => $data['productB']->id,
                    'product_code' => $data['productB']->sku,
                    'product_name' => $data['productB']->item_name,
                    'unit' => 'pcs',
                    'qty' => 2,
                    'condition' => 'damaged',
                    'rack_id' => null,
                    'unit_price' => 25000,
                    'reason' => 'Casing pecah',
                ],
            ],
        ]);

        $retur = Retur::with('items')->firstOrFail();
        $resp->assertRedirect(route('returs.show', $retur->id));

        $this->assertSame(Retur::TYPE_SALES, $retur->retur_type);
        $this->assertSame('received', $retur->status);
        $this->assertTrue($retur->stock_synced);
        $this->assertEquals(200000.00, (float) $retur->total_amount); // (3*50k) + (2*25k)
        $this->assertCount(2, $retur->items);

        // Product A (good) increased 10 -> 13 & synced to catalog + Kartu Stok
        $this->assertSame(13, (int) $data['gpA']->fresh()->qty);
        $this->assertSame(13, (int) Product::where('seller_sku', $data['productA']->sku)->value('quantity'));
        $this->assertSame(1, StockMutation::where('reference_type', 'retur')->where('reference_id', $retur->id)->where('supplier_product_id', $data['productA']->id)->count());
        $this->assertSame(3, (int) StockMutation::where('reference_type', 'retur')->where('reference_id', $retur->id)->where('supplier_product_id', $data['productA']->id)->value('qty_in'));

        // Product B (damaged) stock UNCHANGED (stays 5) and ZERO stock mutation
        $this->assertSame(5, (int) $data['gpB']->fresh()->qty);
        $this->assertSame(0, StockMutation::where('reference_type', 'retur')->where('reference_id', $retur->id)->where('supplier_product_id', $data['productB']->id)->count());

        // Invoice AR NOT deducted automatically
        $this->assertEquals(500000.00, (float) $data['invoice']->fresh()->grand_total);
        $this->assertEquals(500000.00, (float) $data['invoice']->fresh()->outstanding_amount);

        // Idempotent receive call does NOT double stock
        $this->actingAs($data['gudang'])->patch(route('returs.receive', $retur->id))->assertRedirect();
        $this->assertSame(13, (int) $data['gpA']->fresh()->qty);

        // Show page & PDF Bukti Retur work cleanly
        $this->actingAs($data['gudang'])->get(route('returs.show', $retur->id))->assertOk()->assertSee($retur->id);
        $pdfResp = $this->actingAs($data['gudang'])->get(route('returs.pdf', $retur->id));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));

        // Super Admin cancels received retur -> reverses +3 back to 10
        $this->actingAs($data['admin'])->patch(route('returs.cancel', $retur->id))->assertRedirect();
        $this->assertSame('cancelled', $retur->fresh()->status);
        $this->assertFalse((bool) $retur->fresh()->stock_synced);
        $this->assertSame(10, (int) $data['gpA']->fresh()->qty);
    }

    public function test_purchase_return_to_supplier_pending_then_receive_deducts_stock_and_rejects_oversell(): void
    {
        $data = $this->seedFixtures();

        // API load PO items includes live rack stocks
        $this->actingAs($data['gudang'])
            ->getJson(route('returs.api.supplier-po-items', $data['po']->id))
            ->assertOk()
            ->assertJsonPath('data.items.0.racks.0.rack_id', $data['rack']->rak_kode)
            ->assertJsonPath('data.items.0.racks.0.qty', 10);

        // Exceeding available rack stock (20 > 10) when immediate received -> rejected
        $this->actingAs($data['gudang'])->post(route('returs.store'), [
            'retur_type' => Retur::TYPE_PURCHASE,
            'supplier_po_id' => $data['po']->id,
            'supplier_id' => $data['supplier']->id,
            'return_date' => '2026-12-16',
            'status' => 'received',
            'items' => [
                [
                    'is_checked' => '1',
                    'supplier_product_id' => $data['productA']->id,
                    'product_code' => $data['productA']->sku,
                    'product_name' => $data['productA']->item_name,
                    'unit' => 'pcs',
                    'qty' => 20,
                    'condition' => 'good',
                    'rack_id' => $data['rack']->rak_kode,
                    'unit_price' => 35000,
                ],
            ],
        ])->assertSessionHasErrors('items');
        $this->assertSame(10, (int) $data['gpA']->fresh()->qty);
        $this->assertSame(0, Retur::count());

        // Create Purchase Retur as PENDING first (qty 4) -> stock not yet deducted
        $this->actingAs($data['gudang'])->post(route('returs.store'), [
            'retur_type' => Retur::TYPE_PURCHASE,
            'supplier_po_id' => $data['po']->id,
            'supplier_id' => $data['supplier']->id,
            'return_date' => '2026-12-16',
            'status' => 'pending',
            'items' => [
                [
                    'is_checked' => '1',
                    'supplier_product_id' => $data['productA']->id,
                    'product_code' => $data['productA']->sku,
                    'product_name' => $data['productA']->item_name,
                    'unit' => 'pcs',
                    'qty' => 4,
                    'condition' => 'damaged',
                    'rack_id' => $data['rack']->rak_kode,
                    'unit_price' => 35000,
                    'reason' => 'Cacat pabrik dari supplier',
                ],
            ],
        ])->assertRedirect();

        $retur = Retur::firstOrFail();
        $this->assertSame(Retur::TYPE_PURCHASE, $retur->retur_type);
        $this->assertSame('pending', $retur->status);
        $this->assertFalse($retur->stock_synced);
        $this->assertSame(10, (int) $data['gpA']->fresh()->qty);

        // Process / Receive retur -> stock deducted 10 -> 6, Kartu Stok recorded, PO AP untouched
        $this->actingAs($data['gudang'])->patch(route('returs.receive', $retur->id))->assertRedirect();
        $retur->refresh();
        $this->assertSame('received', $retur->status);
        $this->assertTrue($retur->stock_synced);
        $this->assertSame(6, (int) $data['gpA']->fresh()->qty);
        $this->assertSame(4, (int) StockMutation::where('reference_type', 'retur')->where('reference_id', $retur->id)->value('qty_out'));
        $this->assertEquals(350000.00, (float) $data['po']->fresh()->outstanding_amount);

        // Non-super-admin cannot cancel received retur or delete retur
        $this->actingAs($data['gudang'])->patch(route('returs.cancel', $retur->id))->assertForbidden();
        $this->actingAs($data['gudang'])->delete(route('returs.destroy', $retur->id))->assertForbidden();

        // Filter index by type=purchase works
        $this->actingAs($data['admin'])
            ->get(route('returs.index', ['type' => 'purchase', 'status' => 'received']))
            ->assertOk()
            ->assertSee($retur->id);

        // Super Admin deletes received Purchase Retur -> stock automatically restored 6 -> 10
        $this->actingAs($data['admin'])->delete(route('returs.destroy', $retur->id))->assertRedirect(route('returs.index'));
        $this->assertDatabaseMissing('returs', ['id' => $retur->id]);
        $this->assertSame(10, (int) $data['gpA']->fresh()->qty);
    }
}
