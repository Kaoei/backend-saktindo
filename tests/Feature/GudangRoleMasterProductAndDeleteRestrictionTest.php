<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\InBound;
use App\Models\Rak;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GudangRoleMasterProductAndDeleteRestrictionTest extends TestCase
{
    use RefreshDatabase;

    private function seedWarehouseFixtures(): array
    {
        $gudang = User::factory()->create([
            'role' => User::ROLE_GUDANG,
            'name' => 'Staff Gudang',
        ]);

        $superAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'name' => 'Super Admin',
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-202612-0077',
            'name' => 'PT. GUDANG TEST',
            'status' => 'active',
        ]);

        $rack = Rak::create([
            'rak_kode' => 'R-GD-01',
            'location' => 'Lantai 1',
            'gudang' => 'js',
        ]);

        $product = SupplierProduct::create([
            'id' => 'SPR-202612-0077',
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-GD-77',
            'item_name' => 'LAMPU LED GUDANG 12W',
            'brand' => 'MORGEN',
            'category' => 'LIGHTING',
            'unit' => 'pcs',
            'last_purchase_price' => 25000,
            'status' => 'active',
        ]);

        GudangProduct::create([
            'id' => 'SKU-GD-77',
            'supplier_product_id' => $product->id,
            'rack_id' => $rack->rak_kode,
            'gudang_type' => 'JS',
            'qty' => 20,
            'price' => 25000,
            'discount' => 0,
            'status' => 'stored',
        ]);

        $inbound = InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $supplier->id,
            'supplier_product_id' => $product->id,
            'qty_received' => 10,
            'hpp' => 25000,
            'received_date' => '2026-12-14',
            'status' => 'pending',
        ]);

        return compact('gudang', 'superAdmin', 'supplier', 'rack', 'product', 'inbound');
    }

    public function test_gudang_can_view_master_products_readonly_and_is_blocked_from_mutations(): void
    {
        $data = $this->seedWarehouseFixtures();

        // Can view Master Produk & see rack info + Masuk Barang ke Rak, without edit/delete/add controls
        $res = $this->actingAs($data['gudang'])->get(route('products.index'));
        $res->assertOk();
        $res->assertSee('Master Product');
        $res->assertSee('LAMPU LED GUDANG 12W');
        $res->assertSee('R-GD-01');
        $res->assertSee('Masuk Barang ke Rak');
        $res->assertSee('Cek Rak');
        $res->assertDontSee('Add Product');
        $res->assertDontSee('Klik untuk ubah harga unit langsung');
        $res->assertDontSee('Edit Master Produk');
        $res->assertDontSee('Hapus Produk');

        // Blocked from all product mutation endpoints
        $this->actingAs($data['gudang'])->get(route('products.create'))->assertForbidden();
        $this->actingAs($data['gudang'])->post(route('products.store'), ['item_name' => 'Test'])->assertForbidden();
        $this->actingAs($data['gudang'])->get(route('products.edit', $data['product']->id))->assertForbidden();
        $this->actingAs($data['gudang'])->put(route('products.update', $data['product']->id), ['item_name' => 'X', 'sku' => 'X'])->assertForbidden();
        $this->actingAs($data['gudang'])->patchJson(route('products.update-price', $data['product']->id), ['price' => 30000])->assertForbidden();
        $this->actingAs($data['gudang'])->delete(route('products.destroy', $data['product']->id))->assertForbidden();
        $this->actingAs($data['gudang'])->post(route('products.sync'))->assertForbidden();
    }

    public function test_gudang_can_edit_rak_and_inbound_but_cannot_delete_either(): void
    {
        $data = $this->seedWarehouseFixtures();

        // Rak: can view & edit, no delete button, DELETE returns 403
        $rakIndex = $this->actingAs($data['gudang'])->get(route('rak.index'));
        $rakIndex->assertOk();
        $rakIndex->assertSee('Edit');
        $rakIndex->assertDontSee('title="Delete Rak"', false);

        $this->actingAs($data['gudang'])->put(route('rak.update', $data['rack']->rak_kode), [
            'rak_kode' => $data['rack']->rak_kode,
            'location' => 'Lantai 2',
            'gudang' => 'js',
        ])->assertRedirect(route('rak.index'));
        $this->assertSame('Lantai 2', $data['rack']->fresh()->location);

        $this->actingAs($data['gudang'])->delete(route('rak.destroy', $data['rack']->rak_kode))->assertForbidden();
        $this->assertNotNull(Rak::find($data['rack']->rak_kode));

        // Inbound: can view & edit pending, no delete button, DELETE returns 403
        $inboundIndex = $this->actingAs($data['gudang'])->get(route('inbound.index'));
        $inboundIndex->assertOk();
        $inboundIndex->assertSee('Masuk Rak');
        $inboundIndex->assertDontSee('data-inbound-action=', false);

        $this->actingAs($data['gudang'])->put(route('inbound.update', $data['inbound']->id), [
            'supplier_id' => $data['supplier']->id,
            'supplier_product_id' => $data['product']->id,
            'qty_received' => 15,
            'hpp' => 25000,
            'received_date' => '2026-12-14',
        ])->assertRedirect(route('inbound.index'));
        $this->assertSame(15, (int) $data['inbound']->fresh()->qty_received);

        $this->actingAs($data['gudang'])->delete(route('inbound.destroy', $data['inbound']->id))->assertForbidden();
        $this->assertNotNull(InBound::find($data['inbound']->id));

        // Super Admin can still delete inbound and rack
        $this->actingAs($data['superAdmin'])->delete(route('inbound.destroy', $data['inbound']->id))->assertRedirect(route('inbound.index'));
        $this->assertNull(InBound::find($data['inbound']->id));
    }
}
