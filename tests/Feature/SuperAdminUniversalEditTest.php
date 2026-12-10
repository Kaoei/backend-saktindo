<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\InBound;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Master_customer;
use App\Models\OutBound;
use App\Models\Rak;
use App\Models\Retur;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\WarehouseTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminUniversalEditTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;
    private User $gudangUser;
    private User $financeUser;
    private Supplier $supplier;
    private SupplierProduct $product;
    private Rak $rak;
    private GudangProduct $gp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $this->gudangUser = User::factory()->create(['role' => User::ROLE_GUDANG]);
        $this->financeUser = User::factory()->create(['role' => User::ROLE_FINANCE]);

        $this->supplier = Supplier::create([
            'id' => 'SUP-000001',
            'name' => 'PT Supplier Test',
        ]);

        $this->product = SupplierProduct::create([
            'id' => 'SP-000001',
            'supplier_id' => $this->supplier->id,
            'item_name' => 'MCB 16A 1P',
            'sku' => 'MCB-16A-1P',
            'last_purchase_price' => 40000,
            'unit' => 'pcs',
        ]);

        $this->rak = Rak::create([
            'rak_kode' => 'R-01',
            'location' => 'Lantai 1',
            'gudang' => 'js',
        ]);

        $this->gp = GudangProduct::create([
            'id' => 'GP-000001',
            'supplier_product_id' => $this->product->id,
            'rack_id' => $this->rak->rak_kode,
            'qty' => 20,
            'gudang_type' => 'js',
        ]);
    }

    public function test_outbound_edit_is_super_admin_only_and_syncs_stock(): void
    {
        $task = WarehouseTask::create([
            'id' => WarehouseTask::generateId(),
            'sales_order_id' => 'SO-TEST-001',
            'invoice_id' => 'INV-TEST-001',
            'status' => 'completed',
        ]);

        $outbound = OutBound::create([
            'id' => OutBound::generateId(),
            'warehouse_task_id' => $task->id,
            'gudang_product_id' => $this->gp->id,
            'qty' => 5,
            'outbound_date' => '2026-12-10',
            'delivery_type' => 'full',
            'status' => 'completed',
            'note' => 'Awal',
        ]);

        // Super Admin sees Edit button and can update
        $this->actingAs($this->superAdmin)
            ->get(route('outbound.index'))
            ->assertOk()
            ->assertSee('btn-edit-outbound');

        $this->actingAs($this->superAdmin)
            ->put(route('outbound.update', $outbound->id), [
                'outbound_date' => '2026-12-11',
                'qty' => 8,
                'delivery_type' => 'partial',
                'status' => 'completed',
                'note' => 'Direvisi Super Admin',
            ])
            ->assertRedirect(route('outbound.index'));

        $outbound->refresh();
        $this->gp->refresh();
        $this->assertEquals(8, (int) $outbound->qty);
        $this->assertEquals('partial', $outbound->delivery_type);
        $this->assertEquals('Direvisi Super Admin', $outbound->note);
        // Stock reduced by diff (8 - 5 = 3): 20 -> 17
        $this->assertEquals(17, (int) $this->gp->qty);

        // Gudang user does NOT see Edit button and gets 403 on PUT
        $this->actingAs($this->gudangUser)
            ->get(route('outbound.index'))
            ->assertOk()
            ->assertDontSee('btn-edit-outbound');

        $this->actingAs($this->gudangUser)
            ->put(route('outbound.update', $outbound->id), [
                'outbound_date' => '2026-12-11',
                'qty' => 1,
                'delivery_type' => 'full',
                'status' => 'completed',
            ])
            ->assertForbidden();
    }

    public function test_retur_edit_is_super_admin_only(): void
    {
        $customer = Master_customer::create(['nama_customer' => 'CV Retur Test']);
        $so = SalesOrder::create([
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-RET-001',
            'order_date' => '2026-12-10',
            'sales_type' => 'js',
            'order_status' => 'draft',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
        ]);

        $retur = Retur::create([
            'id' => 'RET-000001',
            'sales_order_id' => $so->id,
            'return_date' => '2026-12-10',
            'status' => 'pending',
            'notes' => 'Rusak',
        ]);

        // Super Admin sees Edit button and can update
        $this->actingAs($this->superAdmin)
            ->get(route('returs.index'))
            ->assertOk()
            ->assertSee('btn-edit-retur');

        $this->actingAs($this->superAdmin)
            ->put(route('returs.update', $retur->id), [
                'return_date' => '2026-12-10',
                'received_date' => '2026-12-11',
                'status' => 'received',
                'notes' => 'Sudah diterima kembali',
            ])
            ->assertRedirect();

        $retur->refresh();
        $this->assertEquals('received', $retur->status);
        $this->assertEquals('Sudah diterima kembali', $retur->notes);

        // Non-Super Admin does NOT see Edit button and gets 403 on PUT
        $this->actingAs($this->financeUser)
            ->get(route('returs.index'))
            ->assertOk()
            ->assertDontSee('btn-edit-retur');

        $this->actingAs($this->financeUser)
            ->put(route('returs.update', $retur->id), [
                'status' => 'cancelled',
            ])
            ->assertForbidden();
    }

    public function test_finance_ar_and_payment_edit_is_super_admin_only(): void
    {
        $customer = Master_customer::create(['nama_customer' => 'PT Customer AR']);
        $so = SalesOrder::create([
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-AR-001',
            'order_date' => '2026-12-10',
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'subtotal' => 200000,
            'tax_amount' => 0,
            'grand_total' => 200000,
        ]);

        $invoice = Invoice::create([
            'sales_order_id' => $so->id,
            'invoice_number' => 'JS-26120001',
            'invoice_type' => 'normal',
            'tax_type' => 'js',
            'invoice_date' => '2026-12-10',
            'due_date' => '2027-01-09',
            'status' => 'outstanding',
            'subtotal' => 200000,
            'tax_amount' => 0,
            'grand_total' => 200000,
            'paid_amount' => 50000,
            'outstanding_amount' => 150000,
        ]);

        $payment = InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'payment_number' => 'PAY-AR-001',
            'payment_date' => '2026-12-10',
            'method' => 'cash',
            'receiving_account' => 'js',
            'amount' => 50000,
        ]);

        // Super Admin sees Edit buttons on AR index and showPiutang
        $this->actingAs($this->superAdmin)
            ->get(route('finance.ar'))
            ->assertOk()
            ->assertSee('btn-edit-ar');

        $this->actingAs($this->superAdmin)
            ->get(route('finance.showPiutang', $invoice->id))
            ->assertOk()
            ->assertSee('btn-open-edit-ar-detail')
            ->assertSee('btn-edit-ar-payment');

        // Super Admin updates AR grand_total
        $this->actingAs($this->superAdmin)
            ->from(route('finance.ar'))
            ->put(route('finance.ar.update', $invoice->id), [
                'invoice_date' => '2026-12-10',
                'due_date' => '2027-01-15',
                'faktur_number' => 'FP-001',
                'grand_total' => 250000,
                'notes' => 'Koreksi nominal',
            ])
            ->assertRedirect(route('finance.ar'))
            ->assertSessionHas('status');

        $invoice->refresh();
        $this->assertEquals(250000.0, (float) $invoice->grand_total);
        $this->assertEquals(200000.0, (float) $invoice->outstanding_amount);

        // Super Admin updates AR payment to full amount -> status paid
        $this->actingAs($this->superAdmin)
            ->from(route('finance.showPiutang', $invoice->id))
            ->put(route('finance.ar.payments.update', [$invoice->id, $payment->id]), [
                'amount' => 250000,
                'payment_date' => '2026-12-10',
                'method' => 'cash',
                'receiving_account' => 'js',
                'reference_number' => 'KW-001',
            ])
            ->assertRedirect(route('finance.showPiutang', $invoice->id))
            ->assertSessionHas('status');

        $invoice->refresh();
        $this->assertEquals(250000.0, (float) $invoice->paid_amount);
        $this->assertEquals(0.0, (float) $invoice->outstanding_amount);
        $this->assertEquals('paid', $invoice->status);

        // Finance user does NOT see Edit buttons and gets 403 on PUT
        $this->actingAs($this->financeUser)
            ->get(route('finance.ar'))
            ->assertOk()
            ->assertDontSee('btn-edit-ar');

        $this->actingAs($this->financeUser)
            ->get(route('finance.showPiutang', $invoice->id))
            ->assertOk()
            ->assertDontSee('btn-open-edit-ar-detail')
            ->assertDontSee('btn-edit-ar-payment');

        $this->actingAs($this->financeUser)
            ->put(route('finance.ar.update', $invoice->id), [
                'invoice_date' => '2026-12-10',
                'grand_total' => 100000,
            ])
            ->assertForbidden();

        $this->actingAs($this->financeUser)
            ->put(route('finance.ar.payments.update', [$invoice->id, $payment->id]), [
                'amount' => 100000,
                'payment_date' => '2026-12-10',
                'method' => 'cash',
                'receiving_account' => 'js',
            ])
            ->assertForbidden();
    }

    public function test_stored_inbound_edit_is_super_admin_only(): void
    {
        $inbound = InBound::create([
            'id' => InBound::generateId(),
            'supplier_id' => $this->supplier->id,
            'supplier_product_id' => $this->product->id,
            'qty_received' => 10,
            'qty_damaged' => 0,
            'qty_missing' => 0,
            'hpp' => 40000,
            'invoice_number' => 'INV-STORED-001',
            'received_date' => '2026-12-10',
            'status' => 'stored',
        ]);

        // Super Admin sees Edit link on stored inbound and can access edit form
        $this->actingAs($this->superAdmin)
            ->get(route('inbound.index'))
            ->assertOk()
            ->assertSee(route('inbound.edit', $inbound->id), false);

        $this->actingAs($this->superAdmin)
            ->get(route('inbound.edit', $inbound->id))
            ->assertOk();

        // Gudang user does NOT see Edit link on stored inbound and gets 403
        $this->actingAs($this->gudangUser)
            ->get(route('inbound.index'))
            ->assertOk()
            ->assertDontSee(route('inbound.edit', $inbound->id), false);

        $this->actingAs($this->gudangUser)
            ->get(route('inbound.edit', $inbound->id))
            ->assertForbidden();
    }
}
