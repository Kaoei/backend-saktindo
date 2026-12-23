<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\Rak;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardStockAlertsTest extends TestCase
{
    use RefreshDatabase;

    public function test_low_stock_aggregates_across_racks_and_respects_per_product_min_stock(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $supplier = Supplier::create(['name' => 'PT TEST', 'status' => 'active']);
        $rakA = Rak::create(['rak_kode' => 'RAK-A', 'location' => 'L1', 'gudang' => 'js', 'is_temporary' => false]);
        $rakB = Rak::create(['rak_kode' => 'RAK-B', 'location' => 'L1', 'gudang' => 'sjb', 'is_temporary' => false]);

        // Product 1: 30 + 30 = 60 >= min_stock 50 -> NOT low stock
        $pSafe = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-SAFE-1',
            'item_name' => 'Produk Aman Lintas Rak',
            'min_stock' => 50,
            'status' => 'active',
        ]);
        GudangProduct::create(['id' => 'GP-SAFE-1', 'supplier_product_id' => $pSafe->id, 'rack_id' => $rakA->rak_kode, 'gudang_type' => 'JS', 'qty' => 30, 'price' => 1000, 'status' => 'stored']);
        GudangProduct::create(['id' => 'GP-SAFE-2', 'supplier_product_id' => $pSafe->id, 'rack_id' => $rakB->rak_kode, 'gudang_type' => 'SJB', 'qty' => 30, 'price' => 1000, 'status' => 'stored']);

        // Product 2: qty 15 < min_stock 20 -> LOW stock & shows item_name
        $pLow = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-LOW-1',
            'item_name' => 'Produk Kritis Custom Min',
            'min_stock' => 20,
            'status' => 'active',
        ]);
        GudangProduct::create(['id' => 'GP-LOW-1', 'supplier_product_id' => $pLow->id, 'rack_id' => $rakA->rak_kode, 'gudang_type' => 'JS', 'qty' => 15, 'price' => 1000, 'status' => 'stored']);

        // Product 3: min_stock = 0 -> alert disabled
        $pOff = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-OFF-1',
            'item_name' => 'Produk Alert Nonaktif',
            'min_stock' => 0,
            'status' => 'active',
        ]);
        GudangProduct::create(['id' => 'GP-OFF-1', 'supplier_product_id' => $pOff->id, 'rack_id' => $rakA->rak_kode, 'gudang_type' => 'JS', 'qty' => 2, 'price' => 1000, 'status' => 'stored']);

        $res = $this->actingAs($admin)->get(route('dashboard'));
        $res->assertOk()
            ->assertSee('Produk Kritis Custom Min')
            ->assertDontSee('Produk Aman Lintas Rak')
            ->assertDontSee('Produk Alert Nonaktif');

        // Update min_stock via ProductController to 10 -> no longer low stock
        $this->actingAs($admin)->put(route('products.update', $pLow->id), [
            'item_name' => $pLow->item_name,
            'sku' => $pLow->sku,
            'price' => 1000,
            'unit' => 'pcs',
            'min_stock' => 10,
        ])->assertRedirect();

        $this->assertSame(10, $pLow->fresh()->min_stock);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Produk Kritis Custom Min');
    }

    public function test_ordered_pending_stock_excludes_items_already_covered_by_warehouse_stock(): void
    {
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);
        $supplier = Supplier::create(['name' => 'PT TEST', 'status' => 'active']);
        $rak = Rak::create(['rak_kode' => 'RAK-C', 'location' => 'L1', 'gudang' => 'js', 'is_temporary' => false]);

        $pCovered = SupplierProduct::create(['supplier_id' => $supplier->id, 'sku' => 'SKU-COV', 'item_name' => 'Sudah Ada di Rak', 'status' => 'active']);
        $pShort = SupplierProduct::create(['supplier_id' => $supplier->id, 'sku' => 'SKU-SHRT', 'item_name' => 'Benar Benar Kurang', 'status' => 'active']);

        GudangProduct::create(['id' => 'GP-COV', 'supplier_product_id' => $pCovered->id, 'rack_id' => $rak->rak_kode, 'gudang_type' => 'JS', 'qty' => 100, 'price' => 1000, 'status' => 'stored']);
        GudangProduct::create(['id' => 'GP-SHRT', 'supplier_product_id' => $pShort->id, 'rack_id' => $rak->rak_kode, 'gudang_type' => 'JS', 'qty' => 5, 'price' => 1000, 'status' => 'stored']);

        $so = SalesOrder::create([
            'customer_name' => 'CUST TEST',
            'customer_po_number' => 'PO-ALERT-1',
            'order_date' => now()->toDateString(),
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'subtotal' => 20000,
            'tax_amount' => 0,
            'grand_total' => 20000,
        ]);

        SalesOrderItem::create([
            'sales_order_id' => $so->id,
            'product_code' => $pCovered->id,
            'product_name' => $pCovered->item_name,
            'quantity' => 10,
            'unit' => 'pcs',
            'unit_price' => 1000,
            'subtotal' => 10000,
            'stock_status' => 'pending',
        ]);
        SalesOrderItem::create([
            'sales_order_id' => $so->id,
            'product_code' => $pShort->id,
            'product_name' => $pShort->item_name,
            'quantity' => 12,
            'unit' => 'pcs',
            'unit_price' => 1000,
            'subtotal' => 12000,
            'stock_status' => 'pending',
        ]);

        $this->actingAs($gudang)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Benar Benar Kurang')
            ->assertDontSee('Sudah Ada di Rak');
    }

    public function test_temporary_rack_flag_and_three_day_alert_uses_updated_at_and_positive_qty(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $supplier = Supplier::create(['name' => 'PT TEST', 'status' => 'active']);

        // Create temporary rack through controller
        $this->actingAs($admin)->post(route('rak.store'), [
            'rak_kode' => 'TMP-01',
            'location' => 'Transit Area',
            'gudang' => 'js',
            'is_temporary' => '1',
        ])->assertRedirect(route('rak.index'));

        $this->assertTrue((bool) Rak::findOrFail('TMP-01')->is_temporary);

        $pOld = SupplierProduct::create(['supplier_id' => $supplier->id, 'sku' => 'SKU-TMP-OLD', 'item_name' => 'Barang Lama Di Transit', 'min_stock' => 0, 'status' => 'active']);
        $pFresh = SupplierProduct::create(['supplier_id' => $supplier->id, 'sku' => 'SKU-TMP-NEW', 'item_name' => 'Barang Baru Diupdate', 'min_stock' => 0, 'status' => 'active']);
        $pZero = SupplierProduct::create(['supplier_id' => $supplier->id, 'sku' => 'SKU-TMP-ZERO', 'item_name' => 'Barang Kosong Di Transit', 'min_stock' => 0, 'status' => 'active']);

        $gpOld = GudangProduct::create(['id' => 'GP-TMP-OLD', 'supplier_product_id' => $pOld->id, 'rack_id' => 'TMP-01', 'gudang_type' => 'JS', 'qty' => 10, 'price' => 1000, 'status' => 'stored']);
        $gpFresh = GudangProduct::create(['id' => 'GP-TMP-NEW', 'supplier_product_id' => $pFresh->id, 'rack_id' => 'TMP-01', 'gudang_type' => 'JS', 'qty' => 10, 'price' => 1000, 'status' => 'stored']);
        $gpZero = GudangProduct::create(['id' => 'GP-TMP-ZERO', 'supplier_product_id' => $pZero->id, 'rack_id' => 'TMP-01', 'gudang_type' => 'JS', 'qty' => 0, 'price' => 1000, 'status' => 'stored']);

        DB::table('gudang_products')->where('id', $gpOld->id)->update(['created_at' => now()->subDays(10), 'updated_at' => now()->subDays(5)]);
        DB::table('gudang_products')->where('id', $gpFresh->id)->update(['created_at' => now()->subDays(10), 'updated_at' => now()->subDay()]);
        DB::table('gudang_products')->where('id', $gpZero->id)->update(['created_at' => now()->subDays(10), 'updated_at' => now()->subDays(5)]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Barang Lama Di Transit')
            ->assertDontSee('Barang Baru Diupdate')
            ->assertDontSee('Barang Kosong Di Transit');

        // Also check Rak index displays 'Sementara' badge
        $this->actingAs($admin)->get(route('rak.index'))
            ->assertOk()
            ->assertSee('Sementara');
    }
}
