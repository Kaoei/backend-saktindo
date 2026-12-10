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

class InboundPerItemRackTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_form_shows_per_item_rack_column_and_hides_global_rack_and_hpp_headers(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $this->actingAs($user)
            ->get(route('inbound.create'))
            ->assertOk()
            ->assertSee('Pilihan Rak')
            ->assertDontSee('name="direct_rack_id"', false)
            ->assertDontSee('HPP Unit (Rp)');
    }

    public function test_multi_item_inbound_allocates_each_item_to_its_own_rack_or_pending(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

        $supplier = Supplier::create([
            'id' => 'SUP-000001',
            'name' => 'PT Supplier Multi Rak',
        ]);

        $productA = SupplierProduct::create([
            'id' => 'SP-000001',
            'supplier_id' => $supplier->id,
            'item_name' => 'Lampu LED 12W',
            'sku' => 'LED-12W',
            'last_purchase_price' => 25000,
            'unit' => 'pcs',
        ]);

        $productB = SupplierProduct::create([
            'id' => 'SP-000002',
            'supplier_id' => $supplier->id,
            'item_name' => 'Kabel NYM 2x1.5',
            'sku' => 'NYM-215',
            'last_purchase_price' => 120000,
            'unit' => 'roll',
        ]);

        $productC = SupplierProduct::create([
            'id' => 'SP-000003',
            'supplier_id' => $supplier->id,
            'item_name' => 'Stop Kontak 4 Lubang',
            'sku' => 'SK-4L',
            'last_purchase_price' => 45000,
            'unit' => 'pcs',
        ]);

        $rackA = Rak::create([
            'rak_kode' => 'RAK-A1',
            'location' => 'Lantai 1',
            'gudang' => 'js',
        ]);

        $rackB = Rak::create([
            'rak_kode' => 'RAK-B2',
            'location' => 'Lantai 2',
            'gudang' => 'sjb',
        ]);

        $response = $this->actingAs($user)->post(route('inbound.store'), [
            'supplier_id' => $supplier->id,
            'invoice_number' => 'INV-MULTI-RAK-001',
            'received_date' => '2026-12-10',
            'items' => [
                [
                    'supplier_product_id' => $productA->id,
                    'qty_received' => 10,
                    'qty_damaged' => 0,
                    'qty_missing' => 0,
                    'rack_id' => $rackA->rak_kode,
                    'notes' => 'Masuk ke Rak A1',
                ],
                [
                    'supplier_product_id' => $productB->id,
                    'qty_received' => 5,
                    'qty_damaged' => 0,
                    'qty_missing' => 0,
                    'rack_id' => $rackB->rak_kode,
                    'notes' => 'Masuk ke Rak B2',
                ],
                [
                    'supplier_product_id' => $productC->id,
                    'qty_received' => 7,
                    'qty_damaged' => 0,
                    'qty_missing' => 0,
                    'rack_id' => '',
                    'notes' => 'Pending alokasi rak',
                ],
            ],
        ]);

        $response->assertRedirect(route('inbound.index'));

        // Item A stored in RAK-A1 with HPP fallback = 25000
        $inboundA = InBound::where('supplier_product_id', $productA->id)->firstOrFail();
        $this->assertEquals(25000.0, (float) $inboundA->hpp);
        $this->assertEquals(10, (int) GudangProduct::where('supplier_product_id', $productA->id)->where('rack_id', $rackA->rak_kode)->value('qty'));

        // Item B stored in RAK-B2 with HPP fallback = 120000
        $inboundB = InBound::where('supplier_product_id', $productB->id)->firstOrFail();
        $this->assertEquals(120000.0, (float) $inboundB->hpp);
        $this->assertEquals(5, (int) GudangProduct::where('supplier_product_id', $productB->id)->where('rack_id', $rackB->rak_kode)->value('qty'));

        // Item C stays pending with no GudangProduct allocation yet
        $inboundC = InBound::where('supplier_product_id', $productC->id)->firstOrFail();
        $this->assertEquals('pending', $inboundC->status);
        $this->assertEquals(45000.0, (float) $inboundC->hpp);
        $this->assertFalse(GudangProduct::where('supplier_product_id', $productC->id)->exists());
    }
}
