<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\Invoice;
use App\Models\Master_customer;
use App\Models\Product;
use App\Models\Rak;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EditPersistenceFixesTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected Supplier $supplier;
    protected Master_customer $customer;
    protected Rak $rackJs;
    protected Rak $rackSjb;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $this->supplier = Supplier::create([
            'name' => 'PT Supplier Test',
            'status' => 'active',
        ]);

        $this->customer = Master_customer::create([
            'id' => 'MCS-TEST-01',
            'nama_customer' => 'PT Customer Test',
            'nama_pic' => 'Budi',
            'nomor_hp' => '081234567890',
            'alamat' => 'Jl. Test No. 1',
            'kota' => 'Jakarta',
            'tipe_customer' => 'perusahaan',
        ]);

        $this->rackJs = Rak::create([
            'rak_kode' => 'R-JS-01',
            'location' => 'Gudang JS',
            'gudang' => 'js',
        ]);

        $this->rackSjb = Rak::create([
            'rak_kode' => 'R-SJB-01',
            'location' => 'Gudang SJB',
            'gudang' => 'sjb',
        ]);
    }

    public function test_sales_order_edit_avoids_duplicate_faktur_number_and_preserves_rack_id(): void
    {
        $product = SupplierProduct::create([
            'supplier_id' => $this->supplier->id,
            'sku' => 'SKU-SO-01',
            'item_name' => 'Lampu Test SO',
            'unit' => 'pcs',
            'last_purchase_price' => 100000,
            'status' => 'active',
        ]);

        $existingSo = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-EXIST-01',
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'stock_status' => 'available',
            'subtotal' => 100000,
            'tax_amount' => 11000,
            'grand_total' => 111000,
        ]);

        $ymSlash = now()->format('y/m');
        // Simulate missing 0001 and UTC month-boundary invoice_date on 0002
        Invoice::create([
            'sales_order_id' => $existingSo->id,
            'invoice_number' => 'F-' . now()->format('Y-m') . '-0001',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_pajak',
            'faktur_number' => "SJB/{$ymSlash}/0002",
            'invoice_date' => now()->startOfMonth()->subHours(7),
            'status' => 'paid',
            'subtotal' => 100000,
            'tax_amount' => 11000,
            'grand_total' => 111000,
            'paid_amount' => 111000,
            'outstanding_amount' => 0,
        ]);

        $draftSo = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-DRAFT-02',
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'draft',
            'stock_status' => 'unchecked',
            'subtotal' => 200000,
            'tax_amount' => 22000,
            'grand_total' => 222000,
        ]);

        SalesOrderItem::create([
            'sales_order_id' => $draftSo->id,
            'product_code' => $product->id,
            'product_name' => $product->item_name,
            'rack_id' => $this->rackSjb->rak_kode,
            'unit' => 'pcs',
            'quantity' => 2,
            'unit_price' => 100000,
            'line_total' => 200000,
        ]);

        // Edit page should preselect existing rack_id even if not in racks_list
        $editResponse = $this->actingAs($this->superAdmin)->get(route('sales-finance.edit', $draftSo));
        $editResponse->assertOk();
        $editResponse->assertSee('value="' . $this->rackSjb->rak_kode . '" selected', false);

        // Updating draft SO to invoice must pick SJB/YY/MM/0003 instead of colliding on 0002
        $updateResponse = $this->actingAs($this->superAdmin)->put(route('sales-finance.update', $draftSo), [
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-DRAFT-02',
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'invoice',
            'apply_ppn' => '1',
            'items' => [
                [
                    'product_code' => $product->id,
                    'product_name' => $product->item_name,
                    'rack_id' => $this->rackSjb->rak_kode,
                    'unit' => 'pcs',
                    'quantity' => 3,
                    'unit_price' => 100000,
                    'discount_1' => 0,
                    'discount_2' => 0,
                    'discount_3' => 0,
                    'discount_4' => 0,
                ],
            ],
        ]);

        $updateResponse->assertSessionHasNoErrors();
        $updateResponse->assertRedirect(route('sales-finance.show', $draftSo));

        $draftSo->refresh();
        $this->assertEquals('invoiced', $draftSo->order_status);
        $this->assertEquals($this->rackSjb->rak_kode, $draftSo->items()->first()->rack_id);

        $newInvoice = Invoice::where('sales_order_id', $draftSo->id)->firstOrFail();
        $this->assertEquals("SJB/{$ymSlash}/0003", $newInvoice->faktur_number);
    }

    public function test_product_edit_saves_all_catalog_fields_handles_rename_and_clears_removed_racks(): void
    {
        $sp = SupplierProduct::create([
            'supplier_id' => $this->supplier->id,
            'sku' => 'OLD-SKU-1',
            'item_name' => 'Produk Lama',
            'brand' => 'PHILIPS',
            'category' => 'LIGHTING',
            'unit' => 'pcs',
            'last_purchase_price' => 50000,
            'status' => 'active',
        ]);

        $gp = GudangProduct::create([
            'id' => 'GP-TEST-001',
            'supplier_product_id' => $sp->id,
            'rack_id' => $this->rackJs->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 10,
            'price' => 50000,
            'discount' => 0,
            'status' => 'stored',
        ]);

        $catalog = Product::create([
            'seller_sku' => 'OLD-SKU-1',
            'product_name' => 'Produk Lama',
            'price' => 50000,
            'quantity' => 10,
        ]);

        $response = $this->actingAs($this->superAdmin)->put(route('products.update', $sp->id), [
            '_return_url' => '/products?page=2',
            'product_name' => 'Produk Baru Renamed',
            'sku' => 'NEW-SKU-1',
            'brand' => 'BROCO',
            'category' => 'SWITCH',
            'sub_category' => 'GALLEO',
            'price' => 75000,
            'unit' => 'box',
            'product_description' => 'Deskripsi lengkap produk',
            'minimum_order_quantity' => 5,
            'cod' => 'N',
            'pre_order_time' => 3,
            'parcel_weight' => 450,
            'parcel_length' => 20,
            'parcel_width' => 15,
            'parcel_height' => 10,
            'main_image' => 'https://example.com/main.jpg',
            'warranty_type' => 'Garansi Resmi',
            'sni_certificate' => 'SNI-12345',
            'stock_allocations_submitted' => '1',
            'stock_allocations' => [
                [
                    'id' => $gp->id,
                    'rack_id' => $this->rackSjb->rak_kode,
                    'qty' => 25,
                ],
            ],
        ]);

        $response->assertRedirect('/products?page=2');

        $sp->refresh();
        $gp->refresh();
        $catalog->refresh();

        $this->assertEquals('Produk Baru Renamed', $sp->item_name);
        $this->assertEquals('NEW-SKU-1', $sp->sku);
        $this->assertEquals('Deskripsi lengkap produk', $sp->notes);
        $this->assertEquals(5, $sp->minimum_order_qty);

        $this->assertEquals($this->rackSjb->rak_kode, $gp->rack_id);
        $this->assertEquals('SJB', $gp->gudang_type);
        $this->assertEquals(25, $gp->qty);

        // Existing catalog row updated (no duplicate created) with all extended fields saved
        $this->assertEquals(1, Product::count());
        $this->assertEquals('NEW-SKU-1', $catalog->seller_sku);
        $this->assertEquals('Produk Baru Renamed', $catalog->product_name);
        $this->assertEquals('Deskripsi lengkap produk', $catalog->product_description);
        $this->assertEquals(5, $catalog->minimum_order_quantity);
        $this->assertEquals('N', $catalog->cod);
        $this->assertEquals(3, $catalog->pre_order_time);
        $this->assertEquals(450, $catalog->parcel_weight);
        $this->assertEquals('https://example.com/main.jpg', $catalog->main_image);
        $this->assertEquals('Garansi Resmi', $catalog->warranty_type);
        $this->assertEquals('SNI-12345', $catalog->sni_certificate);
        $this->assertEquals(25, $catalog->quantity);

        // Removing all rack allocations should delete the GudangProduct row
        $clearResponse = $this->actingAs($this->superAdmin)->put(route('products.update', $sp->id), [
            'product_name' => 'Produk Baru Renamed',
            'sku' => 'NEW-SKU-1',
            'price' => 75000,
            'unit' => 'box',
            'stock_allocations_submitted' => '1',
        ]);
        $clearResponse->assertRedirect(route('products.index'));

        $this->assertNull(GudangProduct::find($gp->id));
        $this->assertEquals(0, $catalog->fresh()->quantity);
    }

    public function test_gudang_product_edit_updates_gudang_type_and_syncs_catalog(): void
    {
        $sp = SupplierProduct::create([
            'supplier_id' => $this->supplier->id,
            'sku' => 'SKU-GP-01',
            'item_name' => 'Barang Gudang Test',
            'unit' => 'pcs',
            'last_purchase_price' => 25000,
            'status' => 'active',
        ]);

        $gp = GudangProduct::create([
            'id' => 'GP-TEST-002',
            'supplier_product_id' => $sp->id,
            'rack_id' => $this->rackJs->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 5,
            'price' => 25000,
            'discount' => 0,
            'status' => 'stored',
        ]);

        $response = $this->actingAs($this->superAdmin)->put(route('gudang-product.update', $gp), [
            'rack_id' => $this->rackSjb->rak_kode,
            'qty' => 18,
            'price' => 30000,
            'discount' => 0,
            'brand' => 'PANASONIC',
            'category' => 'SWITCH',
            'sub_category' => 'WIDE',
        ]);

        $response->assertRedirect(route('gudang-product.index'));

        $gp->refresh();
        $sp->refresh();

        $this->assertEquals($this->rackSjb->rak_kode, $gp->rack_id);
        $this->assertEquals('SJB', $gp->gudang_type);
        $this->assertEquals(18, $gp->qty);
        $this->assertEquals('PANASONIC', $sp->brand);
        $this->assertEquals(18, Product::where('seller_sku', 'SKU-GP-01')->value('quantity'));
    }

    public function test_supplier_product_edit_syncs_catalog_and_form_alerts_display_session_error(): void
    {
        $sp = SupplierProduct::create([
            'supplier_id' => $this->supplier->id,
            'sku' => 'SKU-SUP-OLD',
            'item_name' => 'Item Supplier Lama',
            'unit' => 'pcs',
            'last_purchase_price' => 10000,
            'status' => 'active',
        ]);

        Product::create([
            'seller_sku' => 'SKU-SUP-OLD',
            'product_name' => 'Item Supplier Lama',
            'price' => 10000,
            'quantity' => 0,
        ]);

        $resp = $this->actingAs($this->superAdmin)->put(route('suppliers.products.update', $sp), [
            'supplier_id' => $this->supplier->id,
            'sku' => 'SKU-SUP-NEW',
            'item_name' => 'Item Supplier Baru',
            'unit' => 'pcs',
            'last_purchase_price' => 15000,
            'minimum_order_qty' => 1,
            'lead_time_days' => 2,
            'status' => 'active',
        ]);

        $resp->assertRedirect(route('suppliers.show', $this->supplier->id));

        $catalog = Product::where('seller_sku', 'SKU-SUP-NEW')->first();
        $this->assertNotNull($catalog);
        $this->assertEquals('Item Supplier Baru', $catalog->product_name);
        $this->assertEquals(15000, (float) $catalog->price);

        // Verify session('error') renders on edit pages
        $so = SalesOrder::create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->nama_customer,
            'customer_po_number' => 'PO-ALERT-01',
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'draft',
            'stock_status' => 'unchecked',
            'subtotal' => 10000,
            'tax_amount' => 0,
            'grand_total' => 10000,
        ]);

        $errView = $this->actingAs($this->superAdmin)
            ->withSession(['error' => 'Pesan error uji coba tersimpan'])
            ->get(route('sales-finance.edit', $so));
        $errView->assertOk();
        $errView->assertSee('Pesan error uji coba tersimpan');
    }
}
