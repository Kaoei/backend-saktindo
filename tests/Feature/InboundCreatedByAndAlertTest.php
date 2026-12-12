<?php

namespace Tests\Feature;

use App\Models\InBound;
use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierPOItem;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InboundCreatedByAndAlertTest extends TestCase
{
    use RefreshDatabase;

    public function test_in_bounds_created_by_column_is_string_type_for_custom_user_ids(): void
    {
        $columnType = strtolower((string) Schema::getColumnType('in_bounds', 'created_by'));

        $this->assertContains($columnType, ['varchar', 'string', 'text'], "Expected string-compatible column type for in_bounds.created_by, got: {$columnType}");
    }

    public function test_processing_supplier_po_saves_string_user_id_and_marks_po_received(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'name' => 'Super Admin (Ceceh)',
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-202612-0019',
            'name' => 'MULIAMAS ELECTRIC',
            'status' => 'active',
        ]);

        $product = SupplierProduct::create([
            'id' => 'SPR-202612-0001',
            'supplier_id' => $supplier->id,
            'item_name' => 'Kabel NYM 2x1.5',
            'sku' => 'KBL-001',
            'unit' => 'roll',
            'last_purchase_price' => 500000,
            'status' => 'active',
        ]);

        $po = SupplierPO::create([
            'id' => 'SPO-000040',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0040',
            'reference_number' => '1876/XII/26',
            'order_date' => '2026-12-09',
            'subtotal' => 1571400,
            'total_amount' => 1571400,
            'outstanding_amount' => 1571400,
            'payment_status' => 'unpaid',
            'status' => 'pending',
        ]);

        SupplierPOItem::create([
            'supplier_po_id' => $po->id,
            'supplier_product_id' => $product->id,
            'qty' => 3,
            'price' => 523800,
        ]);

        $response = $this->actingAs($user)->post(route('inbound.store'), [
            'supplier_po_id' => $po->id,
            'supplier_id' => $supplier->id,
            'received_date' => '2026-12-12',
            'pic_name' => 'Super Admin (Ceceh)',
            'items' => [
                [
                    'is_checked' => '1',
                    'supplier_product_id' => $product->id,
                    'qty_received' => 3,
                    'qty_damaged' => 0,
                    'qty_missing' => 0,
                    'hpp' => 523800,
                ],
            ],
        ]);

        $response->assertRedirect(route('inbound.index'));
        $response->assertSessionHas('success');

        $inbound = InBound::where('supplier_po_id', $po->id)->first();
        $this->assertNotNull($inbound);
        $this->assertSame($user->id, $inbound->created_by);
        $this->assertSame('Super Admin (Ceceh)', $inbound->pic_name);
        $this->assertSame('received', $po->fresh()->status);
    }

    public function test_inbound_create_view_renders_session_error_alert(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
        ]);

        $response = $this->actingAs($user)
            ->withSession(['error' => 'Terjadi kesalahan penyimpanan database.'])
            ->get(route('inbound.create'));

        $response->assertOk();
        $response->assertSee('Terjadi kesalahan penyimpanan database.');
    }
}
