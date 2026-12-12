<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\Product;
use App\Models\Rak;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductInlinePriceUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_inline_price_update_syncs_supplier_product_gudang_and_catalog(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-202612-0050',
            'name' => 'PT. TEST SUPPLIER',
            'status' => 'active',
        ]);

        $rack = Rak::create([
            'rak_kode' => 'R-10',
            'location' => 'Lantai 1',
            'gudang' => 'js',
        ]);

        $supplierProduct = SupplierProduct::create([
            'id' => 'SPR-202612-0050',
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-TEST-50',
            'item_name' => 'PILA LED BULB 9W 65K',
            'brand' => 'PILA',
            'category' => 'LIGHTING',
            'unit' => 'Pack',
            'last_purchase_price' => 61793,
            'status' => 'active',
        ]);

        $gp = GudangProduct::create([
            'id' => 'SKU-TEST-50',
            'supplier_product_id' => $supplierProduct->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 11,
            'price' => 61793,
            'discount' => 0,
            'status' => 'stored',
        ]);

        // 1. Index view exposes inline price editor trigger & endpoint
        $indexRes = $this->actingAs($user)->get(route('products.index'));
        $indexRes->assertOk();
        $indexRes->assertSee('inline-price-trigger');
        $indexRes->assertSee(route('products.update-price', $supplierProduct->id));

        // 2. PATCH inline price via AJAX JSON
        $patchRes = $this->actingAs($user)->patchJson(route('products.update-price', $supplierProduct->id), [
            'price' => 75500,
        ]);

        $patchRes->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'id' => $supplierProduct->id,
                    'price' => 75500,
                    'formatted_price' => 'Rp 75.500',
                ],
            ]);

        $this->assertEquals(75500.0, (float) $supplierProduct->fresh()->last_purchase_price);
        $this->assertEquals(75500.0, (float) $gp->fresh()->price);
        $catalog = Product::where('seller_sku', 'SKU-TEST-50')->first();
        $this->assertNotNull($catalog);
        $this->assertEquals(75500.0, (float) $catalog->price);
    }

    public function test_inline_price_update_rejects_negative_value(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-202612-0051',
            'name' => 'PT. TEST SUPPLIER 2',
            'status' => 'active',
        ]);

        $supplierProduct = SupplierProduct::create([
            'id' => 'SPR-202612-0051',
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-TEST-51',
            'item_name' => 'BROCO STEKER',
            'unit' => 'pcs',
            'last_purchase_price' => 10000,
            'status' => 'active',
        ]);

        $res = $this->actingAs($user)->patchJson(route('products.update-price', $supplierProduct->id), [
            'price' => -500,
        ]);

        $res->assertStatus(422)
            ->assertJsonValidationErrors(['price']);
        $this->assertEquals(10000.0, (float) $supplierProduct->fresh()->last_purchase_price);
    }
}
