<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\InBound;
use App\Models\Rak;
use App\Models\StockMutation;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PendingStockVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_inbound_is_visible_across_stock_card_products_inbound_gudang_so_and_transitions_cleanly_without_double_stock(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'name' => 'Super Admin',
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-PND-01',
            'name' => 'PT. FATRO LIGHTING',
            'status' => 'active',
        ]);

        $product = SupplierProduct::create([
            'id' => 'SPR-PND-01',
            'supplier_id' => $supplier->id,
            'item_name' => 'LED MR16 10W 6500K 220V FATRO',
            'sku' => 'LMR161065KFT',
            'unit' => 'pcs',
            'last_purchase_price' => 22000,
            'status' => 'active',
        ]);

        $rack = Rak::create([
            'rak_kode' => 'R-F01',
            'location' => 'Lantai 1',
            'gudang' => 'js',
        ]);

        // 1. Barang masuk ke gudang (50 pcs) tanpa pilih rak -> status Pending
        $inbound = InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $supplier->id,
            'supplier_product_id' => $product->id,
            'qty_received' => 50,
            'qty_allocated' => 0,
            'hpp' => 22000,
            'invoice_number' => 'SJ-FATRO-001',
            'received_date' => '2026-12-18',
            'status' => 'pending',
            'pic_name' => 'PIC Gudang',
            'notes' => 'Baru turun kontainer',
        ]);

        // 2. Kartu Stok (web & print) menampilkan Pending Stock 50 pcs
        $this->actingAs($admin)
            ->get(route('stock-cards.index', ['product_id' => $product->id]))
            ->assertOk()
            ->assertSee('Stok Pending')
            ->assertSee('+50 pcs Pending (Belum di Rak)')
            ->assertSee('Pending (Belum di Rak)')
            ->assertSee('SJ-FATRO-001')
            ->assertSee('Masuk Rak');

        $this->actingAs($admin)
            ->get(route('stock-cards.print', ['product_id' => $product->id]))
            ->assertOk()
            ->assertSee('+50 Pending belum di rak')
            ->assertSee('Pending (Belum di Rak)');

        // 3. Master Produk menampilkan 50 pcs (Pending) bukan Stok Kosong
        $this->actingAs($admin)
            ->get(route('products.index', ['search' => 'LMR161065KFT']))
            ->assertOk()
            ->assertSee('50 pcs (Pending)')
            ->assertDontSee('Stok Kosong');

        // 4. Daftar Barang Masuk menampilkan badge +50 pcs Pending & opsi filter "Belum di rak"
        $this->actingAs($admin)
            ->get(route('inbound.index'))
            ->assertOk()
            ->assertSee('+50 pcs Pending')
            ->assertSee('value="belum_di_rak"', false)
            ->assertSee('Belum di rak');

        // 5. Stok Gudang menampilkan banner Pending Inbound + badge 1 Pending
        $this->actingAs($admin)
            ->get(route('gudang-product.index'))
            ->assertOk()
            ->assertSee('1 Pending')
            ->assertSee('Barang Masuk Pending')
            ->assertSee('LED MR16 10W 6500K 220V FATRO');

        // 6. Form SO menampilkan info Pending belum di rak: +50 pcs
        $this->actingAs($admin)
            ->get(route('sales-finance.create'))
            ->assertOk()
            ->assertSee('Pending belum di rak: +50 pcs');

        // 7. PIC Gudang klik Masuk Rak -> alokasi 50 pcs ke rak R-F01
        $this->actingAs($admin)
            ->post(route('gudang-product.store'), [
                'in_bound_id' => $inbound->id,
                'allocations' => [
                    [
                        'rack_id' => $rack->rak_kode,
                        'gudang_type' => 'JS',
                        'qty' => 50,
                    ],
                ],
            ])
            ->assertRedirect();

        // ANTI STOK GANDA: tepat 50 di rak, tepat 1 mutasi masuk (50), dan Pending otomatis 0!
        $this->assertSame('stored', $inbound->fresh()->status);
        $this->assertSame(50, (int) GudangProduct::where('supplier_product_id', $product->id)->sum('qty'));
        $this->assertSame(1, StockMutation::where('supplier_product_id', $product->id)->count());
        $this->assertSame(50, (int) StockMutation::where('supplier_product_id', $product->id)->value('balance'));

        // Pending badge otomatis hilang di Kartu Stok & Master Produk setelah masuk rak
        $this->actingAs($admin)
            ->get(route('stock-cards.index', ['product_id' => $product->id]))
            ->assertOk()
            ->assertDontSee('+50 pcs Pending (Belum di Rak)');

        $this->actingAs($admin)
            ->get(route('products.index', ['search' => 'LMR161065KFT']))
            ->assertOk()
            ->assertSee('50 pcs')
            ->assertDontSee('50 pcs (Pending)');
    }
}
