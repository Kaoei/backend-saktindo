<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Master_customer;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceArPeriodFilterAndPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_ar_period_filter_and_filtered_pdf_print_match_active_filters(): void
    {
        $admin = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'name' => 'Super Admin',
        ]);

        $cust1 = Master_customer::create(['nama_customer' => 'CV. WIGUNA PRATAMA']);
        $cust2 = Master_customer::create(['nama_customer' => 'PT. LUAR PERIODE']);
        $cust3 = Master_customer::create(['nama_customer' => 'TOKO NON PPN']);

        $so1 = SalesOrder::create([
            'customer_id' => $cust1->id,
            'customer_name' => $cust1->nama_customer,
            'customer_po_number' => 'PO-AR-01',
            'order_date' => '2026-12-15',
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'subtotal' => 921622,
            'tax_amount' => 101378,
            'grand_total' => 1023000,
        ]);

        $so2 = SalesOrder::create([
            'customer_id' => $cust2->id,
            'customer_name' => $cust2->nama_customer,
            'customer_po_number' => 'PO-AR-02',
            'order_date' => '2026-11-05',
            'sales_type' => 'sjb',
            'order_status' => 'invoiced',
            'subtotal' => 500000,
            'tax_amount' => 55000,
            'grand_total' => 555000,
        ]);

        $so3 = SalesOrder::create([
            'customer_id' => $cust3->id,
            'customer_name' => $cust3->nama_customer,
            'customer_po_number' => 'PO-AR-03',
            'order_date' => '2026-12-16',
            'sales_type' => 'js',
            'order_status' => 'invoiced',
            'subtotal' => 300000,
            'tax_amount' => 0,
            'grand_total' => 300000,
        ]);

        // Invoice 1: PPN, Outstanding, dalam periode Desember -> HARUS MUNCUL
        $invMatch = Invoice::create([
            'id' => 'INV-AR-M1',
            'sales_order_id' => $so1->id,
            'invoice_number' => 'F-2026-12-0078',
            'tax_type' => 'sjb_pajak',
            'faktur_number' => 'SJB/26/12/0078',
            'invoice_date' => '2026-12-15',
            'subtotal' => 921622,
            'tax_amount' => 101378,
            'grand_total' => 1023000,
            'paid_amount' => 0,
            'outstanding_amount' => 1023000,
            'status' => 'outstanding',
        ]);

        // Invoice 2: PPN, Outstanding, di luar periode (November) -> TIDAK MUNCUL
        $invOutOfDate = Invoice::create([
            'id' => 'INV-AR-M2',
            'sales_order_id' => $so2->id,
            'invoice_number' => 'F-2026-11-0011',
            'tax_type' => 'sjb_pajak',
            'invoice_date' => '2026-11-05',
            'subtotal' => 500000,
            'tax_amount' => 55000,
            'grand_total' => 555000,
            'paid_amount' => 0,
            'outstanding_amount' => 555000,
            'status' => 'outstanding',
        ]);

        // Invoice 3: Non-PPN, Outstanding, dalam periode Desember -> TIDAK MUNCUL saat filter PPN
        $invNonPpn = Invoice::create([
            'id' => 'INV-AR-M3',
            'sales_order_id' => $so3->id,
            'invoice_number' => 'JS-2026-12-0099',
            'tax_type' => 'js',
            'invoice_date' => '2026-12-16',
            'subtotal' => 300000,
            'tax_amount' => 0,
            'grand_total' => 300000,
            'paid_amount' => 0,
            'outstanding_amount' => 300000,
            'status' => 'outstanding',
        ]);

        $params = [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'ppn_type' => 'ppn',
            'status' => 'outstanding',
        ];

        // 1. Halaman AR hanya menampilkan invoice yang lolos filter periode + PPN + outstanding, dan tautan Print membawa parameter filter
        $arResp = $this->actingAs($admin)->get(route('finance.ar', $params));
        $arResp->assertOk()
            ->assertSee($invMatch->invoice_number)
            ->assertSee('CV. WIGUNA PRATAMA')
            ->assertDontSee($invOutOfDate->invoice_number)
            ->assertDontSee($invNonPpn->invoice_number)
            ->assertSee('start_date=2026-12-01', false)
            ->assertSee('end_date=2026-12-31', false)
            ->assertSee('/finance/ar/print', false);

        // 2. Endpoint Print Laporan Piutang sesuai filter menghasilkan PDF valid (HTTP 200)
        $pdfResp = $this->actingAs($admin)->get(route('finance.ar.print', $params));
        $pdfResp->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfResp->headers->get('content-type'));

        // 3. Verifikasi isi view PDF hanya memuat invoice sesuai filter & periode
        $html = view('finance.pdf.ar-report', [
            'invoices' => collect([$invMatch->load('salesOrder')]),
            'filters' => [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'ppn_type' => 'ppn',
                'tax_type' => '',
                'status' => 'outstanding',
                'search' => '',
                'revised_only' => false,
            ],
            'totalTagihan' => 1023000,
            'totalDibayar' => 0,
            'totalOutstanding' => 1023000,
            'printedBy' => 'Super Admin',
            'printedAt' => now(),
        ])->render();

        $this->assertStringContainsString('01/12/2026 s/d 31/12/2026', $html);
        $this->assertStringContainsString('F-2026-12-0078', $html);
        $this->assertStringContainsString('CV. WIGUNA PRATAMA', $html);
        $this->assertStringContainsString('1.023.000', $html);
        $this->assertStringNotContainsString('F-2026-11-0011', $html);
    }
}
