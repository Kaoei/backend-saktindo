<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\Rak;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GudangProductPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_gudang_product_index_paginates_filters_and_uses_ajax_product_options(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $supplier = Supplier::create(['id' => 'SUP-PAG-001', 'name' => 'Supplier Paginate', 'status' => 'active']);
        $rackJs = Rak::create(['rak_kode' => 'R-JS-01', 'location' => 'Lantai 1', 'gudang' => 'js']);
        $rackSjb = Rak::create(['rak_kode' => 'R-SJB-01', 'location' => 'Lantai 2', 'gudang' => 'sjb']);

        $targetSpId = null;
        for ($i = 1; $i <= 35; $i++) {
            $pad = str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $sp = SupplierProduct::create([
                'supplier_id' => $supplier->id,
                'item_name' => "Produk Uji Paginasi {$pad}",
                'sku' => "SKU-PAG-{$pad}",
                'brand' => $i <= 20 ? 'PHILIPS' : 'OSRAM',
                'unit' => 'pcs',
                'last_purchase_price' => 10000 + $i,
                'status' => 'active',
            ]);
            if ($i === 33) {
                $targetSpId = $sp->id;
            }

            GudangProduct::create([
                'id' => "GP-PAG-{$pad}",
                'supplier_product_id' => $sp->id,
                'rack_id' => $i <= 20 ? $rackJs->rak_kode : $rackSjb->rak_kode,
                'gudang_type' => $i <= 20 ? 'JS' : 'SJB',
                'qty' => 10,
                'price' => 10000 + $i,
                'status' => 'stored',
            ]);
        }

        // Default page renders only 25 rows (no full-table OOM) and total aggregate stays 35 / qty 350
        $page1 = $this->actingAs($admin)->get(route('gudang-product.index'));
        $page1->assertOk()
            ->assertSee('Menampilkan 1 - 25 dari 35 produk', false)
            ->assertSee('350', false)
            ->assertDontSee('value="SPR-PAG-001"', false); // Existing product picker is AJAX, not inline options

        $this->assertSame(25, substr_count($page1->getContent(), 'btn-split-rack"'));

        // Page 2 renders remaining 10 rows
        $page2 = $this->actingAs($admin)->get(route('gudang-product.index', ['page' => 2]));
        $page2->assertOk()
            ->assertSee('Menampilkan 26 - 35 dari 35 produk', false);
        $this->assertSame(10, substr_count($page2->getContent(), 'btn-split-rack"'));

        // Filter by gudang SJB returns 15 rows
        $sjb = $this->actingAs($admin)->get(route('gudang-product.index', ['gudang' => 'SJB']));
        $sjb->assertOk()
            ->assertSee('Menampilkan 1 - 15 dari 15 produk', false);

        // Search filters accurately
        $search = $this->actingAs($admin)->get(route('gudang-product.index', ['search' => 'SKU-PAG-033']));
        $search->assertOk()
            ->assertSee('Menampilkan 1 - 1 dari 1 produk', false)
            ->assertSee('Produk Uji Paginasi 033', false);

        // AJAX product-options endpoint returns compact JSON pagination
        $optPage1 = $this->actingAs($admin)->getJson(route('gudang-product.productOptions', ['q' => 'Produk Uji Paginasi', 'page' => 1]));
        $optPage1->assertOk()
            ->assertJsonPath('pagination.more', true)
            ->assertJsonCount(30, 'results');

        $optSearch = $this->actingAs($admin)->getJson(route('gudang-product.productOptions', ['q' => 'SKU-PAG-033']));
        $optSearch->assertOk()
            ->assertJsonPath('pagination.more', false)
            ->assertJsonCount(1, 'results')
            ->assertJsonPath('results.0.id', $targetSpId);
    }
}
