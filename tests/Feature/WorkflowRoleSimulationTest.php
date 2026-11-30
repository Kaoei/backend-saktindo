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
}
