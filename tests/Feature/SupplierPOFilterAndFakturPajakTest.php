<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierPOFilterAndFakturPajakTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->superAdmin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);
    }

    public function test_supplier_po_create_update_and_show_persist_faktur_pajak_number(): void
    {
        $supplier = Supplier::create([
            'name' => 'PT Supplier Pajak Utama',
            'status' => 'active',
        ]);

        $product = SupplierProduct::create([
            'supplier_id' => $supplier->id,
            'item_name' => 'MCB 1P 16A TEST',
            'sku' => 'SKU-PO-FP-01',
            'last_purchase_price' => 50000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        // 1. Create page shows No. Faktur Pajak input
        $this->actingAs($this->superAdmin)
            ->get(route('supplier-po.create'))
            ->assertOk()
            ->assertSee('faktur_pajak_number', false)
            ->assertSee('No. Faktur Pajak');

        // 2. Store PO with faktur_pajak_number
        $this->actingAs($this->superAdmin)
            ->post(route('supplier-po.store'), [
                'supplier_id' => $supplier->id,
                'order_date' => '2026-12-10',
                'reference_number' => 'REF-FP-001',
                'faktur_pajak_number' => '010.000-26.00001234',
                'tax_type' => 'pajak',
                'tax_amount' => 55000,
                'notes' => 'PO dengan faktur pajak',
                'items' => [[
                    'product_id' => $product->id,
                    'qty' => 10,
                    'price' => 50000,
                    'discount_1' => 0,
                ]],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('supplier-po.index'));

        $po = SupplierPO::where('reference_number', 'REF-FP-001')->firstOrFail();
        $this->assertEquals('010.000-26.00001234', $po->faktur_pajak_number);

        // 3. Index, Show, and Edit pages display faktur_pajak_number
        $this->actingAs($this->superAdmin)
            ->get(route('supplier-po.index'))
            ->assertOk()
            ->assertSee('010.000-26.00001234');

        $this->actingAs($this->superAdmin)
            ->get(route('supplier-po.show', $po->id))
            ->assertOk()
            ->assertSee('010.000-26.00001234');

        $this->actingAs($this->superAdmin)
            ->get(route('supplier-po.edit', $po->id))
            ->assertOk()
            ->assertSee('010.000-26.00001234');

        // 4. Update faktur_pajak_number
        $this->actingAs($this->superAdmin)
            ->put(route('supplier-po.update', $po->id), [
                'supplier_id' => $supplier->id,
                'order_date' => '2026-12-11',
                'reference_number' => 'REF-FP-001',
                'faktur_pajak_number' => '010.000-26.00009999',
                'tax_type' => 'pajak',
                'tax_amount' => 55000,
                'status' => 'pending',
                'items' => [[
                    'product_id' => $product->id,
                    'qty' => 10,
                    'price' => 50000,
                    'discount_1' => 0,
                ]],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('supplier-po.index'));

        $po->refresh();
        $this->assertEquals('010.000-26.00009999', $po->faktur_pajak_number);
    }

    public function test_supplier_po_index_filters_by_search_supplier_status_tax_type_and_date_range(): void
    {
        $supA = Supplier::create(['name' => 'PT Cahaya Elektrik', 'status' => 'active']);
        $supB = Supplier::create(['name' => 'CV Sinar Makmur', 'status' => 'active']);

        $po1 = SupplierPO::create([
            'id' => 'SPO-FLT-001',
            'supplier_id' => $supA->id,
            'po_number' => 'P-26/12/7001',
            'reference_number' => 'SJ-CAHAYA-01',
            'faktur_pajak_number' => '010.001-26.00007001',
            'order_date' => '2026-12-01',
            'subtotal' => 1000000,
            'tax_type' => 'pajak',
            'tax_amount' => 110000,
            'total_amount' => 1110000,
            'outstanding_amount' => 1110000,
            'status' => 'received',
        ]);

        $po2 = SupplierPO::create([
            'id' => 'SPO-FLT-002',
            'supplier_id' => $supB->id,
            'po_number' => 'P-26/12/7002',
            'reference_number' => 'SJ-SINAR-02',
            'faktur_pajak_number' => null,
            'order_date' => '2026-12-10',
            'subtotal' => 500000,
            'tax_type' => 'non_pajak',
            'tax_amount' => 0,
            'total_amount' => 500000,
            'outstanding_amount' => 500000,
            'status' => 'pending',
        ]);

        $po3 = SupplierPO::create([
            'id' => 'SPO-FLT-003',
            'supplier_id' => $supA->id,
            'po_number' => 'P-26/12/7003',
            'reference_number' => 'SJ-CAHAYA-03',
            'faktur_pajak_number' => '010.001-26.00007003',
            'order_date' => '2026-12-12',
            'subtotal' => 250000,
            'tax_type' => 'pajak',
            'tax_amount' => 27500,
            'total_amount' => 277500,
            'outstanding_amount' => 277500,
            'status' => 'cancelled',
        ]);

        // Filter by search (No. Faktur Pajak)
        $this->actingAs($this->superAdmin)
            ->get(route('supplier-po.index', ['search' => '010.001-26.00007001']))
            ->assertOk()
            ->assertSee($po1->po_number)
            ->assertDontSee($po2->po_number)
            ->assertDontSee($po3->po_number);

        // Filter by supplier_id
        $this->actingAs($this->superAdmin)
            ->get(route('supplier-po.index', ['supplier_id' => $supB->id]))
            ->assertOk()
            ->assertSee($po2->po_number)
            ->assertDontSee($po1->po_number)
            ->assertDontSee($po3->po_number);

        // Filter by status
        $this->actingAs($this->superAdmin)
            ->get(route('supplier-po.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee($po2->po_number)
            ->assertDontSee($po1->po_number)
            ->assertDontSee($po3->po_number);

        // Filter by tax_type = pajak
        $this->actingAs($this->superAdmin)
            ->get(route('supplier-po.index', ['tax_type' => 'pajak']))
            ->assertOk()
            ->assertSee($po1->po_number)
            ->assertSee($po3->po_number)
            ->assertDontSee($po2->po_number);

        // Filter by tax_type = non_pajak
        $this->actingAs($this->superAdmin)
            ->get(route('supplier-po.index', ['tax_type' => 'non_pajak']))
            ->assertOk()
            ->assertSee($po2->po_number)
            ->assertDontSee($po1->po_number)
            ->assertDontSee($po3->po_number);

        // Filter by date range (2026-12-05 to 2026-12-11 -> only po2)
        $this->actingAs($this->superAdmin)
            ->get(route('supplier-po.index', ['start_date' => '2026-12-05', 'end_date' => '2026-12-11']))
            ->assertOk()
            ->assertSee($po2->po_number)
            ->assertDontSee($po1->po_number)
            ->assertDontSee($po3->po_number);

        // Combined filter (supplier A + status received + pajak) -> only po1
        $this->actingAs($this->superAdmin)
            ->get(route('supplier-po.index', [
                'supplier_id' => $supA->id,
                'status' => 'received',
                'tax_type' => 'pajak',
            ]))
            ->assertOk()
            ->assertSee($po1->po_number)
            ->assertDontSee($po2->po_number)
            ->assertDontSee($po3->po_number);
    }
}
