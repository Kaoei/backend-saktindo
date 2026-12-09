<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierPOItem;
use App\Models\SupplierProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierPOEditAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;
    private SupplierProduct $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->supplier = Supplier::create([
            'id' => 'SUP-000001',
            'name' => 'PT. Indo Listrik Nusantara',
            'payment_due_days' => 30,
        ]);

        $this->product = SupplierProduct::create([
            'id' => 'SP-000001',
            'supplier_id' => $this->supplier->id,
            'item_name' => 'MCB 10A 1P',
            'sku' => 'MCB-10A-1P',
            'last_purchase_price' => 50000,
            'unit' => 'pcs',
        ]);
    }

    private function createPo(string $status = 'received', float $paidAmount = 0): SupplierPO
    {
        $poId = SupplierPO::generateId();
        $seq = substr($poId, -4);

        $po = SupplierPO::create([
            'id' => $poId,
            'supplier_id' => $this->supplier->id,
            'po_number' => 'P-26/12/' . $seq,
            'reference_number' => 'INDO/26-12-99999',
            'order_date' => '2026-12-07',
            'due_date' => '2027-01-06',
            'subtotal' => 100000,
            'additional_discount' => 0,
            'tax_type' => 'non_pajak',
            'tax_amount' => 0,
            'total_amount' => 100000,
            'paid_amount' => $paidAmount,
            'outstanding_amount' => max(0, 100000 - $paidAmount),
            'payment_status' => $paidAmount >= 100000 ? 'paid' : ($paidAmount > 0 ? 'partial' : 'unpaid'),
            'status' => $status,
            'notes' => 'Initial note',
        ]);

        SupplierPOItem::create([
            'supplier_po_id' => $po->id,
            'supplier_product_id' => $this->product->id,
            'qty' => 2,
            'price' => 50000,
            'discount' => 0,
            'discount_1' => 0,
            'discount_2' => 0,
            'discount_3' => 0,
            'discount_4' => 0,
        ]);

        return $po;
    }

    public function test_sales_finance_and_super_admin_can_see_edit_button_and_update_received_po(): void
    {
        $allowedRoles = [
            User::ROLE_SALES,
            User::ROLE_FINANCE,
            User::ROLE_SUPER_ADMIN,
        ];

        foreach ($allowedRoles as $index => $role) {
            $user = User::factory()->create(['role' => $role]);
            $po = $this->createPo('received', 50000);

            // Index page shows Edit button for received PO
            $this->actingAs($user)
                ->get(route('supplier-po.index'))
                ->assertOk()
                ->assertSee(route('supplier-po.edit', $po->id), false);

            // Show page shows Edit PO button
            $this->actingAs($user)
                ->get(route('supplier-po.show', $po->id))
                ->assertOk()
                ->assertSee(route('supplier-po.edit', $po->id), false);

            // Edit form loads cleanly
            $this->actingAs($user)
                ->get(route('supplier-po.edit', $po->id))
                ->assertOk()
                ->assertSee('Edit Purchase Order Supplier');

            // Update succeeds and recalculates total & outstanding
            $newQty = 3 + $index;
            $response = $this->actingAs($user)->put(route('supplier-po.update', $po->id), [
                'supplier_id' => $this->supplier->id,
                'order_date' => '2026-12-08',
                'reference_number' => 'REF-UPDATED-' . strtoupper($role),
                'status' => 'received',
                'notes' => 'Updated by ' . $role,
                'additional_discount' => 0,
                'tax_type' => 'non_pajak',
                'tax_amount' => 0,
                'items' => [
                    [
                        'product_id' => $this->product->id,
                        'qty' => $newQty,
                        'price' => 50000,
                        'discount_1' => 0,
                        'discount_2' => 0,
                        'discount_3' => 0,
                        'discount_4' => 0,
                    ],
                ],
            ]);

            $response->assertRedirect(route('supplier-po.index'));

            $po->refresh();
            $expectedTotal = $newQty * 50000;
            $this->assertEquals('REF-UPDATED-' . strtoupper($role), $po->reference_number);
            $this->assertEquals($expectedTotal, (float) $po->total_amount);
            $this->assertEquals($expectedTotal - 50000, (float) $po->outstanding_amount);
            $this->assertEquals('partial', $po->payment_status);
        }
    }

    public function test_unauthorized_roles_cannot_see_edit_button_or_access_edit_endpoints(): void
    {
        $blockedRoles = [
            User::ROLE_GUDANG,
            User::ROLE_ADMIN,
            User::ROLE_TEKNISI,
        ];

        $po = $this->createPo('pending');

        foreach ($blockedRoles as $role) {
            $user = User::factory()->create(['role' => $role]);

            // Edit button must NOT be rendered on index or show page
            $this->actingAs($user)
                ->get(route('supplier-po.index'))
                ->assertOk()
                ->assertDontSee(route('supplier-po.edit', $po->id), false);

            $this->actingAs($user)
                ->get(route('supplier-po.show', $po->id))
                ->assertOk()
                ->assertDontSee(route('supplier-po.edit', $po->id), false);

            // Direct GET /edit must return 403
            $this->actingAs($user)
                ->get(route('supplier-po.edit', $po->id))
                ->assertForbidden();

            // Direct PUT /update must return 403
            $this->actingAs($user)
                ->put(route('supplier-po.update', $po->id), [
                    'supplier_id' => $this->supplier->id,
                    'order_date' => '2026-12-08',
                    'items' => [
                        [
                            'product_id' => $this->product->id,
                            'qty' => 10,
                            'price' => 50000,
                        ],
                    ],
                ])
                ->assertForbidden();
        }
    }

    public function test_cancelled_po_cannot_be_edited_even_by_super_admin(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $po = $this->createPo('cancelled');

        $this->actingAs($superAdmin)
            ->get(route('supplier-po.index'))
            ->assertOk()
            ->assertDontSee(route('supplier-po.edit', $po->id), false);

        $this->actingAs($superAdmin)
            ->get(route('supplier-po.edit', $po->id))
            ->assertRedirect(route('supplier-po.index'))
            ->assertSessionHas('error');
    }
}
