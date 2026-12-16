<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\InBound;
use App\Models\Product;
use App\Models\Rak;
use App\Models\StockMutation;
use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierPOItem;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierPoFromUnlinkedInboundTest extends TestCase
{
    use RefreshDatabase;

    private function seedBase(): array
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'name' => 'Super Admin',
        ]);

        $gudang = User::factory()->create([
            'role' => User::ROLE_GUDANG,
            'name' => 'PIC Gudang Budi',
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-202612-0101',
            'name' => 'PT. SUMBER ELEKTRIK',
            'status' => 'active',
        ]);

        $productA = SupplierProduct::create([
            'id' => 'SPR-202612-0101',
            'supplier_id' => $supplier->id,
            'item_name' => 'LAMPU LED PANEL 18W PUTIH',
            'sku' => 'LED-PNL-18W',
            'unit' => 'pcs',
            'last_purchase_price' => 45000,
            'status' => 'active',
        ]);

        $productB = SupplierProduct::create([
            'id' => 'SPR-202612-0102',
            'supplier_id' => $supplier->id,
            'item_name' => 'SAKLAR ENGKEL INBOW',
            'sku' => 'SKL-ENG-01',
            'unit' => 'pcs',
            'last_purchase_price' => 15000,
            'status' => 'active',
        ]);

        $rack = Rak::create([
            'rak_kode' => 'R-A1',
            'location' => 'Lantai 1',
            'gudang' => 'js',
        ]);

        return compact('admin', 'gudang', 'supplier', 'productA', 'productB', 'rack');
    }

    public function test_inbound_without_po_then_create_po_linking_inbound_does_not_double_stock(): void
    {
        $data = $this->seedBase();

        // 1. PIC Gudang input Barang Masuk tanpa PO langsung masuk ke Rak R-A1 (qty 10)
        $inboundResp = $this->actingAs($data['gudang'])->post(route('inbound.store'), [
            'supplier_id' => $data['supplier']->id,
            'supplier_po_id' => null,
            'invoice_number' => 'SJ-2026-0099',
            'received_date' => '2026-12-15',
            'pic_name' => 'PIC Gudang Budi',
            'items' => [
                [
                    'supplier_product_id' => $data['productA']->id,
                    'qty_received' => 10,
                    'qty_damaged' => 0,
                    'qty_missing' => 0,
                    'rack_id' => $data['rack']->rak_kode,
                    'hpp' => 45000,
                    'notes' => 'Datang duluan sebelum PO',
                ],
            ],
        ]);
        $inboundResp->assertRedirect(route('inbound.index'));

        $inbound = InBound::firstOrFail();
        $this->assertNull($inbound->supplier_po_id);
        $this->assertSame('stored', $inbound->status);
        $this->assertSame(10, (int) GudangProduct::where('supplier_product_id', $data['productA']->id)->sum('qty'));
        $this->assertSame(1, StockMutation::where('supplier_product_id', $data['productA']->id)->count());

        // Buat juga 1 inbound Saldo Awal & 1 inbound cancelled untuk memastikan keduanya dikecualikan dari API
        InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $data['supplier']->id,
            'supplier_product_id' => $data['productB']->id,
            'qty_received' => 50,
            'hpp' => 15000,
            'received_date' => '2026-12-01',
            'status' => 'stored',
            'notes' => 'Saldo Awal Stok (Auto Reconcile)',
        ]);
        InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $data['supplier']->id,
            'supplier_product_id' => $data['productB']->id,
            'qty_received' => 5,
            'hpp' => 15000,
            'received_date' => '2026-12-15',
            'status' => 'cancelled',
            'notes' => 'Dibatalkan',
        ]);

        // 2. Cek API unlinked inbounds: hanya 1 inbound valid yang muncul
        $apiResp = $this->actingAs($data['admin'])->getJson(route('supplier-po.api.unlinked-inbounds', [
            'supplier_id' => $data['supplier']->id,
        ]));
        $apiResp->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $inbound->id)
            ->assertJsonPath('data.0.qty_received', 10);

        // 3. Cek halaman inbound.index menampilkan shortcut Buat PO dan supplier-po.create prefill berfungsi
        $this->actingAs($data['admin'])
            ->get(route('inbound.index'))
            ->assertOk()
            ->assertSee('Buat PO');

        $this->actingAs($data['admin'])
            ->get(route('supplier-po.create', ['inbound_ids' => $inbound->id]))
            ->assertOk()
            ->assertSee($inbound->id)
            ->assertSee('SJ-2026-0099');

        // 4. Buat Supplier PO dengan memilih barang masuk yang sudah ada (diskon 10% -> HPP net 40.500)
        $poResp = $this->actingAs($data['admin'])->post(route('supplier-po.store'), [
            'supplier_id' => $data['supplier']->id,
            'order_date' => '2026-12-16',
            'reference_number' => 'SJ-2026-0099',
            'tax_type' => 'non_pajak',
            'items' => [
                [
                    'inbound_id' => $inbound->id,
                    'product_id' => $data['productA']->id,
                    'qty' => 10,
                    'price' => 45000,
                    'discount_1' => 10,
                ],
            ],
        ]);
        $poResp->assertRedirect(route('supplier-po.index'));

        $po = SupplierPO::firstOrFail();
        // Status PO otomatis 'received' agar tidak diproses ulang di Barang Masuk
        $this->assertSame('received', $po->status);
        $this->assertEquals(405000.00, (float) $po->total_amount);

        // Inbound lama tertaut ke PO & HPP diperbarui ke harga net PO
        $inbound->refresh();
        $this->assertSame($po->id, $inbound->supplier_po_id);
        $this->assertEquals(40500.00, (float) $inbound->hpp);

        // ANTI STOK GANDA: Stok gudang, master produk, dan jumlah mutasi TIDAK bertambah dobel!
        $this->assertSame(10, (int) GudangProduct::where('supplier_product_id', $data['productA']->id)->sum('qty'));
        $catalogProduct = Product::where('seller_sku', $data['productA']->sku)->first();
        $this->assertNotNull($catalogProduct);
        $this->assertSame(10, (int) $catalogProduct->quantity);

        $mutations = StockMutation::where('supplier_product_id', $data['productA']->id)->get();
        $this->assertCount(1, $mutations);
        $this->assertSame($po->po_number, $mutations->first()->reference_number);
        $this->assertEquals(40500.00, (float) $mutations->first()->unit_cost);
        $this->assertSame(10, (int) $mutations->first()->balance);

        // Inbound sudah tidak muncul lagi di daftar API Non-PO
        $this->actingAs($data['admin'])
            ->getJson(route('supplier-po.api.unlinked-inbounds'))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        // PO berstatus received tidak muncul sebagai pending PO di halaman tambah Barang Masuk
        $this->actingAs($data['gudang'])
            ->get(route('inbound.create'))
            ->assertOk()
            ->assertDontSee($po->po_number);
    }

    public function test_qty_change_on_linked_inbound_po_adjusts_only_delta_not_double(): void
    {
        $data = $this->seedBase();

        $this->actingAs($data['gudang'])->post(route('inbound.store'), [
            'supplier_id' => $data['supplier']->id,
            'received_date' => '2026-12-15',
            'items' => [
                [
                    'supplier_product_id' => $data['productA']->id,
                    'qty_received' => 10,
                    'rack_id' => $data['rack']->rak_kode,
                    'hpp' => 45000,
                ],
            ],
        ]);
        $inbound = InBound::firstOrFail();
        $this->assertSame(10, (int) GudangProduct::where('supplier_product_id', $data['productA']->id)->sum('qty'));

        // Saat buat PO, user menyesuaikan qty dari 10 menjadi 12 -> stok akhir harus 12 (bukan 22)
        $this->actingAs($data['admin'])->post(route('supplier-po.store'), [
            'supplier_id' => $data['supplier']->id,
            'order_date' => '2026-12-16',
            'tax_type' => 'non_pajak',
            'items' => [
                [
                    'inbound_id' => $inbound->id,
                    'product_id' => $data['productA']->id,
                    'qty' => 12,
                    'price' => 45000,
                ],
            ],
        ])->assertRedirect(route('supplier-po.index'));

        $this->assertSame(12, (int) GudangProduct::where('supplier_product_id', $data['productA']->id)->sum('qty'));
        $this->assertSame(12, (int) $inbound->fresh()->qty_received);
    }

    public function test_mixed_po_links_existing_inbound_and_creates_pending_inbound_for_new_item(): void
    {
        $data = $this->seedBase();

        // Product A sudah masuk gudang tanpa PO (qty 8)
        $this->actingAs($data['gudang'])->post(route('inbound.store'), [
            'supplier_id' => $data['supplier']->id,
            'received_date' => '2026-12-15',
            'items' => [
                [
                    'supplier_product_id' => $data['productA']->id,
                    'qty_received' => 8,
                    'rack_id' => $data['rack']->rak_kode,
                    'hpp' => 45000,
                ],
            ],
        ]);
        $inboundA = InBound::firstOrFail();

        // Buat PO campuran: Product A (dari inbound) + Product B (item baru belum masuk gudang)
        $this->actingAs($data['admin'])->post(route('supplier-po.store'), [
            'supplier_id' => $data['supplier']->id,
            'order_date' => '2026-12-16',
            'tax_type' => 'non_pajak',
            'items' => [
                [
                    'inbound_id' => $inboundA->id,
                    'product_id' => $data['productA']->id,
                    'qty' => 8,
                    'price' => 45000,
                ],
                [
                    'product_id' => $data['productB']->id,
                    'qty' => 20,
                    'price' => 15000,
                ],
            ],
        ])->assertRedirect(route('supplier-po.index'));

        $po = SupplierPO::firstOrFail();
        $this->assertSame('received', $po->status);

        // Product A stok tetap 8 (tidak double)
        $this->assertSame(8, (int) GudangProduct::where('supplier_product_id', $data['productA']->id)->sum('qty'));

        // Product B dibuatkan inbound pending (stok gudang 0 sampai di-Masuk Rak)
        $inboundB = InBound::where('supplier_product_id', $data['productB']->id)
            ->where('supplier_po_id', $po->id)
            ->first();
        $this->assertNotNull($inboundB);
        $this->assertSame('pending', $inboundB->status);
        $this->assertSame(20, (int) $inboundB->qty_received);
        $this->assertSame(0, (int) GudangProduct::where('supplier_product_id', $data['productB']->id)->sum('qty'));
    }

    public function test_prevents_double_linking_duplicate_or_product_mismatch(): void
    {
        $data = $this->seedBase();

        $this->actingAs($data['gudang'])->post(route('inbound.store'), [
            'supplier_id' => $data['supplier']->id,
            'received_date' => '2026-12-15',
            'items' => [
                [
                    'supplier_product_id' => $data['productA']->id,
                    'qty_received' => 5,
                    'rack_id' => $data['rack']->rak_kode,
                    'hpp' => 45000,
                ],
            ],
        ]);
        $inbound = InBound::firstOrFail();

        // 1. Produk tidak sesuai dengan inbound -> ditolak
        $this->actingAs($data['admin'])->post(route('supplier-po.store'), [
            'supplier_id' => $data['supplier']->id,
            'order_date' => '2026-12-16',
            'tax_type' => 'non_pajak',
            'items' => [
                [
                    'inbound_id' => $inbound->id,
                    'product_id' => $data['productB']->id,
                    'qty' => 5,
                    'price' => 15000,
                ],
            ],
        ])->assertSessionHasErrors('items.0.product_id');
        $this->assertSame(0, SupplierPO::count());

        // 2. Duplikat inbound_id dalam satu PO -> ditolak
        $this->actingAs($data['admin'])->post(route('supplier-po.store'), [
            'supplier_id' => $data['supplier']->id,
            'order_date' => '2026-12-16',
            'tax_type' => 'non_pajak',
            'items' => [
                [
                    'inbound_id' => $inbound->id,
                    'product_id' => $data['productA']->id,
                    'qty' => 5,
                    'price' => 45000,
                ],
                [
                    'inbound_id' => $inbound->id,
                    'product_id' => $data['productA']->id,
                    'qty' => 5,
                    'price' => 45000,
                ],
            ],
        ])->assertSessionHasErrors('items');
        $this->assertSame(0, SupplierPO::count());

        // 3. Buat PO pertama berhasil
        $this->actingAs($data['admin'])->post(route('supplier-po.store'), [
            'supplier_id' => $data['supplier']->id,
            'order_date' => '2026-12-16',
            'tax_type' => 'non_pajak',
            'items' => [
                [
                    'inbound_id' => $inbound->id,
                    'product_id' => $data['productA']->id,
                    'qty' => 5,
                    'price' => 45000,
                ],
            ],
        ])->assertRedirect(route('supplier-po.index'));
        $this->assertSame(1, SupplierPO::count());

        // 4. Coba buat PO kedua menggunakan inbound yang sama -> ditolak
        $this->actingAs($data['admin'])->post(route('supplier-po.store'), [
            'supplier_id' => $data['supplier']->id,
            'order_date' => '2026-12-16',
            'tax_type' => 'non_pajak',
            'items' => [
                [
                    'inbound_id' => $inbound->id,
                    'product_id' => $data['productA']->id,
                    'qty' => 5,
                    'price' => 45000,
                ],
            ],
        ])->assertSessionHasErrors('items.0.inbound_id');
        $this->assertSame(1, SupplierPO::count());
        $this->assertSame(5, (int) GudangProduct::where('supplier_product_id', $data['productA']->id)->sum('qty'));
    }

    public function test_edit_pending_po_can_link_unlinked_inbound_and_delete_po_detaches_cleanly(): void
    {
        $data = $this->seedBase();

        // Barang masuk dulu tanpa PO (qty 6)
        $this->actingAs($data['gudang'])->post(route('inbound.store'), [
            'supplier_id' => $data['supplier']->id,
            'invoice_number' => 'SJ-EDIT-01',
            'received_date' => '2026-12-15',
            'items' => [
                [
                    'supplier_product_id' => $data['productA']->id,
                    'qty_received' => 6,
                    'rack_id' => $data['rack']->rak_kode,
                    'hpp' => 45000,
                ],
            ],
        ]);
        $inbound = InBound::firstOrFail();

        // Buat PO pending manual dulu
        $po = SupplierPO::create([
            'id' => SupplierPO::generateId(),
            'supplier_id' => $data['supplier']->id,
            'po_number' => 'P-26/12/0901',
            'order_date' => '2026-12-16',
            'subtotal' => 270000,
            'total_amount' => 270000,
            'outstanding_amount' => 270000,
            'payment_status' => 'unpaid',
            'status' => 'pending',
        ]);
        SupplierPOItem::create([
            'supplier_po_id' => $po->id,
            'supplier_product_id' => $data['productA']->id,
            'qty' => 6,
            'price' => 45000,
        ]);

        // Edit PO untuk menautkan barang masuk Non-PO tersebut
        $this->actingAs($data['admin'])->put(route('supplier-po.update', $po->id), [
            'supplier_id' => $data['supplier']->id,
            'order_date' => '2026-12-16',
            'status' => 'pending',
            'tax_type' => 'non_pajak',
            'items' => [
                [
                    'inbound_id' => $inbound->id,
                    'product_id' => $data['productA']->id,
                    'qty' => 6,
                    'price' => 45000,
                ],
            ],
        ])->assertRedirect(route('supplier-po.index'));

        $po->refresh();
        $inbound->refresh();
        $this->assertSame('received', $po->status);
        $this->assertSame($po->id, $inbound->supplier_po_id);
        $this->assertSame(6, (int) GudangProduct::where('supplier_product_id', $data['productA']->id)->sum('qty'));
        $this->assertSame(
            $po->po_number,
            StockMutation::where('reference_type', 'inbound')->where('reference_id', $inbound->id)->value('reference_number')
        );

        // Hapus PO -> inbound terlepas bersih (tidak jadi orphan), stok tetap 6, dan tersedia lagi di API Non-PO
        $this->actingAs($data['admin'])->delete(route('supplier-po.destroy', $po->id))
            ->assertRedirect(route('supplier-po.index'));

        $inbound->refresh();
        $this->assertNull($inbound->supplier_po_id);
        $this->assertSame(6, (int) GudangProduct::where('supplier_product_id', $data['productA']->id)->sum('qty'));
        $this->assertSame(
            'SJ-EDIT-01',
            StockMutation::where('reference_type', 'inbound')->where('reference_id', $inbound->id)->value('reference_number')
        );

        $this->actingAs($data['admin'])
            ->getJson(route('supplier-po.api.unlinked-inbounds'))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $inbound->id);
    }
}
