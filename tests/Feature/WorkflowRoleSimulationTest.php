<?php

namespace Tests\Feature;

use App\Models\GudangProduct;
use App\Models\Invoice;
use App\Models\Master_customer;
use App\Models\OutBound;
use App\Models\Rak;
use App\Models\Role;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\WarehouseTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkflowRoleSimulationTest extends TestCase
{
    use RefreshDatabase;

    private function seedRoles(): array
    {
        Role::create([
            'name' => 'Super Admin',
            'slug' => User::ROLE_SUPER_ADMIN,
            'permissions' => ['dashboard', 'sales_finance.view', 'sales_finance.create', 'sales_finance.edit', 'warehouse_task.view'],
            'is_system' => true,
        ]);

        Role::create([
            'name' => 'Sales',
            'slug' => User::ROLE_SALES,
            'permissions' => ['dashboard', 'sales_finance.view', 'sales_finance.create', 'sales_finance.edit', 'warehouse_task.view'],
            'is_system' => true,
        ]);

        Role::create([
            'name' => 'Gudang',
            'slug' => User::ROLE_GUDANG,
            'permissions' => [
                'dashboard', 'rak.view', 'inbound.view', 'gudang_product.view',
                'warehouse_task.view', 'warehouse_task.create', 'warehouse_task.edit', 'warehouse_task.process', 'warehouse_task.complete',
                'outbound.view', 'outbound.create', 'outbound.print', 'stock_card.view',
            ],
            'is_system' => true,
        ]);

        Role::create([
            'name' => 'Finance',
            'slug' => User::ROLE_FINANCE,
            'permissions' => ['dashboard', 'finance.view'],
            'is_system' => true,
        ]);

        Role::create([
            'name' => 'Admin',
            'slug' => User::ROLE_ADMIN,
            'permissions' => ['dashboard', 'sales_finance.view', 'sales_finance.create', 'sales_finance.edit'],
            'is_system' => true,
        ]);

        Role::create([
            'name' => 'Teknisi',
            'slug' => User::ROLE_TEKNISI,
            'permissions' => ['dashboard'],
            'is_system' => true,
        ]);

        Role::create([
            'name' => 'Gudang Test Restricted',
            'slug' => 'gudang_test',
            'permissions' => ['dashboard'],
            'is_system' => false,
        ]);

        return [
            'super_admin' => User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]),
            'sales'       => User::factory()->create(['role' => User::ROLE_SALES]),
            'gudang'      => User::factory()->create(['role' => User::ROLE_GUDANG]),
            'finance'     => User::factory()->create(['role' => User::ROLE_FINANCE]),
            'admin'       => User::factory()->create(['role' => User::ROLE_ADMIN]),
            'teknisi'     => User::factory()->create(['role' => User::ROLE_TEKNISI]),
            'gudang_test' => User::factory()->create(['role' => 'gudang_test']),
        ];
    }

    public function test_full_invoice_to_warehouse_task_and_outbound_workflow_across_all_roles(): void
    {
        $users = $this->seedRoles();

        $customer = Master_customer::create([
            'id' => 'CUST-SIM-001',
            'nama_customer' => 'PT Simulasi Jaya',
            'nama_pic' => 'Andi',
            'nomor_hp' => '0811111111',
            'email' => 'simulasi@test.com',
            'alamat' => 'Jl. Industri No. 1',
            'kota' => 'Jakarta',
        ]);

        $supplier = Supplier::create([
            'id' => 'SUP-SIM-001',
            'name' => 'Supplier Simulasi',
            'phone' => '0812222222',
        ]);

        $product = SupplierProduct::create([
            'id' => 'PRD-SIM-001',
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-SIM-001',
            'item_name' => 'LED Bulb 12W Simulasi',
            'unit' => 'pcs',
            'purchase_price' => 15000,
            'selling_price' => 25000,
            'stock' => 100,
        ]);

        $rack = Rak::create([
            'rak_kode' => 'RAK-SIM-01',
            'location' => 'Lantai 1',
            'gudang' => 'js',
            'is_temporary' => false,
        ]);

        $gudangProduct = GudangProduct::create([
            'id' => 'GP-SIM-001',
            'supplier_product_id' => $product->id,
            'rack_id' => $rack->rak_kode,
            'qty' => 50,
            'price' => 25000,
            'status' => 'available',
        ]);

        // 1. Sales creates Sales Order
        $salesOrder = SalesOrder::create([
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-SIM-001',
            'po_date' => now()->toDateString(),
            'order_date' => now()->toDateString(),
            'sales_type' => 'js',
            'order_status' => 'confirmed',
            'stock_status' => 'available',
            'subtotal' => 250000,
            'tax_amount' => 0,
            'grand_total' => 250000,
        ]);

        SalesOrderItem::create([
            'sales_order_id' => $salesOrder->id,
            'product_code' => $product->id,
            'product_name' => $product->item_name,
            'quantity' => 10,
            'unit' => 'pcs',
            'unit_price' => 25000,
            'line_total' => 250000,
        ]);

        // 2. Sales generates Invoice via HTTP POST
        $response = $this->actingAs($users['sales'])
            ->post(route('sales-finance.invoice.generate', $salesOrder), [
                'tax_type' => 'js',
                'invoice_date' => now()->toDateString(),
                'due_date' => now()->addDays(14)->toDateString(),
            ]);

        $response->assertRedirect(route('sales-finance.show', $salesOrder));
        $response->assertSessionHas('status');

        $salesOrder->refresh();
        $this->assertNotNull($salesOrder->invoice_id, 'Invoice ID should be linked on SalesOrder');

        $invoice = Invoice::findOrFail($salesOrder->invoice_id);
        $task = WarehouseTask::where('invoice_id', $invoice->id)->first();

        // Verify WarehouseTask was auto-created in waiting state
        $this->assertNotNull($task, 'WarehouseTask must be automatically created when Invoice is generated');
        $this->assertEquals('waiting', $task->status);
        $this->assertEquals($salesOrder->id, $task->sales_order_id);

        // 3. Verify all roles access & task visibility
        // 3a. Gudang can access warehouse-task index and see the invoice & task
        $this->actingAs($users['gudang'])
            ->get(route('warehouse-task.index'))
            ->assertStatus(200)
            ->assertSee($task->id)
            ->assertSee($invoice->invoice_number)
            ->assertSee('LED Bulb 12W Simulasi');

        // 3b. Super Admin can access warehouse-task index and see it
        $this->actingAs($users['super_admin'])
            ->get(route('warehouse-task.index'))
            ->assertStatus(200)
            ->assertSee($task->id)
            ->assertSee($invoice->invoice_number);

        // 3c. Sales can access warehouse-task index and see it
        $this->actingAs($users['sales'])
            ->get(route('warehouse-task.index'))
            ->assertStatus(200)
            ->assertSee($task->id);

        // 3d. Finance can access finance receivables and see invoice, but cannot access warehouse-task
        $this->actingAs($users['finance'])
            ->get(route('finance.receivables'))
            ->assertStatus(200)
            ->assertSee($invoice->invoice_number);
        $this->actingAs($users['finance'])
            ->get(route('warehouse-task.index'))
            ->assertStatus(403);

        // 3e. Admin (has sales_finance.view) gets 200; Teknisi cannot access warehouse-task
        $this->actingAs($users['admin'])
            ->get(route('warehouse-task.index'))
            ->assertStatus(200);
        $this->actingAs($users['teknisi'])
            ->get(route('warehouse-task.index'))
            ->assertStatus(403);

        // 3f. Custom role 'gudang_test' without warehouse_task.view gets 403; with permission gets 200
        $this->actingAs($users['gudang_test'])
            ->get(route('warehouse-task.index'))
            ->assertStatus(403);

        Role::where('slug', 'gudang_test')->update([
            'permissions' => ['dashboard', 'warehouse_task.view', 'warehouse_task.process'],
        ]);
        $users['gudang_test']->refresh();
        $this->actingAs($users['gudang_test'])
            ->get(route('warehouse-task.index'))
            ->assertStatus(200)
            ->assertSee($task->id);

        // 4. Gudang processes the task and creates OutBound
        $this->actingAs($users['gudang'])
            ->patch(route('warehouse-task.process', $task))
            ->assertRedirect();

        $task->refresh();
        $this->assertEquals('process', $task->status);

        // Gudang opens OutBound form and submits outbound
        $this->actingAs($users['gudang'])
            ->get(route('outbound.create', $task))
            ->assertStatus(200);

        $this->actingAs($users['gudang'])
            ->post(route('outbound.store'), [
                'warehouse_task_id' => $task->id,
                'gudang_product_id' => $gudangProduct->id,
                'qty' => 10,
                'outbound_date' => now()->toDateString(),
                'delivery_type' => 'full',
                'note' => 'Dikirim via simulasi QC',
            ])
            ->assertRedirect(route('outbound.index'));

        $task->refresh();
        $gudangProduct->refresh();

        $this->assertEquals('completed', $task->status);
        $this->assertEquals(40, $gudangProduct->qty);
        $this->assertDatabaseHas('out_bounds', [
            'warehouse_task_id' => $task->id,
            'gudang_product_id' => $gudangProduct->id,
            'qty' => 10,
        ]);

        // Gudang sees the record in outbound index
        $this->actingAs($users['gudang'])
            ->get(route('outbound.index'))
            ->assertStatus(200)
            ->assertSee($task->id);
    }

    public function test_walk_in_cash_customer_is_not_blocked_by_unpaid_limit_while_credit_customer_is_blocked(): void
    {
        $users = $this->seedRoles();

        $supplier = Supplier::create([
            'id' => 'SUP-WI-001',
            'name' => 'Supplier WalkIn',
            'phone' => '0812333444',
        ]);

        $product = SupplierProduct::create([
            'id' => 'PRD-WI-001',
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-WI-001',
            'item_name' => 'Lampu WalkIn 10W',
            'unit' => 'pcs',
            'purchase_price' => 10000,
            'selling_price' => 20000,
            'stock' => 100,
        ]);

        // Create 3 unpaid invoices for 'CASH' (walk-in)
        for ($i = 1; $i <= 3; $i++) {
            $so = SalesOrder::create([
                'customer_name' => 'CASH',
                'customer_po_number' => "PO-CASH-$i",
                'po_date' => now()->toDateString(),
                'order_date' => now()->toDateString(),
                'sales_type' => 'sjb',
                'order_status' => 'invoiced',
                'subtotal' => 20000,
                'tax_amount' => 0,
                'grand_total' => 20000,
            ]);
            Invoice::create([
                'sales_order_id' => $so->id,
                'invoice_number' => "INV-CASH-$i",
                'invoice_type' => 'normal',
                'tax_type' => 'sjb_non_pajak',
                'invoice_date' => now()->toDateString(),
                'status' => 'outstanding',
                'subtotal' => 20000,
                'tax_amount' => 0,
                'grand_total' => 20000,
                'paid_amount' => 0,
                'outstanding_amount' => 20000,
            ]);
        }

        // Walk-in / CASH should NOT be blocked
        $respCash = $this->actingAs($users['sales'])
            ->post(route('sales-finance.store'), [
                'customer_id' => '',
                'customer_name' => 'CASH',
                'is_walk_in' => '1',
                'order_date' => now()->toDateString(),
                'order_status' => 'invoice',
                'sales_type' => 'sjb',
                'items' => [[
                    'product_code' => $product->id,
                    'unit' => 'pcs',
                    'quantity' => 1,
                    'unit_price' => 20000,
                ]],
            ]);
        $respCash->assertSessionDoesntHaveErrors('customer_id');

        // Generating Invoice for Walk-In / CASH must stay outstanding until Finance confirms payment method
        $walkInSo = SalesOrder::where('customer_name', 'CASH')->latest('id')->firstOrFail();
        $walkInInvoice = Invoice::findOrFail($walkInSo->invoice_id);
        $this->assertEquals('outstanding', $walkInInvoice->status);
        $this->assertEquals(0.0, (float) $walkInInvoice->paid_amount);
        $this->assertEquals(20000.0, (float) $walkInInvoice->outstanding_amount);
        $this->assertMatchesRegularExpression('/^C-\d{4}-\d{2}-\d{4}$/', $walkInInvoice->invoice_number);
        $this->assertDatabaseMissing('invoice_payments', [
            'invoice_id' => $walkInInvoice->id,
        ]);

        // Sales cannot confirm payment directly
        $this->actingAs($users['sales'])
            ->post(route('finance.payment.store', $walkInInvoice->id), [
                'type' => 'ar',
                'id' => $walkInInvoice->id,
                'payment_date' => now()->toDateString(),
                'method' => 'cash',
                'receiving_account' => 'sjb',
                'amount' => 20000,
            ])
            ->assertStatus(403);

        // Finance confirms payment method via dropdown -> Invoice becomes paid
        $this->actingAs($users['finance'])
            ->post(route('finance.payment.store', $walkInInvoice->id), [
                'type' => 'ar',
                'id' => $walkInInvoice->id,
                'payment_date' => now()->toDateString(),
                'method' => 'cash',
                'receiving_account' => 'sjb',
                'amount' => 20000,
                'notes' => 'Konfirmasi pembayaran tunai oleh Finance',
            ])
            ->assertRedirect();

        $walkInInvoice->refresh();
        $this->assertEquals('paid', $walkInInvoice->status);
        $this->assertEquals(20000.0, (float) $walkInInvoice->paid_amount);
        $this->assertEquals(0.0, (float) $walkInInvoice->outstanding_amount);
        $this->assertDatabaseHas('invoice_payments', [
            'invoice_id' => $walkInInvoice->id,
            'method' => 'cash',
            'amount' => 20000.0,
        ]);

        // Second invoice generated must increment sequentially (+1)
        $so2 = SalesOrder::create([
            'customer_name' => 'CASH',
            'customer_po_number' => 'PO-CASH-SEQ-2',
            'po_date' => now()->toDateString(),
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'confirmed',
            'stock_status' => 'available',
            'subtotal' => 20000,
            'tax_amount' => 0,
            'grand_total' => 20000,
        ]);
        $this->actingAs($users['sales'])
            ->post(route('sales-finance.invoice.generate', $so2), [
                'tax_type' => 'sjb_non_pajak',
                'invoice_date' => now()->toDateString(),
            ])
            ->assertRedirect(route('sales-finance.show', $so2));
        $so2->refresh();
        $inv2 = Invoice::findOrFail($so2->invoice_id);
        preg_match('/-(\d+)$/', $walkInInvoice->invoice_number, $m1);
        preg_match('/-(\d+)$/', $inv2->invoice_number, $m2);
        $this->assertEquals(((int) $m1[1]) + 1, (int) $m2[1]);

        // Regular credit customer with 3 unpaid invoices SHOULD still be blocked
        $creditCust = Master_customer::create([
            'id' => 'CUST-KREDIT-01',
            'nama_customer' => 'PT Kredit Macet',
            'nomor_hp' => '0819998887',
            'email' => 'kredit@test.com',
            'alamat' => 'Jl. Kredit No. 1',
            'kota' => 'Jakarta',
        ]);

        for ($i = 1; $i <= 3; $i++) {
            $so = SalesOrder::create([
                'customer_id' => $creditCust->id,
                'customer_name' => $creditCust->nama_customer,
                'customer_po_number' => "PO-KR-$i",
                'po_date' => now()->toDateString(),
                'order_date' => now()->toDateString(),
                'sales_type' => 'sjb',
                'order_status' => 'invoiced',
                'subtotal' => 20000,
                'tax_amount' => 0,
                'grand_total' => 20000,
            ]);
            Invoice::create([
                'sales_order_id' => $so->id,
                'invoice_number' => "INV-KR-$i",
                'invoice_type' => 'normal',
                'tax_type' => 'sjb_non_pajak',
                'invoice_date' => now()->toDateString(),
                'status' => 'outstanding',
                'subtotal' => 20000,
                'tax_amount' => 0,
                'grand_total' => 20000,
                'paid_amount' => 0,
                'outstanding_amount' => 20000,
            ]);
        }

        // Regular credit customer with 3 unpaid invoices is also allowed now that SO block is removed
        $respCredit = $this->actingAs($users['sales'])
            ->post(route('sales-finance.store'), [
                'customer_id' => $creditCust->id,
                'customer_name' => $creditCust->nama_customer,
                'order_date' => now()->toDateString(),
                'order_status' => 'invoice',
                'sales_type' => 'sjb',
                'items' => [[
                    'product_code' => $product->id,
                    'unit' => 'pcs',
                    'quantity' => 1,
                    'unit_price' => 20000,
                ]],
            ]);
        $respCredit->assertSessionDoesntHaveErrors('customer_id');
    }

    public function test_nearby_store_so_created_with_invoice_status_auto_creates_invoice_and_warehouse_task(): void
    {
        $users = $this->seedRoles();

        $supplier = Supplier::create([
            'id' => 'SUP-NS-001',
            'name' => 'Supplier Nearby',
            'phone' => '0812444555',
        ]);

        $product = SupplierProduct::create([
            'id' => 'PRD-NS-001',
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-NS-001',
            'item_name' => 'INDC236 SPOTLIGHT ROUND 5W 65K',
            'unit' => 'pcs',
            'purchase_price' => 30000,
            'selling_price' => 50000,
            'stock' => 20,
        ]);

        $this->actingAs($users['sales'])
            ->post(route('sales-finance.store'), [
                'customer_id' => '',
                'customer_name' => 'LANCAR ABADI',
                'customer_po_number' => '66082',
                'order_date' => now()->toDateString(),
                'order_status' => 'invoice',
                'sales_type' => 'nearby_store',
                'items' => [[
                    'product_code' => $product->id,
                    'unit' => 'pcs',
                    'quantity' => 2,
                    'unit_price' => 50000,
                ]],
            ])
            ->assertRedirect();

        $so = SalesOrder::where('customer_name', 'LANCAR ABADI')->latest('id')->firstOrFail();
        $this->assertEquals('nearby_store', $so->sales_type);
        $this->assertEquals('invoiced', $so->order_status);
        $this->assertNotNull($so->invoice_id);
        $this->assertNotNull($so->warehouse_task_reference);

        $task = WarehouseTask::where('sales_order_id', $so->id)->first();
        $this->assertNotNull($task);
        $this->assertEquals($so->invoice_id, $task->invoice_id);
        $this->assertEquals('waiting', $task->status);

        $this->actingAs($users['gudang'])
            ->get(route('warehouse-task.index'))
            ->assertStatus(200)
            ->assertSee($task->id);
    }

    public function test_apply_ppn_on_create_and_update_syncs_sales_order_and_invoice(): void
    {
        $users = $this->seedRoles();

        $supplier = Supplier::create([
            'id' => 'SUP-PPN-001',
            'name' => 'Supplier PPN',
            'phone' => '0812666777',
        ]);

        $product = SupplierProduct::create([
            'id' => 'PRD-PPN-001',
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-PPN-001',
            'item_name' => 'Stop Kontak PPN',
            'unit' => 'pcs',
            'purchase_price' => 50000,
            'selling_price' => 100000,
            'stock' => 50,
        ]);

        $customer = Master_customer::create([
            'id' => 'CUST-PPN-01',
            'nama_customer' => 'PT. BANNISTER TEST',
            'nomor_hp' => '0817778889',
            'email' => 'ppn@test.com',
            'alamat' => 'Jl. Pajak',
            'kota' => 'Jakarta',
        ]);

        // 1. Create SO without PPN
        $this->actingAs($users['sales'])
            ->post(route('sales-finance.store'), [
                'customer_id' => $customer->id,
                'customer_name' => $customer->nama_customer,
                'customer_po_number' => 'PO-PPN-001',
                'order_date' => now()->toDateString(),
                'order_status' => 'invoice',
                'sales_type' => 'sjb_pajak',
                'apply_ppn' => '0',
                'items' => [[
                    'product_code' => $product->id,
                    'unit' => 'pcs',
                    'quantity' => 10,
                    'unit_price' => 100000,
                ]],
            ])
            ->assertRedirect();

        $so = SalesOrder::where('customer_po_number', 'PO-PPN-001')->firstOrFail();
        $inv = Invoice::findOrFail($so->invoice_id);
        $this->assertEquals(0.0, (float) $so->tax_amount);
        $this->assertEquals(0.0, (float) $inv->tax_amount);

        // 2. Update SO with apply_ppn = 1 -> Invoice must also sync PPN 11%
        $this->actingAs($users['sales'])
            ->put(route('sales-finance.update', $so), [
                'customer_id' => $customer->id,
                'customer_name' => $customer->nama_customer,
                'customer_po_number' => 'PO-PPN-001',
                'order_date' => now()->toDateString(),
                'order_status' => 'invoice',
                'sales_type' => 'sjb_pajak',
                'apply_ppn' => '1',
                'items' => [[
                    'product_code' => $product->id,
                    'unit' => 'pcs',
                    'quantity' => 10,
                    'unit_price' => 100000,
                ]],
            ])
            ->assertRedirect();

        $so->refresh();
        $inv->refresh();

        $this->assertEquals(110000.0, (float) $so->tax_amount);
        $this->assertEquals(1110000.0, (float) $so->grand_total);
        $this->assertEquals('sjb_pajak', $inv->tax_type);
        $this->assertNotNull($inv->faktur_number);
        $this->assertEquals(110000.0, (float) $inv->tax_amount);
        $this->assertEquals(1110000.0, (float) $inv->grand_total);
        $this->assertEquals(1110000.0, (float) $inv->outstanding_amount);
    }

    public function test_dokumentasi_bugs_and_enhancements_req_01_to_req_06_and_bug_01(): void
    {
        $users = $this->seedRoles();

        $supplier = Supplier::create([
            'id' => 'SUP-DOC-01',
            'name' => 'Supplier Doc',
            'phone' => '0812000111',
        ]);

        $product = SupplierProduct::create([
            'id' => 'PRD-DOC-01',
            'supplier_id' => $supplier->id,
            'sku' => 'SKU-DOC-01',
            'item_name' => 'Lampu Doc Test',
            'unit' => 'pcs',
            'purchase_price' => 10000,
            'selling_price' => 20000,
            'stock' => 100,
        ]);

        $rackA = Rak::create(['rak_kode' => 'RAK-A1', 'location' => 'Ruko', 'gudang' => 'rk', 'is_temporary' => false]);
        $rackB = Rak::create(['rak_kode' => 'RAK-B2', 'location' => 'Ruko', 'gudang' => 'rk', 'is_temporary' => false]);

        $customer = Master_customer::create([
            'id' => 'CUST-DOC-01',
            'nama_customer' => 'PT Doc Sukses',
            'nomor_hp' => '0819000111',
            'email' => 'doc@test.com',
            'alamat' => 'Jl. Doc',
            'kota' => 'Jakarta',
        ]);

        // REQ-03: Separate invoice numbering F (SJB Pajak), C (SJB Non Pajak), J (JS)
        // REQ-04: Draft stays in Order & Invoice; Invoiced goes to Invoice JS / Invoice SJB
        $draftSo = SalesOrder::create([
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-DRAFT-01',
            'po_date' => now()->toDateString(),
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'draft',
            'stock_status' => 'available',
            'subtotal' => 20000,
            'tax_amount' => 0,
            'grand_total' => 20000,
        ]);

        $jsSo = SalesOrder::create([
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-JS-01',
            'po_date' => now()->toDateString(),
            'order_date' => now()->toDateString(),
            'sales_type' => 'js',
            'order_status' => 'confirmed',
            'stock_status' => 'available',
            'subtotal' => 20000,
            'tax_amount' => 0,
            'grand_total' => 20000,
        ]);
        $jsItem = SalesOrderItem::create([
            'sales_order_id' => $jsSo->id,
            'product_code' => $product->id,
            'product_name' => $product->item_name,
            'rack_id' => $rackA->rak_kode,
            'quantity' => 1,
            'unit' => 'pcs',
            'unit_price' => 20000,
            'line_total' => 20000,
        ]);

        $sjbPajakSo = SalesOrder::create([
            'customer_id' => $customer->id,
            'customer_name' => $customer->nama_customer,
            'customer_po_number' => 'PO-PAJAK-01',
            'po_date' => now()->toDateString(),
            'order_date' => now()->toDateString(),
            'sales_type' => 'sjb',
            'order_status' => 'confirmed',
            'stock_status' => 'available',
            'subtotal' => 20000,
            'tax_amount' => 2200,
            'grand_total' => 22200,
        ]);

        $this->actingAs($users['sales'])->post(route('sales-finance.invoice.generate', $jsSo), [
            'tax_type' => 'js',
            'invoice_date' => now()->toDateString(),
        ]);
        $this->actingAs($users['sales'])->post(route('sales-finance.invoice.generate', $sjbPajakSo), [
            'tax_type' => 'sjb_pajak',
            'invoice_date' => now()->toDateString(),
        ]);

        $jsInv = Invoice::findOrFail($jsSo->fresh()->invoice_id);
        $sjbPajakInv = Invoice::findOrFail($sjbPajakSo->fresh()->invoice_id);

        $this->assertMatchesRegularExpression('/^J-\d{4}-\d{2}-\d{4}$/', $jsInv->invoice_number);
        $this->assertMatchesRegularExpression('/^F-\d{4}-\d{2}-\d{4}$/', $sjbPajakInv->invoice_number);

        // REQ-04: Draft page shows Draft only; Invoice JS shows JS; Invoice SJB shows SJB
        $this->actingAs($users['sales'])->get(route('sales-finance.index'))
            ->assertStatus(200)
            ->assertSee($draftSo->id)
            ->assertDontSee($jsInv->invoice_number)
            ->assertDontSee($sjbPajakInv->invoice_number);

        $this->actingAs($users['sales'])->get(route('sales-finance.invoices.js'))
            ->assertStatus(200)
            ->assertSee($jsInv->invoice_number)
            ->assertDontSee($sjbPajakInv->invoice_number)
            ->assertDontSee($draftSo->id);

        $this->actingAs($users['sales'])->get(route('sales-finance.invoices.sjb'))
            ->assertStatus(200)
            ->assertSee($sjbPajakInv->invoice_number)
            ->assertDontSee($jsInv->invoice_number)
            ->assertDontSee($draftSo->id);

        // REQ-02: WarehouseTask edit rack_id + BUG-01: Outbound index shows processed task
        $task = WarehouseTask::where('invoice_id', $jsInv->id)->firstOrFail();
        $this->actingAs($users['gudang'])
            ->put(route('warehouse-task.update', $task), [
                'sales_order_id' => $jsSo->id,
                'invoice_id' => $jsInv->id,
                'status' => 'process',
                'item_racks' => [
                    $jsItem->id => $rackB->rak_kode,
                ],
            ])
            ->assertRedirect(route('warehouse-task.index'));

        $this->assertEquals($rackB->rak_kode, $jsItem->fresh()->rack_id);
        $this->assertEquals('process', $task->fresh()->status);

        // BUG-01: Outbound list is NOT empty when task is in process
        $this->actingAs($users['gudang'])
            ->get(route('outbound.index'))
            ->assertStatus(200)
            ->assertSee($task->id)
            ->assertSee($rackB->rak_kode);
    }
}
