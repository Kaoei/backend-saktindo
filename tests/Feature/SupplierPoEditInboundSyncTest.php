<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\InBound;
use App\Models\Rak;
use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierPOItem;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Services\StockSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierPoEditInboundSyncTest extends TestCase
{
    use RefreshDatabase;

    private function seedBaseData(): array
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'name' => 'Super Admin',
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-202612-0099',
            'name' => 'PT. FAVORITE INDONESIA',
            'status' => 'active',
        ]);

        $product3000k = SupplierProduct::create([
            'id' => 'SPR-202612-3000',
            'supplier_id' => $supplier->id,
            'item_name' => 'DL LED KOTAK OB 26W 3000K GRAND MORGEN',
            'sku' => 'MGGDLOB026AS30K',
            'unit' => 'pcs',
            'last_purchase_price' => 50000,
            'status' => 'active',
        ]);

        $product6500k = SupplierProduct::create([
            'id' => 'SPR-202612-6500',
            'supplier_id' => $supplier->id,
            'item_name' => 'DL LED KOTAK OB 26W 6500K GRAND MORGEN',
            'sku' => 'MGGDLOB026AS65K',
            'unit' => 'pcs',
            'last_purchase_price' => 52000,
            'status' => 'active',
        ]);

        $productExtra = SupplierProduct::create([
            'id' => 'SPR-202612-9000',
            'supplier_id' => $supplier->id,
            'item_name' => 'STEKER AC ARDE PUTIH',
            'sku' => '7110-55',
            'unit' => 'pcs',
            'last_purchase_price' => 10000,
            'status' => 'active',
        ]);

        $rack = Rak::create([
            'rak_kode' => 'R-01',
            'location' => 'Lantai 1',
            'gudang' => 'js',
        ]);

        $po = SupplierPO::create([
            'id' => 'SPO-000068',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0068',
            'reference_number' => 'MSI26120703',
            'order_date' => '2026-12-12',
            'subtotal' => 500000,
            'total_amount' => 500000,
            'outstanding_amount' => 500000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        SupplierPOItem::create([
            'supplier_po_id' => $po->id,
            'supplier_product_id' => $product3000k->id,
            'qty' => 10,
            'price' => 50000,
        ]);

        return compact('admin', 'supplier', 'product3000k', 'product6500k', 'productExtra', 'rack', 'po');
    }

    public function test_editing_received_po_syncs_pending_inbound_product_and_qty(): void
    {
        $data = $this->seedBaseData();

        $inbound = InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $data['supplier']->id,
            'supplier_product_id' => $data['product3000k']->id,
            'qty_received' => 10,
            'hpp' => 50000,
            'supplier_po_id' => $data['po']->id,
            'received_date' => '2026-12-12',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($data['admin'])->put(route('supplier-po.update', $data['po']->id), [
            'supplier_id' => $data['supplier']->id,
            'order_date' => '2026-12-12',
            'status' => 'received',
            'items' => [
                [
                    'product_id' => $data['product6500k']->id,
                    'qty' => 12,
                    'price' => 52000,
                ],
            ],
        ]);

        $response->assertRedirect(route('supplier-po.index'));

        $inbound->refresh();
        $this->assertSame($data['product6500k']->id, $inbound->supplier_product_id);
        $this->assertSame(12, (int) $inbound->qty_received);
        $this->assertEquals(52000.0, (float) $inbound->hpp);
    }

    public function test_editing_received_po_syncs_stored_inbound_and_moves_rack_stock_to_new_product(): void
    {
        $data = $this->seedBaseData();

        $inbound = InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $data['supplier']->id,
            'supplier_product_id' => $data['product3000k']->id,
            'qty_received' => 10,
            'hpp' => 50000,
            'supplier_po_id' => $data['po']->id,
            'received_date' => '2026-12-12',
            'status' => 'pending',
        ]);
        StockSyncService::storeInboundToRack($inbound, $data['rack']->rak_kode);

        $this->assertSame(10, (int) GudangProduct::where('supplier_product_id', $data['product3000k']->id)->sum('qty'));
        $this->assertSame(0, (int) GudangProduct::where('supplier_product_id', $data['product6500k']->id)->sum('qty'));

        $response = $this->actingAs($data['admin'])->put(route('supplier-po.update', $data['po']->id), [
            'supplier_id' => $data['supplier']->id,
            'order_date' => '2026-12-12',
            'status' => 'received',
            'items' => [
                [
                    'product_id' => $data['product6500k']->id,
                    'qty' => 8,
                    'price' => 52000,
                ],
                [
                    'product_id' => $data['productExtra']->id,
                    'qty' => 5,
                    'price' => 10000,
                ],
            ],
        ]);

        $response->assertRedirect(route('supplier-po.index'));

        $inbound->refresh();
        $this->assertSame($data['product6500k']->id, $inbound->supplier_product_id);
        $this->assertSame(8, (int) $inbound->qty_received);
        $this->assertSame('stored', $inbound->status);

        // Old product stock reversed, new product stock placed on the same rack
        $this->assertSame(0, (int) GudangProduct::where('supplier_product_id', $data['product3000k']->id)->sum('qty'));
        $this->assertSame(8, (int) GudangProduct::where('supplier_product_id', $data['product6500k']->id)->where('rack_id', 'R-01')->sum('qty'));

        // Newly added item created as pending inbound
        $extraInbound = InBound::where('supplier_po_id', $data['po']->id)
            ->where('supplier_product_id', $data['productExtra']->id)
            ->first();
        $this->assertNotNull($extraInbound);
        $this->assertSame('pending', $extraInbound->status);
        $this->assertSame(5, (int) $extraInbound->qty_received);
    }

    public function test_editing_stored_inbound_directly_to_different_product_moves_rack_stock(): void
    {
        $data = $this->seedBaseData();

        $inbound = InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $data['supplier']->id,
            'supplier_product_id' => $data['product3000k']->id,
            'qty_received' => 10,
            'hpp' => 50000,
            'supplier_po_id' => $data['po']->id,
            'received_date' => '2026-12-12',
            'status' => 'pending',
        ]);
        StockSyncService::storeInboundToRack($inbound, $data['rack']->rak_kode);

        $response = $this->actingAs($data['admin'])->put(route('inbound.update', $inbound->id), [
            'supplier_id' => $data['supplier']->id,
            'supplier_product_id' => $data['product6500k']->id,
            'qty_received' => 10,
            'hpp' => 52000,
            'supplier_po_id' => $data['po']->id,
            'received_date' => '2026-12-12',
        ]);

        $response->assertRedirect(route('inbound.index'));

        $inbound->refresh();
        $this->assertSame($data['product6500k']->id, $inbound->supplier_product_id);
        $this->assertSame('stored', $inbound->status);
        $this->assertSame(0, (int) GudangProduct::where('supplier_product_id', $data['product3000k']->id)->sum('qty'));
        $this->assertSame(10, (int) GudangProduct::where('supplier_product_id', $data['product6500k']->id)->where('rack_id', 'R-01')->sum('qty'));
    }
}
