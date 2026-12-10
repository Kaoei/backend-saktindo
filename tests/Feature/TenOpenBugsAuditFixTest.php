<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Master_customer;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Supplier;
use App\Models\SupplierPO;
use App\Models\User;
use App\Models\WarehouseTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenOpenBugsAuditFixTest extends TestCase
{
    use RefreshDatabase;

    public function test_checklist_print_uses_kode_rak_and_combined_qty_unit(): void
    {
        $sales = User::factory()->create(['name' => 'Rina Sales', 'role' => User::ROLE_SUPER_ADMIN]);
        $so = SalesOrder::create([
            'created_by' => $sales->id,
            'customer_name' => 'PT Uji Cetak',
            'customer_po_number' => 'PO-PRT-001',
            'order_date' => '2026-12-10',
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
        ]);

        SalesOrderItem::create([
            'sales_order_id' => $so->id,
            'product_code' => 'SP-001',
            'product_name' => 'INDS605 ROUND IB 12W',
            'rack_id' => 'L3 R0-1',
            'unit' => 'Pack',
            'quantity' => 2,
            'unit_price' => 50000,
            'line_total' => 100000,
        ]);

        $task = WarehouseTask::create([
            'id' => WarehouseTask::generateId(),
            'sales_order_id' => $so->id,
            'invoice_id' => 'INV-PRT-001',
            'status' => 'waiting',
        ]);

        $task->load(['salesOrder.items', 'salesOrder.creator']);
        $html = view('warehouse-task.print', ['warehouseTask' => $task])->render();

        $this->assertStringContainsString('Kode Rak', $html);
        $this->assertStringContainsString('L3 R0-1', $html);
        $this->assertStringContainsString('2,00 Pack', $html);
        $this->assertStringNotContainsString('<th>Unit</th>', $html);
    }

    public function test_ap_payment_supports_additional_discount_before_settlement(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $supplier = Supplier::create(['id' => 'SUP-000001', 'name' => 'PT Diskon Supplier']);
        $po = SupplierPO::create([
            'id' => SupplierPO::generateId(),
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0101',
            'order_date' => '2026-12-10',
            'subtotal' => 500000,
            'additional_discount' => 0,
            'tax_type' => 'non_pajak',
            'tax_amount' => 0,
            'total_amount' => 500000,
            'paid_amount' => 0,
            'outstanding_amount' => 500000,
            'payment_status' => 'unpaid',
            'status' => 'received',
        ]);

        // Pay 450,000 with 50,000 additional supplier discount -> fully paid
        $this->actingAs($superAdmin)->post(route('finance.payment.store'), [
            'type' => 'ap',
            'id' => $po->id,
            'additional_discount' => 50000,
            'amount' => 450000,
            'payment_date' => '2026-12-10',
            'payment_method' => 'transfer',
            'bank_name' => 'BCA SJB',
        ])->assertRedirect();

        $po->refresh();
        $this->assertEquals(50000.0, (float) $po->additional_discount);
        $this->assertEquals(450000.0, (float) $po->total_amount);
        $this->assertEquals(450000.0, (float) $po->paid_amount);
        $this->assertEquals(0.0, (float) $po->outstanding_amount);
        $this->assertEquals('paid', $po->payment_status);
    }

    public function test_finance_report_displays_specific_bank_and_toggles_payment_check(): void
    {
        $superAdmin = User::factory()->create(['name' => 'Boss Admin', 'role' => User::ROLE_SUPER_ADMIN]);
        $gudang = User::factory()->create(['role' => User::ROLE_GUDANG]);

        $so = SalesOrder::create([
            'customer_name' => 'US ELEKTRIK',
            'customer_po_number' => 'PO-BANK-001',
            'order_date' => '2026-12-10',
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
        ]);

        $invoice = Invoice::create([
            'sales_order_id' => $so->id,
            'invoice_number' => 'C-2026-12-0099',
            'invoice_type' => 'normal',
            'tax_type' => 'sjb_non_pajak',
            'invoice_date' => '2026-12-10',
            'status' => 'paid',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
            'paid_amount' => 100000,
            'outstanding_amount' => 0,
        ]);

        $payment = InvoicePayment::create([
            'invoice_id' => $invoice->id,
            'payment_number' => 'PAY-BANK-001',
            'payment_date' => '2026-12-10',
            'method' => 'transfer_bank',
            'receiving_account' => 'sjb',
            'bank_name' => 'BCA SJB',
            'amount' => 100000,
        ]);

        $this->actingAs($superAdmin)
            ->get(route('finance.report'))
            ->assertOk()
            ->assertSee('BCA SJB')
            ->assertSee(route('finance.payments.toggle-check', $payment->id), false);

        // Toggle check ON
        $this->actingAs($superAdmin)
            ->patch(route('finance.payments.toggle-check', $payment->id))
            ->assertRedirect();

        $payment->refresh();
        $this->assertTrue((bool) $payment->is_checked);
        $this->assertEquals('Boss Admin', $payment->checked_by);

        // Gudang cannot toggle check
        $this->actingAs($gudang)
            ->patch(route('finance.payments.toggle-check', $payment->id))
            ->assertForbidden();
    }

    public function test_supplier_po_single_and_bulk_delete_and_warehouse_task_filter(): void
    {
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $sales = User::factory()->create(['role' => User::ROLE_SALES]);
        $supplier = Supplier::create(['id' => 'SUP-000002', 'name' => 'PT Delete Test']);

        $po1 = SupplierPO::create([
            'id' => 'SPO-000001',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0201',
            'order_date' => '2026-12-10',
            'subtotal' => 100000,
            'total_amount' => 100000,
            'paid_amount' => 0,
            'outstanding_amount' => 100000,
            'payment_status' => 'unpaid',
            'status' => 'pending',
        ]);

        $po2 = SupplierPO::create([
            'id' => 'SPO-000002',
            'supplier_id' => $supplier->id,
            'po_number' => 'P-26/12/0202',
            'order_date' => '2026-12-10',
            'subtotal' => 200000,
            'total_amount' => 200000,
            'paid_amount' => 0,
            'outstanding_amount' => 200000,
            'payment_status' => 'unpaid',
            'status' => 'pending',
        ]);

        // Sales cannot delete Supplier PO
        $this->actingAs($sales)->delete(route('supplier-po.destroy', $po1->id))->assertForbidden();
        $this->actingAs($sales)->post(route('supplier-po.bulk-delete'), ['po_ids' => [$po1->id]])->assertForbidden();

        // Super Admin bulk deletes both
        $this->actingAs($superAdmin)
            ->post(route('supplier-po.bulk-delete'), ['po_ids' => [$po1->id, $po2->id]])
            ->assertRedirect(route('supplier-po.index'));

        $this->assertNull(SupplierPO::find($po1->id));
        $this->assertNull(SupplierPO::find($po2->id));

        // Warehouse Task filter by status
        WarehouseTask::create(['id' => 'WTASK-000001', 'sales_order_id' => 'SO-1', 'invoice_id' => 'INV-1', 'status' => 'waiting', 'toko' => 'js']);
        WarehouseTask::create(['id' => 'WTASK-000002', 'sales_order_id' => 'SO-2', 'invoice_id' => 'INV-2', 'status' => 'completed', 'toko' => 'sjb']);

        $this->actingAs($superAdmin)
            ->get(route('warehouse-task.index', ['status' => 'completed']))
            ->assertOk()
            ->assertSee('WTASK-000002')
            ->assertDontSee('WTASK-000001');
    }

    public function test_customer_credit_block_uses_limit_and_due_date_not_invoice_count_and_finance_cannot_edit_so(): void
    {
        $sales = User::factory()->create(['name' => 'Andi Sales', 'role' => User::ROLE_SALES]);
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE]);

        $customer = Master_customer::create([
            'nama_customer' => 'CARD4SALE',
            'termin' => '30 Hari',
            'limit_piutang' => 20000000,
        ]);

        // 4 unpaid invoices all within 30 days & total 4,000,000 (< 20,000,000) -> NOT blocked!
        for ($i = 1; $i <= 4; $i++) {
            $so = SalesOrder::create([
                'customer_id' => $customer->id,
                'customer_name' => $customer->nama_customer,
                'customer_po_number' => "PO-C4S-00{$i}",
                'order_date' => now()->subDays(5)->toDateString(),
                'sales_type' => 'js',
                'order_status' => 'invoiced',
                'subtotal' => 1000000,
                'tax_amount' => 0,
                'grand_total' => 1000000,
            ]);
            Invoice::create([
                'sales_order_id' => $so->id,
                'invoice_number' => "J-2026-12-090{$i}",
                'invoice_type' => 'normal',
                'tax_type' => 'js',
                'invoice_date' => now()->subDays(5)->toDateString(),
                'due_date' => now()->addDays(25)->toDateString(),
                'status' => 'outstanding',
                'subtotal' => 1000000,
                'tax_amount' => 0,
                'grand_total' => 1000000,
                'paid_amount' => 0,
                'outstanding_amount' => 1000000,
            ]);
        }

        // Under limit & not overdue -> null (ALLOWED)
        $this->assertNull($customer->getCreditBlockReason(500000));

        // Exceeds limit (4jt + 17jt > 20jt) -> BLOCKED
        $this->assertNotNull($customer->getCreditBlockReason(17000000));

        // Finance cannot edit even a draft Sales Order
        $draftSo = SalesOrder::create([
            'created_by' => $sales->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-DRAFT-FIN-01',
            'order_date' => now()->toDateString(),
            'sales_type' => 'js',
            'order_status' => 'draft',
            'subtotal' => 100000,
            'tax_amount' => 0,
            'grand_total' => 100000,
        ]);

        $this->actingAs($finance)->get(route('sales-finance.edit', $draftSo))->assertForbidden();

        // Readonly creator field visible on SO edit form for Super Admin & sidebar toggle exists
        $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
        $this->actingAs($superAdmin)
            ->get(route('sales-finance.edit', $draftSo))
            ->assertOk()
            ->assertSee('Dibuat Oleh (Admin / Sales)')
            ->assertSee('Andi Sales')
            ->assertSee('desktop-sidebar-toggle');
    }
}
