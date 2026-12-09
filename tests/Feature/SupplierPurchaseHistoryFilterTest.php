<?php

namespace Tests\Feature;

use App\Models\InBound;
use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierPOItem;
use App\Models\SupplierProduct;
use App\Models\SupplierPurchaseHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierPurchaseHistoryFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class]);
    }

    protected function actingAsSuperAdmin(): User
    {
        $user = User::firstOrCreate(
            ['email' => 'purchase_history_admin@example.com'],
            [
                'name' => 'Super Admin Purchase Test',
                'password' => bcrypt('password'),
                'role' => User::ROLE_SUPER_ADMIN,
                'status' => 'active',
            ]
        );
        $this->actingAs($user);
        return $user;
    }

    public function test_riwayat_pembelian_displays_po_standalone_inbound_manual_and_supports_all_filters(): void
    {
        $this->actingAsSuperAdmin();

        $supA = Supplier::create(['name' => 'PT. INDO LISTRIK', 'status' => 'active']);
        $supB = Supplier::create(['name' => 'SAHABAT ABADI', 'status' => 'active']);

        $prodMcb = SupplierProduct::create([
            'supplier_id' => $supA->id,
            'sku' => 'SKU-MCB-20A',
            'item_name' => 'MCB 1 P 20A CHINT',
            'last_purchase_price' => 55929,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        $prodLed = SupplierProduct::create([
            'supplier_id' => $supB->id,
            'sku' => 'SKU-LED-18W',
            'item_name' => 'LED PANEL 18W PHILIPS',
            'last_purchase_price' => 100000,
            'unit' => 'pcs',
            'status' => 'active',
        ]);

        // 1. Real Supplier PO with tiered discount (50% then 10% -> net = 55929 * 0.5 * 0.9 = 25168.05, qty=2 -> 50336.10)
        $po = SupplierPO::create([
            'id' => 'SPO-TEST-01',
            'supplier_id' => $supA->id,
            'po_number' => 'P-26/12/0099',
            'reference_number' => 'INV-SUP-99',
            'order_date' => '2026-12-06',
            'subtotal' => 50336.10,
            'total_amount' => 50336.10,
            'outstanding_amount' => 50336.10,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        SupplierPOItem::create([
            'supplier_po_id' => $po->id,
            'supplier_product_id' => $prodMcb->id,
            'qty' => 2,
            'price' => 55929,
            'discount' => 50,
            'discount_1' => 50,
            'discount_2' => 10,
            'discount_3' => 0,
            'discount_4' => 0,
        ]);

        // 2. Standalone real InBound (no PO) on different date & supplier
        InBound::create([
            'id' => 'INB-TEST-REAL',
            'supplier_id' => $supB->id,
            'supplier_product_id' => $prodLed->id,
            'qty_received' => 5,
            'hpp' => 100000,
            'invoice_number' => 'SJ-LED-01',
            'received_date' => '2026-11-20',
            'status' => 'stored',
            'notes' => 'Pengiriman langsung',
        ]);

        // 2b. Synthetic Auto Reconcile InBound (MUST BE EXCLUDED!)
        InBound::create([
            'id' => 'INB-TEST-AUTO',
            'supplier_id' => $supB->id,
            'supplier_product_id' => $prodLed->id,
            'qty_received' => 999,
            'hpp' => 100000,
            'received_date' => '2026-12-07',
            'status' => 'stored',
            'notes' => 'Saldo Awal Stok (Auto Reconcile)',
        ]);

        // 3. Manual SupplierPurchaseHistory entry
        SupplierPurchaseHistory::create([
            'supplier_id' => $supA->id,
            'purchase_date' => '2026-11-10',
            'invoice_number' => 'MAN-001',
            'item_name' => 'KABEL NYM 2X1.5',
            'quantity' => 3,
            'unit_price' => 50000,
            'total_amount' => 150000,
            'status' => 'received',
        ]);

        // Unfiltered: must show all 3 real records and NOT the synthetic Auto Reconcile inbound
        $allRes = $this->get(route('suppliers.purchases'));
        $allRes->assertOk();
        $allRes->assertSee('P-26/12/0099');
        $allRes->assertSee('MCB 1 P 20A CHINT');
        $allRes->assertSee('SJ-LED-01');
        $allRes->assertSee('LED PANEL 18W PHILIPS');
        $allRes->assertSee('MAN-001');
        $allRes->assertSee('KABEL NYM 2X1.5');
        $allRes->assertDontSee('INB-TEST-AUTO');

        // Filter 1: Periode (2026-12-01 s/d 2026-12-31) -> only PO P-26/12/0099
        $periodRes = $this->get(route('suppliers.purchases', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]));
        $periodRes->assertOk();
        $periodRes->assertSee('P-26/12/0099');
        $periodRes->assertDontSee('SJ-LED-01');
        $periodRes->assertDontSee('MAN-001');

        // Filter 2: Nama Barang / SKU ('LED PANEL') -> only LED PANEL 18W PHILIPS
        $itemRes = $this->get(route('suppliers.purchases', [
            'item_name' => 'LED PANEL',
        ]));
        $itemRes->assertOk();
        $itemRes->assertSee('LED PANEL 18W PHILIPS');
        $itemRes->assertDontSee('P-26/12/0099');
        $itemRes->assertDontSee('MAN-001');

        // Filter 3: Nama Supplier ($supA) -> PO + manual of $supA, NOT $supB
        $supRes = $this->get(route('suppliers.purchases', [
            'supplier_id' => $supA->id,
        ]));
        $supRes->assertOk();
        $supRes->assertSee('P-26/12/0099');
        $supRes->assertSee('MAN-001');
        $supRes->assertDontSee('SJ-LED-01');

        // Combined Filter: Periode + Nama Barang + Supplier
        $comboRes = $this->get(route('suppliers.purchases', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'item_name' => 'SKU-MCB-20A',
            'supplier_id' => $supA->id,
        ]));
        $comboRes->assertOk();
        $comboRes->assertSee('P-26/12/0099');
        $comboRes->assertSee('Rp 50.336');
        $comboRes->assertDontSee('SJ-LED-01');
        $comboRes->assertDontSee('MAN-001');

        // Supplier detail page also reflects PO purchase history
        $showRes = $this->get(route('suppliers.show', $supA));
        $showRes->assertOk();
        $showRes->assertSee('P-26/12/0099');
        $showRes->assertSee('MCB 1 P 20A CHINT');
    }
}
