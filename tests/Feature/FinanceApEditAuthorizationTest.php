<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierPoPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceApEditAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->supplier = Supplier::create([
            'id' => 'SUP-000001',
            'name' => 'PT. Indo Listrik Nusantara',
            'payment_due_days' => 30,
        ]);
    }

    private function createPoWithPayment(float $total = 200000, float $paid = 50000): array
    {
        $poId = SupplierPO::generateId();
        $seq = substr($poId, -4);

        $po = SupplierPO::create([
            'id' => $poId,
            'supplier_id' => $this->supplier->id,
            'po_number' => 'P-26/12/' . $seq,
            'reference_number' => 'INDO/26-12-' . $seq,
            'order_date' => '2026-12-07',
            'due_date' => '2027-01-06',
            'subtotal' => $total,
            'additional_discount' => 0,
            'tax_type' => 'non_pajak',
            'tax_amount' => 0,
            'total_amount' => $total,
            'paid_amount' => $paid,
            'outstanding_amount' => max(0, $total - $paid),
            'payment_status' => $paid >= $total ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
            'status' => 'received',
            'notes' => 'Initial AP note',
        ]);

        $payment = null;
        if ($paid > 0) {
            $payment = SupplierPoPayment::create([
                'supplier_po_id' => $po->id,
                'payment_number' => 'PAY-AP-' . $seq,
                'payment_date' => '2026-12-08',
                'amount' => $paid,
                'payment_method' => 'transfer',
                'bank_name' => 'BCA SJB',
                'reference_number' => 'TRF-001',
                'notes' => 'DP',
            ]);
        }

        return [$po, $payment];
    }

    public function test_super_admin_can_see_edit_buttons_and_update_ap_and_payment(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        [$po, $payment] = $this->createPoWithPayment(200000, 50000);

        // AP index shows Edit button and modal
        $this->actingAs($superAdmin)
            ->get(route('finance.ap'))
            ->assertOk()
            ->assertSee('btn-edit-ap')
            ->assertSee(route('finance.ap.update', $po->id), false);

        // AP detail shows Edit Hutang and Edit Payment buttons
        $this->actingAs($superAdmin)
            ->get(route('finance.ap.show', $po->id))
            ->assertOk()
            ->assertSee('btn-open-edit-ap-modal')
            ->assertSee('btn-edit-ap-payment')
            ->assertSee(route('finance.ap.payments.update', [$po->id, $payment->id]), false);

        // Update AP total & metadata
        $this->actingAs($superAdmin)
            ->from(route('finance.ap'))
            ->put(route('finance.ap.update', $po->id), [
                'reference_number' => 'INDO/REVISED-001',
                'order_date' => '2026-12-09',
                'due_date' => '2027-01-15',
                'total_amount' => 250000,
                'notes' => 'Updated by Super Admin',
            ])
            ->assertRedirect(route('finance.ap'))
            ->assertSessionHas('status');

        $po->refresh();
        $this->assertEquals('INDO/REVISED-001', $po->reference_number);
        $this->assertEquals(250000.0, (float) $po->total_amount);
        $this->assertEquals(200000.0, (float) $po->outstanding_amount);
        $this->assertEquals('partial', $po->payment_status);

        // Reject total_amount lower than already paid amount
        $this->actingAs($superAdmin)
            ->from(route('finance.ap'))
            ->put(route('finance.ap.update', $po->id), [
                'reference_number' => 'INDO/REVISED-001',
                'order_date' => '2026-12-09',
                'due_date' => '2027-01-15',
                'total_amount' => 40000,
            ])
            ->assertRedirect(route('finance.ap'))
            ->assertSessionHas('error');

        $po->refresh();
        $this->assertEquals(250000.0, (float) $po->total_amount);

        // Update AP payment record to full amount -> status becomes paid
        $this->actingAs($superAdmin)
            ->from(route('finance.ap.show', $po->id))
            ->put(route('finance.ap.payments.update', [$po->id, $payment->id]), [
                'amount' => 250000,
                'payment_date' => '2026-12-09',
                'payment_method' => 'transfer',
                'bank_name' => 'Mandiri SJB',
                'reference_number' => 'TRF-LUNAS-001',
                'notes' => 'Pelunasan penuh',
            ])
            ->assertRedirect(route('finance.ap.show', $po->id))
            ->assertSessionHas('status');

        $po->refresh();
        $payment->refresh();
        $this->assertEquals(250000.0, (float) $payment->amount);
        $this->assertEquals('Mandiri SJB', $payment->bank_name);
        $this->assertEquals(250000.0, (float) $po->paid_amount);
        $this->assertEquals(0.0, (float) $po->outstanding_amount);
        $this->assertEquals('paid', $po->payment_status);

        // Reject payment overpayment
        $this->actingAs($superAdmin)
            ->from(route('finance.ap.show', $po->id))
            ->put(route('finance.ap.payments.update', [$po->id, $payment->id]), [
                'amount' => 300000,
                'payment_date' => '2026-12-09',
                'payment_method' => 'transfer',
            ])
            ->assertRedirect(route('finance.ap.show', $po->id))
            ->assertSessionHas('error');
    }

    public function test_non_super_admin_roles_cannot_see_edit_buttons_or_update_ap(): void
    {
        $blockedRoles = [
            User::ROLE_FINANCE,
            User::ROLE_SALES,
            User::ROLE_GUDANG,
            User::ROLE_ADMIN,
            User::ROLE_TEKNISI,
        ];

        [$po, $payment] = $this->createPoWithPayment(200000, 50000);

        foreach ($blockedRoles as $role) {
            $user = User::factory()->create(['role' => $role]);

            // Edit button & modal must NOT be rendered on AP index
            $this->actingAs($user)
                ->get(route('finance.ap'))
                ->assertOk()
                ->assertDontSee('btn-edit-ap')
                ->assertDontSee('editApModal');

            // Edit buttons & modals must NOT be rendered on AP show
            $this->actingAs($user)
                ->get(route('finance.ap.show', $po->id))
                ->assertOk()
                ->assertDontSee('btn-open-edit-ap-modal')
                ->assertDontSee('btn-edit-ap-payment');

            // Direct PUT /finance/ap/{id} must return 403
            $this->actingAs($user)
                ->put(route('finance.ap.update', $po->id), [
                    'reference_number' => 'HACKED',
                    'order_date' => '2026-12-09',
                    'total_amount' => 100000,
                ])
                ->assertForbidden();

            // Direct PUT /finance/ap/{id}/payments/{paymentId} must return 403
            $this->actingAs($user)
                ->put(route('finance.ap.payments.update', [$po->id, $payment->id]), [
                    'amount' => 100000,
                    'payment_date' => '2026-12-09',
                    'payment_method' => 'cash',
                ])
                ->assertForbidden();
        }
    }
}
