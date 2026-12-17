<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\SupplierPoPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceApBatchPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_ap_page_renders_batch_payment_controls_only_for_authorized_users(): void
    {
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE]);
        $sales = User::factory()->create(['role' => User::ROLE_SALES]);
        $supplier = Supplier::create(['name' => 'JAYA SENTOSA AKS', 'status' => 'active']);

        SupplierPO::create([
            'id' => 'SPO-APBATCH-UI1',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0095',
            'reference_number' => '6.12.16.008',
            'order_date' => '2026-12-16',
            'subtotal' => 190000,
            'total_amount' => 190000,
            'paid_amount' => 0,
            'outstanding_amount' => 190000,
            'payment_status' => 'unpaid',
            'status' => 'pending',
        ]);

        $this->actingAs($finance)
            ->get(route('finance.ap'))
            ->assertOk()
            ->assertSee('Bayar Tagihan Sekaligus')
            ->assertSee('id="apBatchPaymentModal"', false)
            ->assertSee('class="form-check-input ap-po-checkbox"', false);

        $this->actingAs($sales)
            ->get(route('finance.ap'))
            ->assertOk()
            ->assertDontSee('id="apBatchPaymentModal"', false)
            ->assertDontSee('ap-po-checkbox', false);
    }

    public function test_finance_or_super_admin_can_pay_multiple_supplier_pos_in_one_batch(): void
    {
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE]);
        $supplier = Supplier::create(['name' => 'JAYA SENTOSA AKS', 'status' => 'active']);

        $po1 = SupplierPO::create([
            'id' => 'SPO-BATCH-001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0095',
            'reference_number' => '6.12.16.008',
            'order_date' => '2026-12-16',
            'subtotal' => 190000,
            'total_amount' => 190000,
            'paid_amount' => 0,
            'outstanding_amount' => 190000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $po2 = SupplierPO::create([
            'id' => 'SPO-BATCH-002',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0096',
            'reference_number' => '6.12.14.009',
            'order_date' => '2026-12-14',
            'subtotal' => 340000,
            'total_amount' => 340000,
            'paid_amount' => 40000,
            'outstanding_amount' => 300000,
            'payment_status' => 'partial',
            'status' => 'received',
        ]);

        $response = $this->actingAs($finance)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$po1->id, $po2->id],
            'payment_date' => '2026-12-17',
            'payment_method' => 'transfer_bank',
            'bank_name' => 'BCA SJB',
            'reference_number' => 'TRF-JAYA-530',
            'notes' => 'Pelunasan gabung 2 PO Jaya Sentosa',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $po1->refresh();
        $po2->refresh();

        $this->assertSame('paid', $po1->payment_status);
        $this->assertEquals(190000.0, (float) $po1->paid_amount);
        $this->assertEquals(0.0, (float) $po1->outstanding_amount);

        $this->assertSame('paid', $po2->payment_status);
        $this->assertEquals(340000.0, (float) $po2->paid_amount);
        $this->assertEquals(0.0, (float) $po2->outstanding_amount);

        $pay1 = SupplierPoPayment::where('supplier_po_id', $po1->id)->firstOrFail();
        $pay2 = SupplierPoPayment::where('supplier_po_id', $po2->id)->firstOrFail();

        $this->assertEquals(190000.0, (float) $pay1->amount);
        $this->assertEquals(300000.0, (float) $pay2->amount);
        $this->assertNotSame($pay1->payment_number, $pay2->payment_number);
        $this->assertStringStartsWith('PAY-AP-', $pay1->payment_number);
        $this->assertStringStartsWith('PAY-AP-', $pay2->payment_number);
        $this->assertSame('TRF-JAYA-530', $pay1->reference_number);
        $this->assertSame('BCA SJB', $pay2->bank_name);
    }

    public function test_unauthorized_user_cannot_submit_ap_batch_payment(): void
    {
        $sales = User::factory()->create(['role' => User::ROLE_SALES]);
        $supplier = Supplier::create(['name' => 'PT Sup', 'status' => 'active']);
        $po = SupplierPO::create([
            'id' => 'SPO-BATCH-403',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0999',
            'order_date' => '2026-12-17',
            'subtotal' => 100000,
            'total_amount' => 100000,
            'paid_amount' => 0,
            'outstanding_amount' => 100000,
            'payment_status' => 'unpaid',
            'status' => 'pending',
        ]);

        $this->actingAs($sales)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$po->id],
            'payment_date' => '2026-12-17',
            'payment_method' => 'cash',
        ])->assertForbidden();
    }

    public function test_ap_batch_payment_rejects_cancelled_po_cleanly_without_partial_writes(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $supplier = Supplier::create(['name' => 'PT Cancel Sup', 'status' => 'active']);

        $activePo = SupplierPO::create([
            'id' => 'SPO-BATCH-ACT',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0801',
            'order_date' => '2026-12-17',
            'subtotal' => 100000,
            'total_amount' => 100000,
            'paid_amount' => 0,
            'outstanding_amount' => 100000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $cancelledPo = SupplierPO::create([
            'id' => 'SPO-BATCH-CAN',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0802',
            'order_date' => '2026-12-17',
            'subtotal' => 200000,
            'total_amount' => 200000,
            'paid_amount' => 0,
            'outstanding_amount' => 200000,
            'payment_status' => 'unpaid',
            'status' => 'cancelled',
        ]);

        $response = $this->actingAs($superAdmin)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$activePo->id, $cancelledPo->id],
            'payment_date' => '2026-12-17',
            'payment_method' => 'transfer_bank',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('error');

        $activePo->refresh();
        $this->assertSame('unpaid', $activePo->payment_status);
        $this->assertEquals(0, SupplierPoPayment::count());
    }

    public function test_ap_batch_payment_supports_partial_amount_and_writeoff_rounding(): void
    {
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE]);
        $supplier = Supplier::create(['name' => 'PT Jaya Sakti', 'status' => 'active']);

        // Scenario 1: Write-off rounding (total 530.000, actual TF 529.500, hapus selisih 500)
        $po1 = SupplierPO::create([
            'id' => 'SPO-WO-001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0911',
            'order_date' => '2026-12-14',
            'subtotal' => 190000,
            'total_amount' => 190000,
            'paid_amount' => 0,
            'outstanding_amount' => 190000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);
        $po2 = SupplierPO::create([
            'id' => 'SPO-WO-002',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0912',
            'order_date' => '2026-12-16',
            'subtotal' => 340000,
            'total_amount' => 340000,
            'paid_amount' => 0,
            'outstanding_amount' => 340000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $resp = $this->actingAs($finance)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$po1->id, $po2->id],
            'amount' => 529500,
            'rounding_type' => 'underpayment',
            'rounding_amount' => 500,
            'payment_date' => '2026-12-17',
            'payment_method' => 'transfer_bank',
            'bank_name' => 'BCA SJB',
            'reference_number' => 'TRF-WO-529500',
        ]);

        $resp->assertRedirect();
        $resp->assertSessionHas('status');

        $po1->refresh();
        $po2->refresh();
        $this->assertSame('paid', $po1->payment_status);
        $this->assertSame('paid', $po2->payment_status);
        $this->assertEquals(0.0, (float) $po1->outstanding_amount);
        $this->assertEquals(0.0, (float) $po2->outstanding_amount);

        $pay1 = SupplierPoPayment::where('supplier_po_id', $po1->id)->firstOrFail();
        $pay2 = SupplierPoPayment::where('supplier_po_id', $po2->id)->firstOrFail();
        $this->assertEquals(190000.0, (float) $pay1->amount);
        $this->assertEquals(339500.0, (float) $pay2->amount);
        $this->assertStringContainsString('Penghapusan Selisih', (string) $pay2->notes);

        // Scenario 2: Partial batch TF (total 300.000 across 2 POs, actual TF 200.000 without writeoff -> PO3 paid, PO4 partial 100k)
        $po3 = SupplierPO::create([
            'id' => 'SPO-PART-001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0913',
            'order_date' => '2026-12-14',
            'subtotal' => 150000,
            'total_amount' => 150000,
            'paid_amount' => 0,
            'outstanding_amount' => 150000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);
        $po4 = SupplierPO::create([
            'id' => 'SPO-PART-002',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0914',
            'order_date' => '2026-12-16',
            'subtotal' => 150000,
            'total_amount' => 150000,
            'paid_amount' => 0,
            'outstanding_amount' => 150000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $respPartial = $this->actingAs($finance)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$po3->id, $po4->id],
            'amount' => 200000,
            'rounding_type' => 'none',
            'rounding_amount' => 0,
            'payment_date' => '2026-12-17',
            'payment_method' => 'transfer_bank',
            'bank_name' => 'BCA SJB',
        ]);

        $respPartial->assertRedirect();
        $respPartial->assertSessionHas('status');

        $po3->refresh();
        $po4->refresh();
        $this->assertSame('paid', $po3->payment_status);
        $this->assertEquals(0.0, (float) $po3->outstanding_amount);
        $this->assertSame('partial', $po4->payment_status);
        $this->assertEquals(50000.0, (float) $po4->paid_amount);
        $this->assertEquals(100000.0, (float) $po4->outstanding_amount);
    }

    public function test_ap_batch_payment_rejects_excess_amount_without_overpayment_rounding(): void
    {
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE]);
        $supplier = Supplier::create(['name' => 'PT Over Limit', 'status' => 'active']);
        $po = SupplierPO::create([
            'id' => 'SPO-OVR-001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0915',
            'order_date' => '2026-12-16',
            'subtotal' => 100000,
            'total_amount' => 100000,
            'paid_amount' => 0,
            'outstanding_amount' => 100000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        $resp = $this->actingAs($finance)->post(route('finance.ap.payment.batch'), [
            'supplier_po_ids' => [$po->id],
            'amount' => 150000,
            'rounding_type' => 'none',
            'rounding_amount' => 0,
            'payment_date' => '2026-12-17',
            'payment_method' => 'transfer_bank',
        ]);

        $resp->assertRedirect();
        $resp->assertSessionHas('error');
        $this->assertSame('unpaid', $po->fresh()->payment_status);
    }
}
