<?php

use App\Models\Invoice;
use App\Models\Master_customer;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);


test('user can view receivables list and see pelunasan options', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
    ]);

    $customer = Master_customer::create([
        'id' => 'CUST-TEST-001',
        'nama_customer' => 'PT Test Customer',
        'nama_pic' => 'Budi',
        'nomor_hp' => '081234567',
        'alamat' => 'Alamat Test',
        'kota' => 'Jakarta',
    ]);

    $so = SalesOrder::create([
        'id' => 'SO-TEST-001',
        'customer_id' => $customer->id,
        'customer_name' => $customer->nama_customer,
        'customer_po_number' => 'PO-TEST-99',
        'order_date' => now(),
        'sales_type' => 'js',
        'order_status' => 'invoiced',
        'subtotal' => 5000000,
        'grand_total' => 5000000,
    ]);

    $invoice = Invoice::create([
        'id' => 'INV-TEST-001',
        'invoice_number' => 'INV/TEST/2026/001',
        'invoice_date' => now(),
        'due_date' => now()->addDays(14),
        'subtotal' => 5000000,
        'grand_total' => 5000000,
        'paid_amount' => 0,
        'outstanding_amount' => 5000000,
        'status' => 'outstanding',
    ]);
    $invoice->salesOrders()->attach($so->id);

    $response = $this->actingAs($user)->get(route('finance.receivables'));

    $response->assertOk();
    $response->assertSee('INV/TEST/2026/001');
    $response->assertSee('Pelunasan');
});

test('user can record payment to settle an outstanding invoice', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
    ]);

    $invoice = Invoice::create([
        'id' => 'INV-TEST-002',
        'invoice_number' => 'INV/TEST/2026/002',
        'invoice_date' => now(),
        'due_date' => now()->addDays(14),
        'subtotal' => 2000000,
        'grand_total' => 2000000,
        'paid_amount' => 0,
        'outstanding_amount' => 2000000,
        'status' => 'outstanding',
    ]);

    $response = $this->actingAs($user)->post(route('finance.payment.store', $invoice->id), [
        'type' => 'ar',
        'id' => $invoice->id,
        'payment_date' => now()->toDateString(),
        'payment_method' => 'transfer_bank',
        'receiving_account' => 'js',
        'amount' => 2000000,
        'notes' => 'Pelunasan lunas via test',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('status');

    $invoice->refresh();
    $this->assertEquals(2000000, (float) $invoice->paid_amount);
    $this->assertEquals(0, (float) $invoice->outstanding_amount);
    $this->assertEquals('paid', $invoice->status);

    $this->assertDatabaseHas('invoice_payments', [
        'invoice_id' => $invoice->id,
        'amount' => 2000000,
        'method' => 'transfer_bank',
    ]);
});

test('user can record payment using giro with complete bank and bilyet giro details', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
    ]);

    $invoice = Invoice::create([
        'id' => 'INV-TEST-003',
        'invoice_number' => 'INV/TEST/2026/003',
        'invoice_date' => now(),
        'due_date' => now()->addDays(14),
        'subtotal' => 3500000,
        'grand_total' => 3500000,
        'paid_amount' => 0,
        'outstanding_amount' => 3500000,
        'status' => 'outstanding',
    ]);

    $response = $this->actingAs($user)->post(route('finance.payment.store', $invoice->id), [
        'type' => 'ar',
        'id' => $invoice->id,
        'payment_date' => now()->toDateString(),
        'payment_method' => 'giro',
        'receiving_account' => 'js',
        'bank_name' => 'Bank Central Asia (BCA)',
        'giro_number' => 'BG-88991122',
        'giro_due_date' => now()->addDays(30)->toDateString(),
        'giro_status' => 'pending',
        'amount' => 3500000,
        'notes' => 'Pembayaran via Bilyet Giro BCA',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('status');

    $invoice->refresh();
    $this->assertEquals(3500000, (float) $invoice->paid_amount);
    $this->assertEquals(0, (float) $invoice->outstanding_amount);
    $this->assertEquals('paid', $invoice->status);

    $this->assertDatabaseHas('invoice_payments', [
        'invoice_id' => $invoice->id,
        'amount' => 3500000,
        'method' => 'giro',
        'bank_name' => 'Bank Central Asia (BCA)',
        'giro_number' => 'BG-88991122',
        'giro_status' => 'pending',
    ]);

    $showResponse = $this->actingAs($user)->get(route('finance.showPiutang', $invoice->id));
    $showResponse->assertOk();
    $showResponse->assertSee('Bank Central Asia (BCA)');
    $showResponse->assertSee('BG-88991122');
});

test('payment numbers are unified and sequential across Sales, Finance AR, Finance Batch, and Finance AP', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
    ]);

    $ym = now()->format('Ym');

    $invLegacy = Invoice::create([
        'id' => 'INV-UNIF-000',
        'invoice_number' => 'J-2026-12-9000',
        'invoice_date' => now(),
        'due_date' => now()->addDays(14),
        'subtotal' => 100000,
        'grand_total' => 100000,
        'paid_amount' => 100000,
        'outstanding_amount' => 0,
        'status' => 'paid',
    ]);

    // Seed a legacy timestamp payment_number to verify it does NOT corrupt the PAY-YYYYMM-XXXX sequence
    \App\Models\InvoicePayment::create([
        'invoice_id' => $invLegacy->id,
        'payment_number' => 'PAY-' . now()->format('YmdHis') . '-999',
        'payment_date' => now()->toDateString(),
        'method' => 'cash',
        'receiving_account' => 'js',
        'amount' => 100000,
    ]);

    $inv1 = Invoice::create([
        'id' => 'INV-UNIF-001',
        'invoice_number' => 'J-2026-12-9001',
        'invoice_date' => now(),
        'due_date' => now()->addDays(14),
        'subtotal' => 200000,
        'grand_total' => 200000,
        'paid_amount' => 0,
        'outstanding_amount' => 200000,
        'status' => 'outstanding',
    ]);
    \App\Models\WarehouseTask::create([
        'id' => 'WTASK-UNIF-001',
        'sales_order_id' => 'SO-UNIF-001',
        'invoice_id' => $inv1->id,
        'status' => 'completed',
    ]);
    $inv2 = Invoice::create([
        'id' => 'INV-UNIF-002',
        'invoice_number' => 'J-2026-12-9002',
        'invoice_date' => now(),
        'due_date' => now()->addDays(14),
        'subtotal' => 300000,
        'grand_total' => 300000,
        'paid_amount' => 0,
        'outstanding_amount' => 300000,
        'status' => 'outstanding',
    ]);
    $inv3 = Invoice::create([
        'id' => 'INV-UNIF-003',
        'invoice_number' => 'J-2026-12-9003',
        'invoice_date' => now(),
        'due_date' => now()->addDays(14),
        'subtotal' => 400000,
        'grand_total' => 400000,
        'paid_amount' => 0,
        'outstanding_amount' => 400000,
        'status' => 'outstanding',
    ]);
    $inv4 = Invoice::create([
        'id' => 'INV-UNIF-004',
        'invoice_number' => 'J-2026-12-9004',
        'invoice_date' => now(),
        'due_date' => now()->addDays(14),
        'subtotal' => 500000,
        'grand_total' => 500000,
        'paid_amount' => 0,
        'outstanding_amount' => 500000,
        'status' => 'outstanding',
    ]);

    // 1. Pelunasan via Sales & Invoice -> PAY-YYYYMM-0001
    $this->actingAs($user)->post(route('invoices.payments.store', $inv1->id), [
        'payment_date' => now()->toDateString(),
        'method' => 'cash',
        'receiving_account' => 'js',
        'amount' => 200000,
    ])->assertRedirect();

    // 2. Pelunasan via Finance AR -> PAY-YYYYMM-0002
    $this->actingAs($user)->post(route('finance.payment.store', $inv2->id), [
        'type' => 'ar',
        'id' => $inv2->id,
        'payment_date' => now()->toDateString(),
        'payment_method' => 'transfer_bank',
        'receiving_account' => 'js',
        'amount' => 300000,
    ])->assertRedirect();

    // 3. Pelunasan via Finance Batch (2 invoices) -> PAY-YYYYMM-0003 & PAY-YYYYMM-0004
    $this->actingAs($user)->post(route('finance.payment.batch'), [
        'invoice_ids' => [$inv3->id, $inv4->id],
        'payment_date' => now()->toDateString(),
        'method' => 'transfer_bank',
        'receiving_account' => 'sjb',
        'bank_name' => 'BCA',
    ])->assertRedirect();

    expect(\App\Models\InvoicePayment::where('invoice_id', $inv1->id)->value('payment_number'))->toBe("PAY-{$ym}-0001");
    expect(\App\Models\InvoicePayment::where('invoice_id', $inv2->id)->value('payment_number'))->toBe("PAY-{$ym}-0002");
    expect(\App\Models\InvoicePayment::where('invoice_id', $inv3->id)->value('payment_number'))->toBe("PAY-{$ym}-0003");
    expect(\App\Models\InvoicePayment::where('invoice_id', $inv4->id)->value('payment_number'))->toBe("PAY-{$ym}-0004");

    // 4. Pelunasan Hutang AP via Finance -> PAY-AP-YYYYMM-0001 & PAY-AP-YYYYMM-0002
    $supplier = \App\Models\Supplier::create(['name' => 'Supplier Unified AP', 'status' => 'active']);
    $po = \App\Models\SupplierPO::create([
        'id' => 'SPO-UNIF-01',
        'supplier_id' => $supplier->id,
        'po_number' => 'P-26/12/9991',
        'order_date' => now()->toDateString(),
        'total_amount' => 1000000,
        'paid_amount' => 0,
        'outstanding_amount' => 1000000,
        'payment_status' => 'unpaid',
        'status' => 'received',
    ]);

    $this->actingAs($user)->post(route('finance.payment.store'), [
        'type' => 'ap',
        'id' => $po->id,
        'payment_date' => now()->toDateString(),
        'payment_method' => 'transfer_bank',
        'amount' => 400000,
    ])->assertRedirect();

    $this->actingAs($user)->post(route('finance.payment.store'), [
        'type' => 'ap',
        'id' => $po->id,
        'payment_date' => now()->toDateString(),
        'payment_method' => 'cash',
        'amount' => 600000,
    ])->assertRedirect();

    $apNumbers = \App\Models\SupplierPoPayment::where('supplier_po_id', $po->id)
        ->orderBy('id')
        ->pluck('payment_number')
        ->all();

    expect($apNumbers)->toBe(["PAY-AP-{$ym}-0001", "PAY-AP-{$ym}-0002"]);
});

it('persists selected checkboxes across AR and AP search and filter reloads via sessionStorage', function () {
    $user = User::factory()->create(['role' => User::ROLE_FINANCE]);

    $inv = Invoice::create([
        'id' => 'INV-PERSIST-001',
        'invoice_number' => 'F-2026-12-7771',
        'faktur_number' => '010.000-26.00007771',
        'invoice_date' => now(),
        'due_date' => now()->addDays(14),
        'subtotal' => 500000,
        'grand_total' => 500000,
        'paid_amount' => 0,
        'outstanding_amount' => 500000,
        'status' => 'outstanding',
    ]);

    $arResp = $this->actingAs($user)->get(route('finance.ar', ['search' => '00007771']));
    $arResp->assertOk()
        ->assertSee('AR_SELECTION_STORAGE_KEY', false)
        ->assertSee('loadSelectedAr', false)
        ->assertSee('syncVisibleArCheckboxes', false)
        ->assertSee('btn-clear-ar-selection', false)
        ->assertSee('data-invoice-id="' . $inv->id . '"', false);

    // Also verify AP renders cleanly when empty and includes AP persistence
    $apEmptyResp = $this->actingAs($user)->get(route('finance.ap', ['search' => 'NON-EXISTENT-PO']));
    $apEmptyResp->assertOk()
        ->assertSee('AP_SELECTION_STORAGE_KEY', false)
        ->assertSee('loadSelectedAp', false)
        ->assertSee('btn-clear-ap-selection', false);
});



