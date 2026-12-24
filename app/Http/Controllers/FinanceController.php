<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\SupplierPurchaseHistory;
use App\Models\SupplierPO;
use App\Models\SupplierPoPayment;
use App\Models\ActivityLog;
use App\Support\ActivityLogger;
use App\Mail\InvoiceReminderMail;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Mail;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class FinanceController extends Controller
{
    /**
     * Finance Dashboard / Overview
     */
    public function index()
    {
        $totalAR = (float) Invoice::whereNotIn('status', ['paid', 'cancelled'])
            ->whereNull('merged_into_invoice_id')
            ->sum('outstanding_amount');

        // Total AP combines outstanding SupplierPO and any unpaid SupplierPurchaseHistory
        $totalAPFromPO = (float) SupplierPO::where('status', '!=', 'cancelled')
            ->where(function ($q) {
                $q->where('payment_status', '!=', 'paid')
                  ->orWhereNull('payment_status');
            })
            ->sum(DB::raw('COALESCE(outstanding_amount, total_amount)'));

        $totalAPFromHistory = (float) SupplierPurchaseHistory::where('status', '!=', 'paid')
            ->sum('total_amount');

        $totalAP = $totalAPFromPO + $totalAPFromHistory;

        $recentPayments = InvoicePayment::with('invoice')->latest()->take(5)->get();

        $recentAPPayments = SupplierPoPayment::with('supplierPo.supplier')
            ->latest('payment_date')
            ->latest('id')
            ->take(5)
            ->get();

        if ($recentAPPayments->isEmpty()) {
            $recentAPPayments = SupplierPurchaseHistory::where('status', 'paid')->latest()->take(5)->get();
        }

        return view('finance.index', compact('totalAR', 'totalAP', 'recentPayments', 'recentAPPayments'));
    }

    /**
     * Accounts Receivable (Piutang) — same as ar() but also accessible via 'finance.receivables'
     */
    public function receivables(Request $request)
    {
        return $this->ar($request);
    }

    /**
     * Build filtered Accounts Receivable (Piutang) query shared between list view and PDF print.
     *
     * @return array{query: \Illuminate\Database\Eloquent\Builder, filters: array<string, mixed>}
     */
    private function buildArQuery(Request $request): array
    {
        $query = Invoice::query()
            ->with(['salesOrder.customer', 'salesOrders', 'payments']);

        $status = trim((string) $request->input('status', ''));
        $taxType = trim((string) $request->input('tax_type', ''));
        $ppnType = trim((string) $request->input('ppn_type', ''));
        $search = trim((string) $request->input('search', ''));
        $revisedOnly = $request->boolean('revised_only');
        $startDate = trim((string) $request->input('start_date', ''));
        $endDate = trim((string) $request->input('end_date', ''));

        if ($status !== '') {
            $query->where('status', $status);
        } else {
            // Secara default sembunyikan invoice yang sudah dibatalkan / dialihkan ke SJB gabungan agar tidak double tagihan
            $query->where('status', '!=', 'cancelled')
                ->whereNull('merged_into_invoice_id');
        }

        if ($taxType !== '') {
            if ($taxType === 'sjb') {
                $query->whereIn('tax_type', ['sjb_pajak', 'sjb_non_pajak']);
            } else {
                $query->where('tax_type', $taxType);
            }
        }

        if ($ppnType !== '') {
            if ($ppnType === 'ppn') {
                $query->where(function ($q) {
                    $q->where('tax_type', 'sjb_pajak')
                      ->orWhere('tax_amount', '>', 0);
                });
            } elseif ($ppnType === 'non_ppn') {
                $query->where('tax_type', '!=', 'sjb_pajak')
                    ->where(function ($q) {
                        $q->whereNull('tax_amount')->orWhere('tax_amount', '<=', 0);
                    });
            }
        }

        if ($revisedOnly) {
            $query->where('is_revised', true);
        }

        if ($startDate !== '') {
            try {
                $parsedStart = \Carbon\Carbon::parse($startDate)->toDateString();
                $query->whereDate('invoice_date', '>=', $parsedStart);
                $startDate = $parsedStart;
            } catch (\Throwable $e) {
                $startDate = '';
            }
        }

        if ($endDate !== '') {
            try {
                $parsedEnd = \Carbon\Carbon::parse($endDate)->toDateString();
                $query->whereDate('invoice_date', '<=', $parsedEnd);
                $endDate = $parsedEnd;
            } catch (\Throwable $e) {
                $endDate = '';
            }
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhere('faktur_number', 'like', "%{$search}%")
                  ->orWhere('transferred_from_invoice_number', 'like', "%{$search}%")
                  ->orWhere('transferred_from_invoice_numbers', 'like', "%{$search}%")
                  ->orWhereHas('salesOrder', function ($sq) use ($search) {
                      $sq->where('customer_name', 'like', "%{$search}%");
                  });
            });
        }

        return [
            'query' => $query,
            'filters' => [
                'status' => $status,
                'tax_type' => $taxType,
                'ppn_type' => $ppnType,
                'search' => $search,
                'revised_only' => $revisedOnly,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
        ];
    }

    /**
     * Accounts Receivable (Piutang)
     */
    public function ar(Request $request)
    {
        $built = $this->buildArQuery($request);
        $query = $built['query'];
        $arFilters = $built['filters'];

        $agg = (clone $query)
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(grand_total), 0) as total_tagihan, COALESCE(SUM(paid_amount), 0) as total_dibayar, COALESCE(SUM(outstanding_amount), 0) as total_outstanding')
            ->first();

        $arSummary = [
            'count' => (int) ($agg->cnt ?? 0),
            'total_tagihan' => (float) ($agg->total_tagihan ?? 0),
            'total_dibayar' => (float) ($agg->total_dibayar ?? 0),
            'total_outstanding' => (float) ($agg->total_outstanding ?? 0),
        ];

        $invoices = $query->latest('invoice_date')->latest('id')->paginate(15)->withQueryString();

        $arBatchCodes = $invoices->getCollection()
            ->flatMap(fn (Invoice $inv) => $inv->payments->pluck('batch_code'))
            ->filter()
            ->unique()
            ->values();

        $arBatchCounts = $arBatchCodes->isNotEmpty()
            ? InvoicePayment::whereIn('batch_code', $arBatchCodes)
                ->selectRaw('batch_code, COUNT(*) as cnt')
                ->groupBy('batch_code')
                ->pluck('cnt', 'batch_code')
            : collect();

        return view('finance.ar', compact('invoices', 'arBatchCounts', 'arFilters', 'arSummary'));
    }

    /**
     * Print PDF Laporan Daftar Piutang Customer (AR) sesuai seluruh filter aktif di halaman Piutang.
     */
    public function printAr(Request $request)
    {
        $built = $this->buildArQuery($request);
        $invoices = $built['query']
            ->orderBy('invoice_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $filters = $built['filters'];

        $totalTagihan = (float) $invoices->sum(fn (Invoice $i) => (float) $i->grand_total);
        $totalDibayar = (float) $invoices->sum(fn (Invoice $i) => (float) $i->paid_amount);
        $totalOutstanding = (float) $invoices->sum(fn (Invoice $i) => (float) $i->outstanding_amount);

        $pdf = Pdf::loadView('finance.pdf.ar-report', [
            'invoices' => $invoices,
            'filters' => $filters,
            'totalTagihan' => $totalTagihan,
            'totalDibayar' => $totalDibayar,
            'totalOutstanding' => $totalOutstanding,
            'printedBy' => auth()->user()?->name ?? 'Finance',
            'printedAt' => now(),
        ]);

        $pdf->setPaper('a4', 'landscape');

        $filename = 'Laporan-Piutang-AR-' . now()->format('Ymd-His') . '.pdf';

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    /**
     * Show detail piutang / invoice
     */
    public function showPiutang(Invoice $invoice)
    {
        $invoice->load(['salesOrder.customer', 'salesOrder.items', 'salesOrders', 'payments']);
        $arBatchCodes = $invoice->payments->pluck('batch_code')->filter()->unique()->values();
        $arBatchCounts = $arBatchCodes->isNotEmpty()
            ? InvoicePayment::whereIn('batch_code', $arBatchCodes)
                ->selectRaw('batch_code, COUNT(*) as cnt')
                ->groupBy('batch_code')
                ->pluck('cnt', 'batch_code')
            : collect();

        return view('finance.showPiutang', compact('invoice', 'arBatchCounts'));
    }

    /**
     * Cetak Invoice (PDF / HTML Print) langsung dari modul Finance
     */
    public function printInvoice(Request $request, Invoice $invoice)
    {
        $invoice->load([
            'salesOrder.customer',
            'salesOrder.items',
            'salesOrders.items',
            'salesOrders.customer',
            'payments',
            'deliveryNote',
            'warehouseTask',
        ]);

        $custom = [
            'invoice_number' => $invoice->invoice_number,
            'po_number' => $invoice->salesOrder?->customer_po_number,
            'invoice_date' => optional($invoice->invoice_date)->format('Y-m-d'),
            'due_date' => optional($invoice->due_date)->format('Y-m-d'),
            'faktur_pajak' => $invoice->faktur_number,
            'notes' => $invoice->salesOrder?->notes,
            'customer_name' => $invoice->salesOrder?->customer_name,
            'customer_address' => $invoice->salesOrder?->customer?->alamat,
            'items' => null,
            'subtotal' => null,
            'tax_amount' => null,
            'grand_total' => null,
            'terbilang' => null,
            'signer_name' => $request->input('signer_name', 'FENIKI'),
            'signer_title' => $request->input('signer_title', 'DIREKTUR'),
            'user_name' => auth()->user()?->name ?? 'FINANCE',
            'computer_name' => 'FINANCE',
            'paper_size' => $request->input('paper_size', 'b5_landscape'),
            'font_mode' => $request->input('font_mode', 'standard'),
            'show_logo' => true,
        ];

        if ($request->input('mode') === 'html') {
            return view('sales-finance.pdf.invoice', [
                'invoice' => $invoice,
                'custom' => $custom,
                'isHtmlPrint' => true,
            ]);
        }

        $pdf = Pdf::loadView('sales-finance.pdf.invoice', [
            'invoice' => $invoice,
            'custom' => $custom,
            'isHtmlPrint' => false,
        ]);

        $paperSize = $custom['paper_size'] ?? 'b5_landscape';
        switch ($paperSize) {
            case 'b5_portrait':
                $pdf->setPaper([0, 0, 498.9, 708.66], 'portrait');
                break;
            case 'a4_portrait':
                $pdf->setPaper('a4', 'portrait');
                break;
            case 'a4_landscape':
                $pdf->setPaper('a4', 'landscape');
                break;
            case 'continuous_half':
                $pdf->setPaper([0, 0, 612, 396], 'portrait');
                break;
            case 'b5_landscape':
            default:
                $pdf->setPaper([0, 0, 708.66, 498.9], 'portrait');
                break;
        }

        $safeNumber = str_replace(['/', '\\'], '-', $invoice->invoice_number ?? $invoice->id);

        if ($request->boolean('download')) {
            return $pdf->download('Invoice-' . $safeNumber . '.pdf');
        }

        return $pdf->stream('Invoice-' . $safeNumber . '.pdf');
    }

    /**
     * Cetak Bukti / Kwitansi Pelunasan untuk 1 Invoice (Rekap seluruh pembayaran)
     */
    public function printReceipt(Request $request, Invoice $invoice)
    {
        $invoice->load([
            'salesOrder.customer',
            'salesOrders',
            'payments' => fn ($q) => $q->orderBy('payment_date')->orderBy('id'),
        ]);

        if ($request->query('scope') !== 'single') {
            $batchPayment = $invoice->payments->reverse()->first(function (InvoicePayment $p) {
                return !empty($p->batch_code)
                    && InvoicePayment::where('batch_code', $p->batch_code)->count() > 1;
            });
            if ($batchPayment) {
                return $this->printArBatchReceipt($request, (string) $batchPayment->batch_code);
            }
        }

        $pdf = Pdf::loadView('finance.pdf.payment-receipt', [
            'invoice' => $invoice,
            'payment' => null,
            'payments' => $invoice->payments,
            'printedBy' => auth()->user()?->name ?? 'Finance',
            'printedAt' => now(),
        ]);

        $pdf->setPaper('a4', 'portrait');
        $safeNumber = str_replace(['/', '\\'], '-', $invoice->invoice_number ?? $invoice->id);

        if ($request->boolean('download')) {
            return $pdf->download('Bukti-Pelunasan-' . $safeNumber . '.pdf');
        }

        return $pdf->stream('Bukti-Pelunasan-' . $safeNumber . '.pdf');
    }

    /**
     * Cetak Bukti Pelunasan Piutang Gabungan (AR Batch Payment - 1 dokumen untuk 1x pembayaran/transfer)
     */
    public function printArBatchReceipt(Request $request, string $batchCode)
    {
        $cleanBatch = preg_replace('/[^A-Za-z0-9\-_]/', '', trim($batchCode));
        if ($cleanBatch === '') {
            abort(404, 'Kode batch pelunasan piutang tidak valid.');
        }

        $payments = InvoicePayment::query()
            ->with(['invoice.salesOrder.customer', 'invoice.salesOrders'])
            ->where('batch_code', $cleanBatch)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();

        if ($payments->isEmpty()) {
            abort(404, 'Bukti pelunasan piutang gabungan tidak ditemukan.');
        }

        $pdf = Pdf::loadView('finance.pdf.ar-batch-payment-receipt', [
            'batchCode' => $cleanBatch,
            'payments' => $payments,
            'printedBy' => auth()->user()?->name ?? 'Finance',
            'printedAt' => now(),
        ]);

        $pdf->setPaper('a4', 'portrait');
        $filename = 'Bukti-Pelunasan-Gabungan-' . $cleanBatch . '.pdf';

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    /**
     * Cetak Kwitansi / Bukti Pembayaran untuk 1 transaksi pembayaran spesifik
     */
    public function printPaymentReceipt(Request $request, InvoicePayment $payment)
    {
        $payment->load(['invoice.salesOrder.customer', 'invoice.salesOrders', 'invoice.payments']);
        $invoice = $payment->invoice;

        if (!$invoice) {
            abort(404, 'Invoice untuk pembayaran ini tidak ditemukan.');
        }

        if ($request->query('scope') !== 'single' && !empty($payment->batch_code)) {
            if (InvoicePayment::where('batch_code', $payment->batch_code)->count() > 1) {
                return $this->printArBatchReceipt($request, (string) $payment->batch_code);
            }
        }

        $pdf = Pdf::loadView('finance.pdf.payment-receipt', [
            'invoice' => $invoice,
            'payment' => $payment,
            'payments' => collect([$payment]),
            'printedBy' => auth()->user()?->name ?? 'Finance',
            'printedAt' => now(),
        ]);

        $pdf->setPaper('a4', 'portrait');
        $safeNumber = str_replace(['/', '\\'], '-', $payment->payment_number ?? $payment->id);

        if ($request->boolean('download')) {
            return $pdf->download('Kwitansi-' . $safeNumber . '.pdf');
        }

        return $pdf->stream('Kwitansi-' . $safeNumber . '.pdf');
    }

    /**
     * Toggle checklist pemeriksaan pada riwayat pelunasan piutang (AR).
     */
    public function togglePaymentCheck(InvoicePayment $payment): RedirectResponse
    {
        $user = auth()->user();
        if (! $user || (! $user->hasRole(\App\Models\User::ROLE_SUPER_ADMIN) && ! $user->hasRole(\App\Models\User::ROLE_FINANCE))) {
            abort(403, 'Hanya Super Admin atau Finance yang dapat menandai pemeriksaan pelunasan.');
        }

        $nextState = ! (bool) $payment->is_checked;
        $payment->update([
            'is_checked' => $nextState,
            'checked_at' => $nextState ? now() : null,
            'checked_by' => $nextState ? $user->name : null,
        ]);

        return back()->with('status', 'Status pemeriksaan pelunasan ' . $payment->payment_number . ' diperbarui.');
    }

    /**
     * Show payment form for a specific invoice
     */
    public function paymentForm(Invoice $invoice)
    {
        if (!request()->user()?->canConfirmPayment()) {
            abort(403, 'Hanya tim Finance atau Admin yang berwenang mengonfirmasi pembayaran.');
        }

        $invoice->load(['salesOrder', 'payments' => fn ($q) => $q->latest('payment_date')->latest('id')]);

        return view('finance.paymentPiutang', compact('invoice'));
    }

    /**
     * Accounts Payable (Hutang)
     */
    public function ap(Request $request)
    {
        // Query SupplierPO by default (all active POs excluding cancelled)
        $query = SupplierPO::query()
            ->with(['supplier', 'items.supplierProduct', 'payments'])
            ->where('status', '!=', 'cancelled');

        if ($request->filled('status')) {
            $status = $request->status;
            if ($status === 'paid') {
                $query->where('payment_status', 'paid');
            } elseif ($status === 'partial') {
                $query->where('payment_status', 'partial');
            } elseif ($status === 'unpaid') {
                $query->where(function ($q) {
                    $q->where('payment_status', 'unpaid')
                      ->orWhereNull('payment_status');
                });
            }
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->supplier_id);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('order_date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('order_date', '<=', $request->end_date);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('po_number', 'like', "%{$search}%")
                  ->orWhere('reference_number', 'like', "%{$search}%")
                  ->orWhere('faktur_pajak_number', 'like', "%{$search}%")
                  ->orWhereHas('supplier', function ($sq) use ($search) {
                      $sq->where('name', 'like', "%{$search}%")
                         ->orWhere('company_name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('items.supplierProduct', function ($pq) use ($search) {
                      $pq->where('item_name', 'like', "%{$search}%")
                         ->orWhere('sku', 'like', "%{$search}%");
                  });
            });
        }

        $perPage = (int) $request->query('per_page', 15);
        if (!in_array($perPage, [15, 25, 50, 100], true)) {
            $perPage = 15;
        }

        $summaryQuery = clone $query;
        $apSummary = [
            'total_amount' => (float) (clone $summaryQuery)->sum('total_amount'),
            'paid_amount' => (float) (clone $summaryQuery)->sum(DB::raw('COALESCE(paid_amount, 0)')),
            'outstanding_amount' => (float) (clone $summaryQuery)->sum(DB::raw('COALESCE(outstanding_amount, total_amount)')),
        ];

        $purchases = $query->latest('order_date')->latest('id')->paginate($perPage)->withQueryString();

        // Fallback: If no SupplierPO exists in system at all, but SupplierPurchaseHistory does, use that
        if ($purchases->total() === 0 && SupplierPO::count() === 0 && SupplierPurchaseHistory::count() > 0) {
            $sphQuery = SupplierPurchaseHistory::query()->with('supplier');
            if ($request->filled('status')) {
                $sphQuery->where('status', $request->status);
            }
            $purchases = $sphQuery->latest()->paginate($perPage)->withQueryString();
        }

        $suppliers = \App\Models\Supplier::orderBy('name')->get(['id', 'name']);
        $canEditAp = self::isSuperAdmin(auth()->user());

        $apBatchCodes = $purchases->getCollection()
            ->filter(fn ($p) => $p instanceof SupplierPO)
            ->flatMap(fn (SupplierPO $po) => $po->payments->pluck('batch_code'))
            ->filter()
            ->unique()
            ->values();

        $apBatchCounts = $apBatchCodes->isNotEmpty()
            ? SupplierPoPayment::whereIn('batch_code', $apBatchCodes)
                ->selectRaw('batch_code, COUNT(*) as cnt')
                ->groupBy('batch_code')
                ->pluck('cnt', 'batch_code')
            : collect();

        return view('finance.ap', compact('purchases', 'suppliers', 'apSummary', 'perPage', 'canEditAp', 'apBatchCounts'));
    }

    /**
     * Show detail hutang / Supplier PO
     */
    public function showHutang(SupplierPO $supplierPo)
    {
        $supplierPo->load(['supplier', 'items.supplierProduct', 'payments.user']);
        $canEditAp = self::isSuperAdmin(auth()->user());

        $apBatchCodes = $supplierPo->payments->pluck('batch_code')->filter()->unique()->values();
        $apBatchCounts = $apBatchCodes->isNotEmpty()
            ? SupplierPoPayment::whereIn('batch_code', $apBatchCodes)
                ->selectRaw('batch_code, COUNT(*) as cnt')
                ->groupBy('batch_code')
                ->pluck('cnt', 'batch_code')
            : collect();

        return view('finance.showHutang', compact('supplierPo', 'canEditAp', 'apBatchCounts'));
    }

    public static function isSuperAdmin(?\App\Models\User $user): bool
    {
        return (bool) ($user && $user->hasRole(\App\Models\User::ROLE_SUPER_ADMIN));
    }

    private function authorizeSuperAdmin(): void
    {
        if (! self::isSuperAdmin(auth()->user())) {
            abort(403, 'Anda tidak memiliki akses. Fitur edit ini hanya dapat dilakukan oleh Super Admin.');
        }
    }

    /**
     * Update Accounts Receivable (Piutang / Invoice) — strictly Super Admin only.
     */
    public function updatePiutang(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        $validated = $request->validate([
            'invoice_date' => 'required|date',
            'due_date' => 'nullable|date',
            'faktur_number' => 'nullable|string|max:255',
            'grand_total' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        try {
            $errorMsg = null;

            DB::transaction(function () use ($invoice, $validated, &$errorMsg) {
                $lockedInvoice = Invoice::where('id', $invoice->id)->lockForUpdate()->firstOrFail();

                $paidAmount = round((float) ($lockedInvoice->paid_amount ?? 0), 2);
                $newTotal = round((float) $validated['grand_total'], 2);

                if ($newTotal < ($paidAmount - 0.01)) {
                    $errorMsg = 'Total tagihan (Rp ' . number_format($newTotal, 0, ',', '.') . ') tidak boleh lebih kecil dari jumlah yang sudah terbayar (Rp ' . number_format($paidAmount, 0, ',', '.') . ').';
                    return;
                }

                $outstandingAmount = max(0, round($newTotal - $paidAmount, 2));
                $newStatus = $lockedInvoice->status === 'cancelled'
                    ? 'cancelled'
                    : ($outstandingAmount <= 0.01 ? 'paid' : 'outstanding');

                $lockedInvoice->update([
                    'invoice_date' => $validated['invoice_date'],
                    'due_date' => $validated['due_date'] ?? null,
                    'faktur_number' => $validated['faktur_number'] ?? null,
                    'grand_total' => $newTotal,
                    'outstanding_amount' => $outstandingAmount,
                    'status' => $newStatus,
                ]);

                if (method_exists($lockedInvoice, 'markAsRevised')) {
                    $lockedInvoice->markAsRevised($validated['notes'] ?: 'Data Piutang (AR) diperbarui oleh Super Admin');
                }
            });

            if ($errorMsg !== null) {
                return back()->withInput()->with('error', $errorMsg);
            }

            return back()->with('status', 'Data Piutang ' . ($invoice->invoice_number ?: $invoice->id) . ' berhasil diperbarui.');
        } catch (\Exception $e) {
            return back()->withInput()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memperbarui data Piutang'));
        }
    }

    /**
     * Update a specific AR payment record — strictly Super Admin only.
     */
    public function updatePiutangPayment(Request $request, Invoice $invoice, InvoicePayment $payment): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        if ($payment->invoice_id !== $invoice->id) {
            abort(404, 'Data pembayaran tidak ditemukan pada invoice ini.');
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'method' => 'required|in:cash,transfer,bank_transfer,qris,giro,cheque',
            'receiving_account' => 'required|string|max:100',
            'reference_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ]);

        try {
            $errorMsg = null;

            DB::transaction(function () use ($invoice, $payment, $validated, &$errorMsg) {
                $lockedInvoice = Invoice::where('id', $invoice->id)->lockForUpdate()->firstOrFail();
                $lockedPayment = InvoicePayment::where('id', $payment->id)
                    ->where('invoice_id', $lockedInvoice->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $otherPaymentsTotal = round((float) InvoicePayment::where('invoice_id', $lockedInvoice->id)
                    ->where('id', '!=', $lockedPayment->id)
                    ->sum('amount'), 2);

                $newAmount = round((float) $validated['amount'], 2);
                $newPaidTotal = round($otherPaymentsTotal + $newAmount, 2);
                $invTotal = round((float) $lockedInvoice->grand_total, 2);

                if ($newPaidTotal > ($invTotal + 0.01)) {
                    $maxAllowed = max(0, round($invTotal - $otherPaymentsTotal, 2));
                    $errorMsg = 'Jumlah pembayaran melebihi total tagihan. Maksimal yang dapat diinput: Rp ' . number_format($maxAllowed, 0, ',', '.') . '.';
                    return;
                }

                $paymentUpdate = [
                    'amount' => $newAmount,
                    'payment_date' => $validated['payment_date'],
                    'method' => $validated['method'],
                    'receiving_account' => $validated['receiving_account'],
                    'reference_number' => $validated['reference_number'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ];

                if ($validated['method'] !== 'cash') {
                    $paymentUpdate['cash_received'] = null;
                    $paymentUpdate['change_amount'] = null;
                } elseif (abs((float) $lockedPayment->amount - $newAmount) > 0.001) {
                    $paymentUpdate['cash_received'] = $newAmount;
                    $paymentUpdate['change_amount'] = 0;
                }

                $lockedPayment->update($paymentUpdate);

                $outstandingAmount = max(0, round($invTotal - $newPaidTotal, 2));
                $newStatus = $lockedInvoice->status === 'cancelled'
                    ? 'cancelled'
                    : ($outstandingAmount <= 0.01 ? 'paid' : 'outstanding');

                $lockedInvoice->update([
                    'paid_amount' => $newPaidTotal,
                    'outstanding_amount' => $outstandingAmount,
                    'status' => $newStatus,
                ]);
            });

            if ($errorMsg !== null) {
                return back()->withInput()->with('error', $errorMsg);
            }

            return back()->with('status', 'Riwayat pembayaran ' . $payment->payment_number . ' berhasil diperbarui.');
        } catch (\Exception $e) {
            return back()->withInput()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memperbarui pembayaran piutang'));
        }
    }

    /**
     * Delete a specific AR payment record and recalculate invoice balances — strictly Super Admin only.
     */
    public function destroyPiutangPayment(Invoice $invoice, InvoicePayment $payment): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        if ($payment->invoice_id !== $invoice->id) {
            abort(404, 'Data pembayaran tidak ditemukan pada invoice ini.');
        }

        try {
            $deletedNumber = $payment->payment_number ?: $payment->id;

            DB::transaction(function () use ($invoice, $payment, $deletedNumber) {
                $lockedInvoice = Invoice::where('id', $invoice->id)->lockForUpdate()->firstOrFail();
                $lockedPayment = InvoicePayment::where('id', $payment->id)
                    ->where('invoice_id', $lockedInvoice->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $deletedAmount = round((float) $lockedPayment->amount, 2);
                $deletedMethod = $lockedPayment->method;
                $deletedDate = $lockedPayment->payment_date ? $lockedPayment->payment_date->format('Y-m-d') : null;

                $lockedPayment->delete();

                $newPaidTotal = round((float) InvoicePayment::where('invoice_id', $lockedInvoice->id)->sum('amount'), 2);
                $invTotal = round((float) $lockedInvoice->grand_total, 2);
                $outstandingAmount = max(0, round($invTotal - $newPaidTotal, 2));
                $newStatus = $lockedInvoice->status === 'cancelled'
                    ? 'cancelled'
                    : ($outstandingAmount <= 0.01 ? 'paid' : 'outstanding');

                $lockedInvoice->update([
                    'paid_amount' => $newPaidTotal,
                    'outstanding_amount' => $outstandingAmount,
                    'status' => $newStatus,
                ]);

                // If invoice is no longer fully paid, revert linked completed Sales Order(s) back to invoiced
                if ($newStatus !== 'paid') {
                    if ($lockedInvoice->salesOrder && $lockedInvoice->salesOrder->order_status === 'completed') {
                        $lockedInvoice->salesOrder->update(['order_status' => 'invoiced']);
                    }
                    $lockedInvoice->salesOrders()
                        ->where('order_status', 'completed')
                        ->update(['order_status' => 'invoiced']);
                }

                ActivityLogger::log('delete_payment', 'finance', $lockedInvoice, [
                    'payment_number' => $deletedNumber,
                    'deleted_amount' => $deletedAmount,
                    'method' => $deletedMethod,
                    'payment_date' => $deletedDate,
                    'new_paid_amount' => $newPaidTotal,
                    'new_outstanding_amount' => $outstandingAmount,
                    'new_status' => $newStatus,
                    'deleted_by' => auth()->user()?->name ?? 'Super Admin',
                ]);
            });

            return back()->with('status', 'Pelunasan piutang ' . $deletedNumber . ' berhasil dihapus dan sisa piutang telah dihitung ulang.');
        } catch (\Exception $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal menghapus pelunasan piutang'));
        }
    }

    /**
     * Update Accounts Payable (Hutang) — strictly Super Admin only.
     */
    public function updateHutang(Request $request, SupplierPO $supplierPo): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        $validated = $request->validate([
            'reference_number' => 'nullable|string|max:255',
            'order_date' => 'required|date',
            'due_date' => 'nullable|date',
            'total_amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string',
        ]);

        try {
            $errorMsg = null;

            DB::transaction(function () use ($supplierPo, $validated, &$errorMsg) {
                $lockedPo = SupplierPO::where('id', $supplierPo->id)->lockForUpdate()->firstOrFail();

                $paidAmount = round((float) ($lockedPo->paid_amount ?? 0), 2);
                $newTotal = round((float) $validated['total_amount'], 2);

                if ($newTotal < ($paidAmount - 0.01)) {
                    $errorMsg = 'Total tagihan (Rp ' . number_format($newTotal, 0, ',', '.') . ') tidak boleh lebih kecil dari jumlah yang sudah dibayar (Rp ' . number_format($paidAmount, 0, ',', '.') . ').';
                    return;
                }

                $outstandingAmount = max(0, round($newTotal - $paidAmount, 2));
                $paymentStatus = $outstandingAmount <= 0.01
                    ? 'paid'
                    : ($paidAmount > 0 ? 'partial' : 'unpaid');

                $lockedPo->update([
                    'reference_number' => $validated['reference_number'] ?? null,
                    'order_date' => $validated['order_date'],
                    'due_date' => $validated['due_date'] ?? null,
                    'total_amount' => $newTotal,
                    'outstanding_amount' => $outstandingAmount,
                    'payment_status' => $paymentStatus,
                    'notes' => $validated['notes'] ?? null,
                ]);
            });

            if ($errorMsg !== null) {
                return back()->withInput()->with('error', $errorMsg);
            }

            return back()->with('status', 'Data hutang ' . ($supplierPo->po_number ?: $supplierPo->id) . ' berhasil diperbarui.');
        } catch (\Exception $e) {
            return back()->withInput()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memperbarui data hutang'));
        }
    }

    /**
     * Update a specific AP payment record — strictly Super Admin only.
     */
    public function updateHutangPayment(Request $request, SupplierPO $supplierPo, SupplierPoPayment $payment): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        if ($payment->supplier_po_id !== $supplierPo->id) {
            abort(404, 'Data pembayaran tidak ditemukan pada hutang ini.');
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            'payment_method' => 'required|in:cash,transfer,qris,cheque',
            'bank_name' => 'nullable|string|max:100',
            'reference_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ]);

        try {
            $errorMsg = null;

            DB::transaction(function () use ($supplierPo, $payment, $validated, &$errorMsg) {
                $lockedPo = SupplierPO::where('id', $supplierPo->id)->lockForUpdate()->firstOrFail();
                $lockedPayment = SupplierPoPayment::where('id', $payment->id)
                    ->where('supplier_po_id', $lockedPo->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $otherPaymentsTotal = round((float) SupplierPoPayment::where('supplier_po_id', $lockedPo->id)
                    ->where('id', '!=', $lockedPayment->id)
                    ->sum('amount'), 2);

                $newAmount = round((float) $validated['amount'], 2);
                $newPaidTotal = round($otherPaymentsTotal + $newAmount, 2);
                $poTotal = round((float) $lockedPo->total_amount, 2);

                if ($newPaidTotal > ($poTotal + 0.01)) {
                    $maxAllowed = max(0, round($poTotal - $otherPaymentsTotal, 2));
                    $errorMsg = 'Jumlah pembayaran melebihi total tagihan. Maksimal yang dapat diinput: Rp ' . number_format($maxAllowed, 0, ',', '.') . '.';
                    return;
                }

                $lockedPayment->update([
                    'amount' => $newAmount,
                    'payment_date' => $validated['payment_date'],
                    'payment_method' => $validated['payment_method'],
                    'bank_name' => $validated['bank_name'] ?? null,
                    'reference_number' => $validated['reference_number'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]);

                $outstandingAmount = max(0, round($poTotal - $newPaidTotal, 2));
                $paymentStatus = $outstandingAmount <= 0.01
                    ? 'paid'
                    : ($newPaidTotal > 0 ? 'partial' : 'unpaid');

                $lockedPo->update([
                    'paid_amount' => $newPaidTotal,
                    'outstanding_amount' => $outstandingAmount,
                    'payment_status' => $paymentStatus,
                ]);
            });

            if ($errorMsg !== null) {
                return back()->withInput()->with('error', $errorMsg);
            }

            return back()->with('status', 'Riwayat pembayaran ' . $payment->payment_number . ' berhasil diperbarui.');
        } catch (\Exception $e) {
            return back()->withInput()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memperbarui pembayaran hutang'));
        }
    }

    /**
     * Delete a specific AP payment record and recalculate PO balances — strictly Super Admin only.
     */
    public function destroyHutangPayment(SupplierPO $supplierPo, SupplierPoPayment $payment): RedirectResponse
    {
        $this->authorizeSuperAdmin();

        if ($payment->supplier_po_id !== $supplierPo->id) {
            abort(404, 'Data pembayaran tidak ditemukan pada hutang ini.');
        }

        try {
            $deletedNumber = $payment->payment_number ?: ('AP-' . $payment->id);

            DB::transaction(function () use ($supplierPo, $payment, $deletedNumber) {
                $lockedPo = SupplierPO::where('id', $supplierPo->id)->lockForUpdate()->firstOrFail();
                $lockedPayment = SupplierPoPayment::where('id', $payment->id)
                    ->where('supplier_po_id', $lockedPo->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $deletedAmount = round((float) $lockedPayment->amount, 2);
                $deletedMethod = $lockedPayment->payment_method;
                $deletedDate = $lockedPayment->payment_date ? $lockedPayment->payment_date->format('Y-m-d') : null;

                $lockedPayment->delete();

                $newPaidTotal = round((float) SupplierPoPayment::where('supplier_po_id', $lockedPo->id)->sum('amount'), 2);
                $poTotal = round((float) $lockedPo->total_amount, 2);
                $outstandingAmount = max(0, round($poTotal - $newPaidTotal, 2));
                $paymentStatus = $outstandingAmount <= 0.01
                    ? 'paid'
                    : ($newPaidTotal > 0 ? 'partial' : 'unpaid');

                $lockedPo->update([
                    'paid_amount' => $newPaidTotal,
                    'outstanding_amount' => $outstandingAmount,
                    'payment_status' => $paymentStatus,
                ]);

                ActivityLogger::log('delete_payment', 'supplier_po', $lockedPo, [
                    'payment_number' => $deletedNumber,
                    'deleted_amount' => $deletedAmount,
                    'payment_method' => $deletedMethod,
                    'payment_date' => $deletedDate,
                    'new_paid_amount' => $newPaidTotal,
                    'new_outstanding_amount' => $outstandingAmount,
                    'payment_status' => $paymentStatus,
                    'deleted_by' => auth()->user()?->name ?? 'Super Admin',
                ]);
            });

            return back()->with('status', 'Pelunasan hutang ' . $deletedNumber . ' berhasil dihapus dan sisa hutang telah dihitung ulang.');
        } catch (\Exception $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal menghapus pelunasan hutang'));
        }
    }

    /**
     * Record a Payment / Pelunasan
     */
    public function storePayment(Request $request): RedirectResponse
    {
        if (!$request->user()?->canConfirmPayment()) {
            abort(403, 'Hanya tim Finance atau Admin yang berwenang mengonfirmasi pembayaran.');
        }

        // Support both payment_method and method fields from frontend forms
        if (!$request->has('payment_method') && $request->has('method')) {
            $request->merge(['payment_method' => $request->input('method')]);
        }

        // Normalize legacy aliases before strict whitelist validation
        $rawMethod = strtolower(trim((string) $request->input('payment_method', '')));
        if ($rawMethod === 'transfer') {
            $request->merge(['payment_method' => 'transfer_bank']);
        } elseif ($rawMethod === 'cheque') {
            $request->merge(['payment_method' => 'giro']);
        } elseif ($rawMethod !== '') {
            $request->merge(['payment_method' => $rawMethod]);
        }

        if (!$request->has('id') && $request->has('supplier_po_id')) {
            $request->merge([
                'id' => $request->input('supplier_po_id'),
                'type' => 'ap'
            ]);
        }

        if (!$request->has('id') && $invoiceId = $request->route('invoice')) {
            $request->merge([
                'id' => is_object($invoiceId) ? $invoiceId->id : $invoiceId,
                'type' => 'ar'
            ]);
        }

        if (!$request->has('type') && $request->has('id')) {
            $request->merge(['type' => 'ar']);
        }

        $request->validate([
            'type' => 'required|in:ar,ap',
            'id' => 'required',
            'amount' => 'required|numeric|min:0|max:9999999999999.99',
            'rounding_type' => 'nullable|in:none,underpayment,overpayment',
            'rounding_amount' => 'nullable|numeric|min:0|max:9999999999999.99',
            'payment_date' => 'required|date',
            'payment_method' => 'required|in:cash,transfer_bank,qris,giro',
            'receiving_account' => 'required_if:type,ar|nullable|in:js,sjb,bca_sjb,mandiri_sjb,bca_js,mandiri_js',
            'bank_name' => 'nullable|string|max:255',
            'bank_account_number' => 'nullable|string|max:255',
            'giro_number' => 'nullable|string|max:255',
            'giro_due_date' => 'nullable|date',
            'giro_status' => 'nullable|in:pending,cleared,rejected',
            'reference_number' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ], [
            'payment_method.required' => 'Pilih metode pembayaran terlebih dahulu.',
            'payment_method.in' => 'Metode pembayaran tidak valid. Pilih Cash, Transfer Bank, QRIS, atau Giro.',
            'receiving_account.required_if' => 'Pilih kas / rekening penerimaan terlebih dahulu.',
        ]);

        $type = $request->type;
        $id = $request->id;
        $rawInputAmount = (string) $request->input('amount');
        $amount = round((float) $request->amount, 2);
        $roundingType = $request->input('rounding_type', 'none') ?: 'none';
        $roundingAmount = round((float) ($request->input('rounding_amount') ?? 0), 2);
        if ($roundingType === 'none') {
            $roundingAmount = 0.0;
        }

        if ($type === 'ar') {
            $invoice = Invoice::findOrFail($id);
            if ($invoice->status === 'cancelled' || !empty($invoice->merged_into_invoice_id)) {
                return back()->with('error', 'Invoice ini sudah dibatalkan atau dialihkan.');
            }
            if ((float) $invoice->outstanding_amount <= 0 || $invoice->status === 'paid') {
                return back()->with('error', 'Invoice ini sudah lunas.');
            }
            $preSettlement = InvoicePayment::calculateCashSettlement(
                $rawInputAmount,
                (string) $invoice->outstanding_amount,
                (string) $request->payment_method,
                $roundingType,
                (string) $roundingAmount
            );
            if (bccomp($preSettlement['settled_delta'], '0.00', 2) <= 0) {
                return back()->withInput()->with('error', 'Nominal bayar atau penghapusan selisih pembulatan harus lebih dari 0.');
            }
            if ($preSettlement['exceeds_limit']) {
                return back()->withInput()->with('error', 'Jumlah pembayaran melebihi sisa piutang (Rp ' . number_format((float) $invoice->outstanding_amount, 2, ',', '.') . ').');
            }
        } else {
            $apEffectiveSettlement = $roundingType === 'underpayment'
                ? round($amount + $roundingAmount, 2)
                : $amount;
            if ($apEffectiveSettlement <= 0 && round((float) ($request->input('additional_discount') ?? 0), 2) <= 0) {
                return back()->withInput()->with('error', 'Nominal pembayaran atau penghapusan selisih harus lebih dari 0.');
            }
            $po = SupplierPO::find($id);
            $extraDiscount = round((float) ($request->input('additional_discount') ?? 0), 2);
            if ($extraDiscount < 0) {
                return back()->with('error', 'Diskon tambahan tidak boleh bernilai negatif.');
            }
            if ($po) {
                $currentOutstanding = $po->outstanding_amount !== null
                    ? (float) $po->outstanding_amount
                    : max(0, (float) $po->total_amount - (float) ($po->paid_amount ?? 0));

                if ($po->payment_status === 'paid' || $currentOutstanding <= 0.001) {
                    return back()->with('error', 'Tagihan Supplier PO ini sudah lunas.');
                }

                if ($extraDiscount > ($currentOutstanding + 0.01)) {
                    return back()->with('error', 'Diskon tambahan (Rp ' . number_format($extraDiscount, 0, ',', '.') . ') melebihi sisa hutang (Rp ' . number_format($currentOutstanding, 0, ',', '.') . ').');
                }

                $netOutstandingAfterDiscount = max(0, round($currentOutstanding - $extraDiscount, 2));
                $maxAllowedAp = $roundingType === 'overpayment'
                    ? round($netOutstandingAfterDiscount + $roundingAmount, 2)
                    : $netOutstandingAfterDiscount;
                if ($apEffectiveSettlement > ($maxAllowedAp + 0.05)) {
                    return back()->with('error', 'Jumlah pembayaran (Rp ' . number_format($apEffectiveSettlement, 2, ',', '.') . ') melebihi sisa hutang setelah diskon tambahan (Rp ' . number_format($netOutstandingAfterDiscount, 2, ',', '.') . ').');
                }
            } else {
                $purchase = SupplierPurchaseHistory::findOrFail($id);
                if ($purchase->status === 'paid') {
                    return back()->with('error', 'Tagihan ini sudah lunas.');
                }
            }
        }

        try {
            $statusMessage = 'Pelunasan berhasil disimpan.';
            DB::beginTransaction();

            if ($type === 'ar') {
                // Row-level lock untuk mencegah race condition / double payment
                $invoice = Invoice::query()->where('id', $id)->lockForUpdate()->firstOrFail();
                if ((float) $invoice->outstanding_amount <= 0 || $invoice->status === 'paid') {
                    DB::rollBack();
                    return back()->with('error', 'Invoice ini sudah lunas.');
                }

                $method = $request->payment_method;
                $settlement = InvoicePayment::calculateCashSettlement(
                    $rawInputAmount,
                    (string) $invoice->outstanding_amount,
                    (string) $method,
                    $roundingType,
                    (string) $roundingAmount
                );

                if ($settlement['exceeds_limit']) {
                    DB::rollBack();
                    return back()->withInput()->with('error', 'Jumlah pembayaran melebihi sisa piutang (Rp ' . number_format((float) $invoice->outstanding_amount, 2, ',', '.') . ').');
                }

                $bookedAmount = $settlement['booked_amount'];
                $settledDelta = $settlement['settled_delta'];
                $cashReceived = $settlement['cash_received'];
                $changeAmount = $settlement['change_amount'];

                $grandTotalDec = number_format((float) $invoice->grand_total, 2, '.', '');
                $paidCandidate = bcadd(number_format((float) $invoice->paid_amount, 2, '.', ''), $settledDelta, 2);
                $paidDec = bccomp($paidCandidate, $grandTotalDec, 2) > 0 ? $grandTotalDec : $paidCandidate;
                $outstandingDec = bcsub($grandTotalDec, $paidDec, 2);
                if (bccomp($outstandingDec, '0.01', 2) <= 0) {
                    $outstandingDec = '0.00';
                    $paidDec = $grandTotalDec;
                }
                $status = bccomp($outstandingDec, '0.00', 2) <= 0 ? 'paid' : 'partial';

                $invoice->update([
                    'paid_amount' => $paidDec,
                    'outstanding_amount' => $outstandingDec,
                    'status' => $status,
                ]);

                // Update SalesOrder status if fully paid
                if ($status === 'paid' && $invoice->salesOrder) {
                    $invoice->salesOrder->update(['order_status' => 'completed']);
                }

                [$resolvedAccount, $resolvedBank] = self::resolveReceivingAccountAndBank(
                    $request->receiving_account,
                    $request->bank_name,
                    $method
                );

                $paymentNotes = trim((string) ($request->notes ?? ''));
                if ($roundingType === 'underpayment' && $roundingAmount > 0) {
                    $tag = '[Penghapusan Selisih / Pembulatan Kekurangan: Rp ' . number_format($roundingAmount, 2, ',', '.') . ']';
                    $paymentNotes = $paymentNotes !== '' ? ($paymentNotes . ' ' . $tag) : $tag;
                } elseif ($roundingType === 'overpayment' && $roundingAmount > 0) {
                    $tag = '[Kelebihan Bayar / Pembulatan: Rp ' . number_format($roundingAmount, 2, ',', '.') . ']';
                    $paymentNotes = $paymentNotes !== '' ? ($paymentNotes . ' ' . $tag) : $tag;
                }

                $payment = InvoicePayment::create([
                    'invoice_id' => $invoice->id,
                    'payment_number' => InvoicePayment::generatePaymentNumber(),
                    'payment_date' => $request->payment_date,
                    'method' => $method,
                    'receiving_account' => $resolvedAccount,
                    'bank_name' => $resolvedBank,
                    'giro_number' => $method === 'giro' ? ($request->giro_number ?: $request->reference_number) : null,
                    'giro_due_date' => $method === 'giro' ? $request->giro_due_date : null,
                    'giro_status' => $method === 'giro' ? ($request->giro_status ?: 'pending') : null,
                    'amount' => $bookedAmount,
                    'cash_received' => $cashReceived,
                    'change_amount' => $changeAmount,
                    'reference_number' => $request->reference_number ?: ($method === 'giro' ? $request->giro_number : null),
                    'notes' => $paymentNotes !== '' ? $paymentNotes : null,
                ]);

                if ($changeAmount !== null && bccomp($changeAmount, '0.00', 2) > 0) {
                    $statusMessage = 'Pelunasan tunai berhasil disimpan. Uang diterima Rp '
                        . number_format((float) $cashReceived, 0, ',', '.')
                        . ', kembalian Rp '
                        . number_format((float) $changeAmount, 0, ',', '.')
                        . '.';
                }

                ActivityLogger::log('payment', 'finance', $invoice, [
                    'payment_number' => $payment->payment_number,
                    'method' => $method,
                    'receiving_account' => $request->receiving_account,
                    'amount' => (float) $bookedAmount,
                    'cash_received' => $cashReceived !== null ? (float) $cashReceived : null,
                    'change_amount' => $changeAmount !== null ? (float) $changeAmount : null,
                    'status' => $status,
                    'confirmed_by' => auth()->user()?->name ?? 'Finance',
                ]);

            } else {
                // type === 'ap' (Hutang ke Supplier)
                if ($po) {
                    $lockedPo = SupplierPO::where('id', $po->id)->lockForUpdate()->firstOrFail();
                    $extraDiscount = round((float) ($request->input('additional_discount') ?? 0), 2);
                    $updatedAdditionalDiscount = round((float) ($lockedPo->additional_discount ?? 0) + $extraDiscount, 2);
                    $updatedTotalAmount = max(0, round((float) $lockedPo->total_amount - $extraDiscount, 2));

                    $apSettledDelta = $roundingType === 'underpayment'
                        ? round($amount + $roundingAmount, 2)
                        : min($amount, max(0, round($updatedTotalAmount - (float) ($lockedPo->paid_amount ?? 0), 2)));

                    $newPaid = round(min($updatedTotalAmount, (float) ($lockedPo->paid_amount ?? 0) + $apSettledDelta), 2);
                    $newOutstanding = max(0, round($updatedTotalAmount - $newPaid, 2));
                    if ($newOutstanding <= 0.05) {
                        $newOutstanding = 0.0;
                        $newPaid = $updatedTotalAmount;
                    }
                    $paymentStatus = $newOutstanding <= 0 ? 'paid' : 'partial';

                    $lockedPo->update([
                        'additional_discount' => $updatedAdditionalDiscount,
                        'total_amount' => $updatedTotalAmount,
                        'paid_amount' => $newPaid,
                        'outstanding_amount' => $newOutstanding,
                        'payment_status' => $paymentStatus,
                    ]);
                    $po = $lockedPo;

                    $method = $request->payment_method;
                    if ($method === 'transfer') $method = 'transfer_bank';
                    if ($method === 'cheque') $method = 'giro';
                    if ($method === 'cash') $method = 'cash';

                    $apNotes = trim((string) ($request->notes ?? ''));
                    if ($roundingType === 'underpayment' && $roundingAmount > 0) {
                        $tag = '[Penghapusan Selisih / Pembulatan Kekurangan: Rp ' . number_format($roundingAmount, 2, ',', '.') . ']';
                        $apNotes = $apNotes !== '' ? ($apNotes . ' ' . $tag) : $tag;
                    } elseif ($roundingType === 'overpayment' && $roundingAmount > 0) {
                        $tag = '[Kelebihan Bayar / Pembulatan: Rp ' . number_format($roundingAmount, 2, ',', '.') . ']';
                        $apNotes = $apNotes !== '' ? ($apNotes . ' ' . $tag) : $tag;
                    }

                    $paymentData = [
                        'supplier_po_id' => $po->id,
                        'payment_number' => SupplierPoPayment::generatePaymentNumber(),
                        'payment_date' => $request->payment_date,
                        'amount' => $amount,
                        'payment_method' => $method,
                        'bank_name' => $request->bank_name,
                        'bank_account_number' => $request->bank_account_number,
                        'reference_number' => $request->reference_number ?: $request->giro_number,
                        'notes' => $apNotes !== '' ? $apNotes : null,
                        'created_by' => auth()->id(),
                    ];

                    try {
                        $apPayment = SupplierPoPayment::create($paymentData);
                    } catch (\Illuminate\Database\QueryException $e) {
                        // Fallback jika kolom created_by di production belum di-alter ke string
                        if (str_contains($e->getMessage(), 'created_by') || (string)$e->getCode() === '1366' || str_contains($e->getMessage(), '1366')) {
                            $paymentData['created_by'] = null;
                            $apPayment = SupplierPoPayment::create($paymentData);
                        } else {
                            throw $e;
                        }
                    }

                    ActivityLogger::log('payment', 'supplier_po', $po, [
                        'payment_id' => $apPayment->id,
                        'amount' => $amount,
                        'payment_method' => $method,
                        'outstanding_amount' => $newOutstanding,
                        'payment_status' => $paymentStatus,
                    ]);
                } else {
                    $purchase->update([
                        'status' => 'paid',
                        'notes' => trim(($purchase->notes ?? '') . " | Lunas via {$request->payment_method} tgl {$request->payment_date} (" . number_format($amount, 0, ',', '.') . ")"),
                    ]);

                    ActivityLogger::log('payment', 'supplier_purchase', $purchase, [
                        'amount' => $amount,
                        'status' => 'paid',
                    ]);
                }
            }

            DB::commit();
            return back()->with('status', $statusMessage);

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memproses pelunasan'));
        }
    }

    /**
     * Financial Reports (Piutang AR & Hutang AP + Pelunasan)
     */
    public function report(Request $request)
    {
        $reportData = $this->buildSettlementReportData($request, false);
        return view('finance.report', $reportData);
    }

    /**
     * Print PDF Laporan Pelunasan Piutang (AR) & Hutang (AP)
     */
    public function printReport(Request $request)
    {
        $reportData = $this->buildSettlementReportData($request, true);
        $type = $reportData['reportType'];
        $reportData['type'] = $type;
        $reportData['printedBy'] = auth()->user()?->name ?? 'Finance';
        $reportData['printedAt'] = now();

        $pdf = Pdf::loadView('finance.pdf.settlement-report', $reportData);
        $pdf->setPaper('a4', 'portrait');

        $suffix = match ($type) {
            'ar' => 'Piutang-AR',
            'ap' => 'Hutang-AP',
            default => 'Piutang-dan-Hutang',
        };
        $filename = 'Laporan-Keuangan-' . $suffix . '-' . now()->format('Ymd') . '.pdf';

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    /**
     * Print PDF Bukti Pelunasan Hutang Supplier (AP) per Supplier PO
     */
    public function printApReceipt(Request $request, SupplierPO $supplierPo)
    {
        $supplierPo->load([
            'supplier',
            'items.supplierProduct',
            'payments' => fn ($q) => $q->with('user')->orderBy('payment_date')->orderBy('id'),
        ]);

        if ($request->query('scope') !== 'single') {
            $batchPayment = $supplierPo->payments->reverse()->first(function (SupplierPoPayment $p) {
                return !empty($p->batch_code)
                    && SupplierPoPayment::where('batch_code', $p->batch_code)->count() > 1;
            });
            if ($batchPayment) {
                return $this->printApBatchReceipt($request, (string) $batchPayment->batch_code);
            }
        }

        $pdf = Pdf::loadView('finance.pdf.ap-payment-receipt', [
            'supplierPo' => $supplierPo,
            'payments' => $supplierPo->payments,
            'printedBy' => auth()->user()?->name ?? 'Finance',
            'printedAt' => now(),
        ]);

        $pdf->setPaper('a4', 'portrait');
        $safePo = str_replace(['/', '\\'], '-', $supplierPo->po_number ?? $supplierPo->id);
        $filename = 'Bukti-Pelunasan-Hutang-' . $safePo . '.pdf';

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    /**
     * Print PDF Bukti Pelunasan Hutang Gabungan (1 dokumen untuk 1x Transfer beberapa PO sekaligus)
     */
    public function printApBatchReceipt(Request $request, string $batchCode)
    {
        $cleanBatch = preg_replace('/[^A-Za-z0-9\-_]/', '', trim($batchCode));
        if ($cleanBatch === '') {
            abort(404, 'Kode batch pelunasan hutang tidak valid.');
        }

        $payments = SupplierPoPayment::query()
            ->with(['supplierPo.supplier', 'user'])
            ->where('batch_code', $cleanBatch)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();

        if ($payments->isEmpty()) {
            abort(404, 'Bukti pelunasan hutang gabungan tidak ditemukan.');
        }

        $pdf = Pdf::loadView('finance.pdf.ap-batch-payment-receipt', [
            'batchCode' => $cleanBatch,
            'payments' => $payments,
            'printedBy' => auth()->user()?->name ?? 'Finance',
            'printedAt' => now(),
        ]);

        $pdf->setPaper('a4', 'portrait');
        $filename = 'Bukti-Pelunasan-Hutang-Gabungan-' . $cleanBatch . '.pdf';

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }

    /**
     * Helper agregasi data laporan pelunasan Piutang (AR) & Hutang (AP)
     */
    private function buildSettlementReportData(Request $request, bool $forPrint = false): array
    {
        $reportType = in_array($request->query('type'), ['all', 'ar', 'ap'], true)
            ? (string) $request->query('type')
            : 'all';

        $startDate = null;
        if ($request->filled('start_date')) {
            try {
                $startDate = \Carbon\Carbon::parse((string) $request->query('start_date'))->toDateString();
            } catch (\Throwable $e) {
                $startDate = null;
            }
        }

        $endDate = null;
        if ($request->filled('end_date')) {
            try {
                $endDate = \Carbon\Carbon::parse((string) $request->query('end_date'))->toDateString();
            } catch (\Throwable $e) {
                $endDate = null;
            }
        }

        $rawEntity = strtolower(trim((string) ($request->query('entity') ?? '')));
        $entity = in_array($rawEntity, ['js', 'sjb', 'sjb_pajak', 'sjb_non_pajak'], true) ? $rawEntity : null;
        $entityLabel = match ($entity) {
            'js' => 'JS (Jaya Sakti)',
            'sjb' => 'SJB (Semua)',
            'sjb_pajak' => 'SJB Pajak (PPN)',
            'sjb_non_pajak' => 'SJB Non Pajak',
            default => null,
        };

        $rawPaymentGroup = strtolower(trim((string) ($request->query('payment_group') ?? $request->query('method') ?? '')));
        if ($rawPaymentGroup === 'bca') {
            $rawPaymentGroup = 'tf_bca';
        } elseif ($rawPaymentGroup === 'mandiri') {
            $rawPaymentGroup = 'tf_mandiri';
        }
        $allowedPaymentGroups = ['tf_bca', 'tf_mandiri', 'qris', 'cash', 'giro', 'transfer_js', 'transfer_sjb'];
        $paymentGroup = in_array($rawPaymentGroup, $allowedPaymentGroups, true) ? $rawPaymentGroup : null;

        $methodLabels = [
            'tf_bca' => 'TF BCA',
            'tf_mandiri' => 'TF MANDIRI',
            'qris' => 'QRIS',
            'cash' => 'CASH',
            'giro' => 'GIRO',
            'transfer_js' => 'Transfer JS (BCA JS / Mandiri JS)',
            'transfer_sjb' => 'Transfer SJB (BCA SJB / Mandiri SJB)',
        ];
        $paymentGroupLabel = $paymentGroup ? ($methodLabels[$paymentGroup] ?? null) : null;

        $rawUserId = trim((string) ($request->query('user_id') ?? ''));
        $selectedUser = $rawUserId !== '' ? \App\Models\User::find($rawUserId) : null;
        $userId = $selectedUser?->id;
        $userLabel = $selectedUser?->name;
        $users = $forPrint ? collect() : \App\Models\User::orderBy('name')->get(['id', 'name', 'role']);
        $hasArCreatedBy = \Illuminate\Support\Facades\Schema::hasColumn('invoice_payments', 'created_by');
        $hasApCreatedBy = \Illuminate\Support\Facades\Schema::hasColumn('supplier_po_payments', 'created_by');

        $rawInvoiceNumber = $request->query('invoice_number') ?? $request->query('no_faktur') ?? '';
        $invoiceNumber = is_scalar($rawInvoiceNumber)
            ? mb_substr(trim((string) $rawInvoiceNumber), 0, 200)
            : '';
        $invoiceTerms = $invoiceNumber !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $invoiceNumber)), static fn (string $v): bool => $v !== ''))
            : [];

        $applyArInvoiceFilter = static function ($query) use ($invoiceTerms): void {
            $query->where(function ($q) use ($invoiceTerms) {
                foreach ($invoiceTerms as $term) {
                    $q->orWhere('invoice_number', 'like', "%{$term}%")
                      ->orWhere('faktur_number', 'like', "%{$term}%")
                      ->orWhere('transferred_from_invoice_number', 'like', "%{$term}%")
                      ->orWhere('transferred_from_invoice_numbers', 'like', "%{$term}%");
                }
            });
        };

        $applyApInvoiceFilter = static function ($query) use ($invoiceTerms): void {
            $query->where(function ($q) use ($invoiceTerms) {
                foreach ($invoiceTerms as $term) {
                    $q->orWhere('po_number', 'like', "%{$term}%")
                      ->orWhere('reference_number', 'like', "%{$term}%")
                      ->orWhere('faktur_pajak_number', 'like', "%{$term}%");
                }
            });
        };

        $applyArEntityToInvoiceQuery = static function ($query) use ($entity): void {
            if ($entity === 'sjb') {
                $query->whereIn('tax_type', ['sjb_pajak', 'sjb_non_pajak']);
            } elseif (in_array($entity, ['js', 'sjb_pajak', 'sjb_non_pajak'], true)) {
                $query->where('tax_type', $entity);
            }
        };

        $applyApNonJsBankFilter = static function ($query): void {
            $query->where(function ($sq) {
                $sq->whereNull('bank_name')
                   ->orWhere('bank_name', 'like', '%SJB%')
                   ->orWhere('bank_name', 'not like', '%JS%');
            });
        };

        $driver = DB::connection()->getDriverName();
        $invoiceMonthExpr = $driver === 'sqlite'
            ? "strftime('%Y-%m', invoice_date)"
            : "DATE_FORMAT(invoice_date, '%Y-%m')";
        $poMonthExpr = $driver === 'sqlite'
            ? "strftime('%Y-%m', order_date)"
            : "DATE_FORMAT(order_date, '%Y-%m')";

        // Monthly AR report summaries (exclude cancelled/merged)
        $arMonthlyQuery = Invoice::selectRaw("{$invoiceMonthExpr} as month, SUM(grand_total) as total_billing, SUM(paid_amount) as total_collected, SUM(outstanding_amount) as total_outstanding")
            ->whereNotNull('invoice_date')
            ->where('status', '!=', 'cancelled')
            ->whereNull('merged_into_invoice_id');

        if ($startDate) {
            $arMonthlyQuery->whereDate('invoice_date', '>=', $startDate);
        }
        if ($endDate) {
            $arMonthlyQuery->whereDate('invoice_date', '<=', $endDate);
        }
        if ($entity) {
            $applyArEntityToInvoiceQuery($arMonthlyQuery);
        }
        if ($userId) {
            $arMonthlyQuery->where(function ($q) use ($userId, $hasArCreatedBy) {
                $q->whereHas('salesOrder', fn ($sq) => $sq->where('created_by', $userId));
                if ($hasArCreatedBy) {
                    $q->orWhereHas('payments', fn ($pq) => $pq->where('created_by', $userId));
                }
            });
        }
        if (!empty($invoiceTerms)) {
            $applyArInvoiceFilter($arMonthlyQuery);
        }

        $arMonthly = $reportType === 'ap'
            ? collect()
            : $arMonthlyQuery
                ->groupBy('month')
                ->orderBy('month', 'desc')
                ->get();

        // Detailed AR Payments (Pelunasan Piutang)
        $arPaymentsQuery = InvoicePayment::query()
            ->with($hasArCreatedBy ? ['invoice.salesOrder.creator', 'user'] : ['invoice.salesOrder.creator'])
            ->latest('payment_date')
            ->latest('id');

        if ($startDate) {
            $arPaymentsQuery->whereDate('payment_date', '>=', $startDate);
        }
        if ($endDate) {
            $arPaymentsQuery->whereDate('payment_date', '<=', $endDate);
        }
        if ($entity) {
            $arPaymentsQuery->whereHas('invoice', $applyArEntityToInvoiceQuery);
        }
        if ($paymentGroup) {
            if ($paymentGroup === 'cash') {
                $arPaymentsQuery->where('method', 'cash');
            } elseif ($paymentGroup === 'qris') {
                $arPaymentsQuery->where('method', 'qris');
            } elseif ($paymentGroup === 'giro') {
                $arPaymentsQuery->whereIn('method', ['giro', 'cheque']);
            } elseif ($paymentGroup === 'tf_bca') {
                $arPaymentsQuery->whereIn('method', ['transfer', 'transfer_bank', 'bank_transfer'])
                    ->where(function ($bq) {
                        $bq->where('bank_name', 'like', '%BCA%')
                           ->orWhereIn('receiving_account', ['bca_sjb', 'bca_js']);
                    });
            } elseif ($paymentGroup === 'tf_mandiri') {
                $arPaymentsQuery->whereIn('method', ['transfer', 'transfer_bank', 'bank_transfer'])
                    ->where(function ($bq) {
                        $bq->where('bank_name', 'like', '%MANDIRI%')
                           ->orWhereIn('receiving_account', ['mandiri_sjb', 'mandiri_js']);
                    });
            } elseif ($paymentGroup === 'transfer_js') {
                $arPaymentsQuery->whereIn('method', ['transfer', 'transfer_bank', 'bank_transfer'])
                    ->where(function ($bq) {
                        $bq->whereIn('receiving_account', ['js', 'bca_js', 'mandiri_js'])
                           ->orWhere(function ($jq) {
                               $jq->where('bank_name', 'like', '%JS%')
                                  ->where('bank_name', 'not like', '%SJB%');
                           });
                    });
            } elseif ($paymentGroup === 'transfer_sjb') {
                $arPaymentsQuery->whereIn('method', ['transfer', 'transfer_bank', 'bank_transfer'])
                    ->where(function ($bq) {
                        $bq->whereIn('receiving_account', ['sjb', 'bca_sjb', 'mandiri_sjb'])
                           ->orWhere('bank_name', 'like', '%SJB%');
                    });
            }
        }
        if ($userId) {
            if ($hasArCreatedBy) {
                $arPaymentsQuery->where(function ($q) use ($userId) {
                    $q->where('created_by', $userId)
                      ->orWhere(function ($fb) use ($userId) {
                          $fb->whereNull('created_by')
                             ->whereHas('invoice.salesOrder', fn ($sq) => $sq->where('created_by', $userId));
                      });
                });
            } else {
                $arPaymentsQuery->whereHas('invoice.salesOrder', fn ($sq) => $sq->where('created_by', $userId));
            }
        }
        if (!empty($invoiceTerms)) {
            $arPaymentsQuery->whereHas('invoice', $applyArInvoiceFilter);
        }

        if ($reportType === 'ap') {
            $arPaymentsCount = 0;
            $arPaymentsTotal = 0.0;
            $arPayments = $forPrint
                ? collect()
                : new \Illuminate\Pagination\LengthAwarePaginator(collect(), 0, 25, 1, ['pageName' => 'ar_page']);
        } else {
            $arAgg = (clone $arPaymentsQuery)
                ->reorder()
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount), 0) as total_amount')
                ->first();
            $arPaymentsCount = (int) ($arAgg->cnt ?? 0);
            $arPaymentsTotal = round((float) ($arAgg->total_amount ?? 0), 2);

            $arPayments = $forPrint
                ? $arPaymentsQuery->reorder()->orderBy('payment_date', 'asc')->orderBy('id', 'asc')->get()
                : $arPaymentsQuery->paginate(25, ['*'], 'ar_page')->withQueryString();
        }

        // Monthly AP report summaries from SupplierPO
        $apMonthlyQuery = SupplierPO::selectRaw("{$poMonthExpr} as month, SUM(total_amount) as total_purchase, SUM(COALESCE(paid_amount, 0)) as total_paid")
            ->whereNotNull('order_date')
            ->where('status', '!=', 'cancelled');

        if ($startDate) {
            $apMonthlyQuery->whereDate('order_date', '>=', $startDate);
        }
        if ($endDate) {
            $apMonthlyQuery->whereDate('order_date', '<=', $endDate);
        }
        if ($entity) {
            if ($entity === 'js') {
                $apMonthlyQuery->whereHas('payments', function ($pq) {
                    $pq->where('bank_name', 'like', '%JS%')->where('bank_name', 'not like', '%SJB%');
                });
            } elseif ($entity === 'sjb') {
                $apMonthlyQuery->where(function ($sq) use ($applyApNonJsBankFilter) {
                    $sq->whereDoesntHave('payments')
                       ->orWhereHas('payments', $applyApNonJsBankFilter);
                });
            } elseif ($entity === 'sjb_pajak') {
                $apMonthlyQuery->where(function ($tq) {
                    $tq->where('tax_type', 'pajak')->orWhere('tax_amount', '>', 0);
                })->where(function ($sq) use ($applyApNonJsBankFilter) {
                    $sq->whereDoesntHave('payments')
                       ->orWhereHas('payments', $applyApNonJsBankFilter);
                });
            } elseif ($entity === 'sjb_non_pajak') {
                $apMonthlyQuery->where('tax_type', '!=', 'pajak')
                    ->where(function ($tq) {
                        $tq->whereNull('tax_amount')->orWhere('tax_amount', '<=', 0);
                    })
                    ->where(function ($sq) use ($applyApNonJsBankFilter) {
                        $sq->whereDoesntHave('payments')
                           ->orWhereHas('payments', $applyApNonJsBankFilter);
                    });
            }
        }
        if ($userId && $hasApCreatedBy) {
            $apMonthlyQuery->whereHas('payments', fn ($pq) => $pq->where('created_by', $userId));
        }
        if (!empty($invoiceTerms)) {
            $applyApInvoiceFilter($apMonthlyQuery);
        }

        $apMonthly = $reportType === 'ar'
            ? collect()
            : $apMonthlyQuery
                ->groupBy('month')
                ->orderBy('month', 'desc')
                ->get();

        if ($reportType !== 'ar' && $apMonthly->isEmpty() && SupplierPO::count() === 0) {
            $purchaseMonthExpr = $driver === 'sqlite'
                ? "strftime('%Y-%m', purchase_date)"
                : "DATE_FORMAT(purchase_date, '%Y-%m')";

            $apMonthly = SupplierPurchaseHistory::selectRaw("{$purchaseMonthExpr} as month, SUM(total_amount) as total_purchase, SUM(CASE WHEN status = 'paid' THEN total_amount ELSE 0 END) as total_paid")
                ->whereNotNull('purchase_date')
                ->when($startDate, fn ($q) => $q->whereDate('purchase_date', '>=', $startDate))
                ->when($endDate, fn ($q) => $q->whereDate('purchase_date', '<=', $endDate))
                ->when(!empty($invoiceTerms), function ($q) use ($invoiceTerms) {
                    $q->where(function ($sq) use ($invoiceTerms) {
                        foreach ($invoiceTerms as $term) {
                            $sq->orWhere('invoice_number', 'like', "%{$term}%");
                        }
                    });
                })
                ->groupBy('month')
                ->orderBy('month', 'desc')
                ->get();
        }

        // Detailed AP Payments (Pelunasan Hutang)
        $apPaymentsQuery = SupplierPoPayment::query()
            ->with(['supplierPo.supplier', 'user'])
            ->latest('payment_date')
            ->latest('id');

        if ($startDate) {
            $apPaymentsQuery->whereDate('payment_date', '>=', $startDate);
        }
        if ($endDate) {
            $apPaymentsQuery->whereDate('payment_date', '<=', $endDate);
        }
        if ($entity) {
            if ($entity === 'js') {
                $apPaymentsQuery->where('bank_name', 'like', '%JS%')
                    ->where('bank_name', 'not like', '%SJB%');
            } elseif ($entity === 'sjb') {
                $applyApNonJsBankFilter($apPaymentsQuery);
            } elseif ($entity === 'sjb_pajak') {
                $applyApNonJsBankFilter($apPaymentsQuery);
                $apPaymentsQuery->whereHas('supplierPo', function ($pq) {
                    $pq->where('tax_type', 'pajak')->orWhere('tax_amount', '>', 0);
                });
            } elseif ($entity === 'sjb_non_pajak') {
                $applyApNonJsBankFilter($apPaymentsQuery);
                $apPaymentsQuery->whereHas('supplierPo', function ($pq) {
                    $pq->where('tax_type', '!=', 'pajak')
                       ->where(function ($tq) {
                           $tq->whereNull('tax_amount')->orWhere('tax_amount', '<=', 0);
                       });
                });
            }
        }
        if ($paymentGroup) {
            if ($paymentGroup === 'cash') {
                $apPaymentsQuery->where('payment_method', 'cash');
            } elseif ($paymentGroup === 'qris') {
                $apPaymentsQuery->where('payment_method', 'qris');
            } elseif ($paymentGroup === 'giro') {
                $apPaymentsQuery->whereIn('payment_method', ['giro', 'cheque']);
            } elseif ($paymentGroup === 'tf_bca') {
                $apPaymentsQuery->whereIn('payment_method', ['transfer', 'transfer_bank', 'bank_transfer'])
                    ->where('bank_name', 'like', '%BCA%');
            } elseif ($paymentGroup === 'tf_mandiri') {
                $apPaymentsQuery->whereIn('payment_method', ['transfer', 'transfer_bank', 'bank_transfer'])
                    ->where('bank_name', 'like', '%MANDIRI%');
            } elseif ($paymentGroup === 'transfer_js') {
                $apPaymentsQuery->whereIn('payment_method', ['transfer', 'transfer_bank', 'bank_transfer'])
                    ->where('bank_name', 'like', '%JS%')
                    ->where('bank_name', 'not like', '%SJB%');
            } elseif ($paymentGroup === 'transfer_sjb') {
                $apPaymentsQuery->whereIn('payment_method', ['transfer', 'transfer_bank', 'bank_transfer']);
                $applyApNonJsBankFilter($apPaymentsQuery);
            }
        }
        if ($userId && $hasApCreatedBy) {
            $apPaymentsQuery->where('created_by', $userId);
        }
        if (!empty($invoiceTerms)) {
            $apPaymentsQuery->whereHas('supplierPo', $applyApInvoiceFilter);
        }

        if ($reportType === 'ar') {
            $apPaymentsCount = 0;
            $apPaymentsTotal = 0.0;
            $apPayments = $forPrint
                ? collect()
                : new \Illuminate\Pagination\LengthAwarePaginator(collect(), 0, 25, 1, ['pageName' => 'ap_page']);
        } else {
            $apAgg = (clone $apPaymentsQuery)
                ->reorder()
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(amount), 0) as total_amount')
                ->first();
            $apPaymentsCount = (int) ($apAgg->cnt ?? 0);
            $apPaymentsTotal = round((float) ($apAgg->total_amount ?? 0), 2);

            $apPayments = $forPrint
                ? $apPaymentsQuery->reorder()->orderBy('payment_date', 'asc')->orderBy('id', 'asc')->get()
                : $apPaymentsQuery->paginate(25, ['*'], 'ap_page')->withQueryString();
        }

        $summary = [
            'ar_billing' => (float) $arMonthly->sum('total_billing'),
            'ar_collected' => (float) $arMonthly->sum('total_collected'),
            'ar_outstanding' => max(0, (float) $arMonthly->sum('total_billing') - (float) $arMonthly->sum('total_collected')),
            'ar_payments_total' => $arPaymentsTotal,
            'ar_payments_count' => $arPaymentsCount,
            'ap_purchase' => (float) $apMonthly->sum('total_purchase'),
            'ap_paid' => (float) $apMonthly->sum('total_paid'),
            'ap_outstanding' => max(0, (float) $apMonthly->sum('total_purchase') - (float) $apMonthly->sum('total_paid')),
            'ap_payments_total' => $apPaymentsTotal,
            'ap_payments_count' => $apPaymentsCount,
        ];

        $arCollection = $arPayments instanceof \Illuminate\Pagination\AbstractPaginator
            ? $arPayments->getCollection()
            : $arPayments;
        $arBatchCodes = $arCollection->pluck('batch_code')->filter()->unique()->values();
        $arBatchCounts = $arBatchCodes->isNotEmpty()
            ? InvoicePayment::whereIn('batch_code', $arBatchCodes)
                ->selectRaw('batch_code, COUNT(*) as cnt')
                ->groupBy('batch_code')
                ->pluck('cnt', 'batch_code')
            : collect();

        $apCollection = $apPayments instanceof \Illuminate\Pagination\AbstractPaginator
            ? $apPayments->getCollection()
            : $apPayments;
        $apBatchCodes = $apCollection->pluck('batch_code')->filter()->unique()->values();
        $apBatchCounts = $apBatchCodes->isNotEmpty()
            ? SupplierPoPayment::whereIn('batch_code', $apBatchCodes)
                ->selectRaw('batch_code, COUNT(*) as cnt')
                ->groupBy('batch_code')
                ->pluck('cnt', 'batch_code')
            : collect();

        return compact(
            'reportType',
            'entity',
            'entityLabel',
            'userId',
            'userLabel',
            'users',
            'arMonthly',
            'apMonthly',
            'arPayments',
            'apPayments',
            'paymentGroup',
            'paymentGroupLabel',
            'arBatchCounts',
            'apBatchCounts',
            'summary',
            'startDate',
            'endDate',
            'invoiceNumber'
        );
    }

    /**
     * Send Invoice / Billing Reminder Email to Customer
     */
    public function sendInvoiceEmail(Request $request, Invoice $invoice): RedirectResponse
    {
        $invoice->loadMissing(['salesOrder.customer', 'salesOrders.customer']);

        $customerEmail = null;
        if ($invoice->salesOrder && $invoice->salesOrder->customer) {
            $customerEmail = $invoice->salesOrder->customer->email;
        } elseif ($invoice->salesOrders->isNotEmpty() && $invoice->salesOrders->first()->customer) {
            $customerEmail = $invoice->salesOrders->first()->customer->email;
        }

        $recipientEmail = $request->input('email') ?: $customerEmail;

        if (!$recipientEmail) {
            return back()->with('error', 'Alamat email customer tidak ditemukan. Mohon isi alamat email tujuan.');
        }

        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error', "Format email '{$recipientEmail}' tidak valid.");
        }

        $customMessage = $request->input('message');

        try {
            Mail::to($recipientEmail)->send(new InvoiceReminderMail($invoice, $customMessage));

            ActivityLogger::log('send_email', 'invoice', $invoice, [
                'recipient_email' => $recipientEmail,
                'invoice_number' => $invoice->invoice_number,
                'outstanding_amount' => $invoice->outstanding_amount,
            ]);

            return back()->with('status', "Tagihan invoice {$invoice->invoice_number} berhasil dikirim ke {$recipientEmail}.");
        } catch (\Exception $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal mengirim email'));
        }
    }

    /**
     * Pelunasan Piutang (AR) Sekaligus untuk beberapa invoice terpilih (Batch Payment)
     */
    public function storeBatchPayment(Request $request): RedirectResponse
    {
        if (!$request->user()?->canConfirmPayment()) {
            abort(403, 'Hanya tim Finance atau Admin yang berwenang mengonfirmasi pembayaran.');
        }

        $data = $request->validate([
            'invoice_ids' => ['required', 'array', 'min:1'],
            'invoice_ids.*' => ['required', 'distinct', 'exists:invoices,id'],
            'payment_date' => ['required', 'date'],
            'method' => ['required', 'in:transfer_bank,cash,qris,giro'],
            'receiving_account' => ['required', 'in:js,sjb,bca_sjb,mandiri_sjb,bca_js,mandiri_js'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'bank_name' => ['required_if:method,giro', 'nullable', 'string', 'max:100'],
            'giro_number' => ['required_if:method,giro', 'nullable', 'string', 'max:100'],
            'giro_due_date' => ['required_if:method,giro', 'nullable', 'date'],
            'giro_status' => ['nullable', 'in:pending,cleared,rejected'],
            'cash_received' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
        ], [
            'invoice_ids.required' => 'Pilih minimal 1 invoice piutang untuk dilunasi.',
            'invoice_ids.min' => 'Pilih minimal 1 invoice piutang untuk dilunasi.',
        ]);

        try {
            $summary = DB::transaction(function () use ($data) {
                $invoices = Invoice::query()
                    ->whereIn('id', $data['invoice_ids'])
                    ->lockForUpdate()
                    ->get();

                if ($invoices->isEmpty()) {
                    throw new \RuntimeException('Tidak ada invoice valid yang ditemukan.');
                }

                $eligibleInvoices = [];
                $totalSettledDec = '0.00';

                foreach ($invoices as $invoice) {
                    if ($invoice->status === 'cancelled' || !empty($invoice->merged_into_invoice_id)) {
                        throw new \RuntimeException("Invoice {$invoice->invoice_number} sudah dibatalkan/dialihkan.");
                    }

                    $outstandingDec = number_format(round((float) $invoice->outstanding_amount, 2), 2, '.', '');
                    if (bccomp($outstandingDec, '0.00', 2) <= 0 || $invoice->status === 'paid') {
                        continue;
                    }

                    $eligibleInvoices[] = [
                        'invoice' => $invoice,
                        'outstanding' => $outstandingDec,
                    ];
                    $totalSettledDec = bcadd($totalSettledDec, $outstandingDec, 2);
                }

                if (empty($eligibleInvoices)) {
                    throw new \RuntimeException('Semua invoice yang dipilih sudah berstatus lunas.');
                }

                $isCash = $data['method'] === 'cash';
                $batchCashReceivedDec = null;
                $batchChangeDec = null;
                if ($isCash) {
                    $rawCash = $data['cash_received'] ?? null;
                    if ($rawCash === null || $rawCash === '') {
                        $batchCashReceivedDec = $totalSettledDec;
                    } else {
                        $batchCashReceivedDec = number_format(round((float) $rawCash, 2), 2, '.', '');
                    }

                    if (bccomp(bcadd($batchCashReceivedDec, '0.01', 2), $totalSettledDec, 2) < 0) {
                        throw new \RuntimeException(
                            'Nominal uang tunai diterima (Rp '
                            . number_format((float) $batchCashReceivedDec, 0, ',', '.')
                            . ') kurang dari total tagihan gabungan (Rp '
                            . number_format((float) $totalSettledDec, 0, ',', '.')
                            . ').'
                        );
                    }

                    $changeCandidate = bcsub($batchCashReceivedDec, $totalSettledDec, 2);
                    $batchChangeDec = bccomp($changeCandidate, '0.00', 2) > 0 ? $changeCandidate : '0.00';
                }

                $batchCode = InvoicePayment::generateBatchCode();
                $settledCount = 0;
                $settledNumbers = [];
                $batchRef = trim((string) ($data['reference_number'] ?? ''));
                $lastIndex = count($eligibleInvoices) - 1;

                foreach ($eligibleInvoices as $idx => $entry) {
                    /** @var Invoice $invoice */
                    $invoice = $entry['invoice'];
                    $outstandingDec = $entry['outstanding'];
                    $outstanding = (float) $outstandingDec;

                    $paymentNumber = InvoicePayment::generatePaymentNumber();

                    [$resolvedAccount, $resolvedBank] = self::resolveReceivingAccountAndBank(
                        $data['receiving_account'],
                        $data['bank_name'] ?? null,
                        $data['method']
                    );

                    // Allocate cash_received / change_amount without double-counting across batch rows
                    $rowCashReceived = null;
                    $rowChangeAmount = null;
                    if ($isCash) {
                        if ($idx === $lastIndex) {
                            $rowChangeAmount = $batchChangeDec;
                            $rowCashReceived = bcadd($outstandingDec, $batchChangeDec, 2);
                        } else {
                            $rowChangeAmount = '0.00';
                            $rowCashReceived = $outstandingDec;
                        }
                    }

                    $payment = InvoicePayment::create([
                        'invoice_id' => $invoice->id,
                        'payment_number' => $paymentNumber,
                        'batch_code' => $batchCode,
                        'payment_date' => $data['payment_date'],
                        'method' => $data['method'],
                        'receiving_account' => $resolvedAccount,
                        'bank_name' => $resolvedBank,
                        'giro_number' => $data['method'] === 'giro' ? ($data['giro_number'] ?? null) : null,
                        'giro_due_date' => $data['method'] === 'giro' ? ($data['giro_due_date'] ?? null) : null,
                        'giro_status' => $data['method'] === 'giro' ? ($data['giro_status'] ?? 'pending') : null,
                        'amount' => $outstandingDec,
                        'cash_received' => $rowCashReceived,
                        'change_amount' => $rowChangeAmount,
                        'reference_number' => $batchRef !== '' ? $batchRef : null,
                        'notes' => trim((string) ($data['notes'] ?? '')) ?: 'Pelunasan batch (multi-invoice)',
                    ]);

                    $grandTotalDec = number_format((float) $invoice->grand_total, 2, '.', '');
                    $newPaidDec = bcadd(number_format((float) $invoice->paid_amount, 2, '.', ''), $outstandingDec, 2);
                    if (bccomp($newPaidDec, $grandTotalDec, 2) > 0) {
                        $newPaidDec = $grandTotalDec;
                    }

                    $invoice->update([
                        'paid_amount' => $newPaidDec,
                        'outstanding_amount' => '0.00',
                        'status' => 'paid',
                    ]);

                    ActivityLogger::log('payment_batch', 'finance', $invoice, [
                        'payment_number' => $payment->payment_number,
                        'batch_code' => $batchCode,
                        'amount' => $outstanding,
                        'cash_received' => $rowCashReceived !== null ? (float) $rowCashReceived : null,
                        'change_amount' => $rowChangeAmount !== null ? (float) $rowChangeAmount : null,
                        'method' => $data['method'],
                        'receiving_account' => $data['receiving_account'],
                    ]);

                    $settledCount++;
                    $settledNumbers[] = $invoice->invoice_number;
                }

                return [
                    'batch_code' => $batchCode,
                    'count' => $settledCount,
                    'total' => (float) $totalSettledDec,
                    'cash_received' => $batchCashReceivedDec !== null ? (float) $batchCashReceivedDec : null,
                    'change_amount' => $batchChangeDec !== null ? (float) $batchChangeDec : null,
                    'numbers' => $settledNumbers,
                ];
            });

            $fmtTotal = 'Rp ' . number_format($summary['total'], 0, ',', '.');
            $statusMsg = "Berhasil melunasi {$summary['count']} invoice sekaligus (Total: {$fmtTotal}).";
            if ($summary['change_amount'] !== null && $summary['change_amount'] > 0) {
                $statusMsg = "Berhasil melunasi {$summary['count']} invoice sekaligus (Total: {$fmtTotal}, uang diterima Rp "
                    . number_format($summary['cash_received'], 0, ',', '.')
                    . ', kembalian Rp '
                    . number_format($summary['change_amount'], 0, ',', '.')
                    . ').';
            }
            $redirect = back()->with('status', $statusMsg);
            if ($summary['count'] > 1) {
                $redirect->with('ar_batch_receipt_url', route('finance.ar.batch-receipt', $summary['batch_code']))
                    ->with('ar_batch_code', $summary['batch_code']);
            }
            return $redirect;
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memproses pelunasan sekaligus'));
        }
    }

    /**
     * Bayar Tagihan Hutang (AP / Supplier PO) Sekaligus untuk beberapa PO terpilih (Batch Payment)
     */
    public function storeApBatchPayment(Request $request): RedirectResponse
    {
        if (!$request->user()?->canConfirmPayment()) {
            abort(403, 'Hanya tim Finance atau Admin yang berwenang mengonfirmasi pembayaran.');
        }

        if (!$request->has('payment_method') && $request->has('method')) {
            $request->merge(['payment_method' => $request->input('method')]);
        }

        $rawMethod = strtolower(trim((string) $request->input('payment_method', '')));
        if ($rawMethod === 'transfer') {
            $request->merge(['payment_method' => 'transfer_bank']);
        } elseif ($rawMethod === 'cheque') {
            $request->merge(['payment_method' => 'giro']);
        } elseif ($rawMethod !== '') {
            $request->merge(['payment_method' => $rawMethod]);
        }

        $data = $request->validate([
            'supplier_po_ids' => ['required', 'array', 'min:1'],
            'supplier_po_ids.*' => ['required', 'distinct', 'exists:supplier_pos,id'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'rounding_type' => ['nullable', 'in:none,underpayment,overpayment'],
            'rounding_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'payment_date' => ['required', 'date'],
            'payment_method' => ['required', 'in:transfer_bank,cash,qris,giro'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:100'],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'supplier_po_ids.required' => 'Pilih minimal 1 tagihan hutang supplier untuk dibayar.',
            'supplier_po_ids.min' => 'Pilih minimal 1 tagihan hutang supplier untuk dibayar.',
            'payment_method.required' => 'Pilih metode pembayaran terlebih dahulu.',
            'payment_method.in' => 'Metode pembayaran tidak valid. Pilih Transfer Bank, Tunai / Kas, QRIS, atau Giro.',
        ]);

        try {
            $summary = DB::transaction(function () use ($data, $request) {
                $pos = SupplierPO::query()
                    ->whereIn('id', $data['supplier_po_ids'])
                    ->orderBy('order_date', 'asc')
                    ->orderBy('id', 'asc')
                    ->lockForUpdate()
                    ->get();

                if ($pos->isEmpty()) {
                    throw new \RuntimeException('Tidak ada tagihan hutang supplier yang valid.');
                }

                $payablePos = [];
                $totalOutstandingDec = '0.00';
                foreach ($pos as $po) {
                    if ($po->status === 'cancelled') {
                        throw new \RuntimeException("Tagihan {$po->po_number} berstatus dibatalkan.");
                    }

                    $totalDec = number_format((float) $po->total_amount, 2, '.', '');
                    $paidDec = number_format((float) ($po->paid_amount ?? 0), 2, '.', '');
                    $outstandingDec = $po->outstanding_amount !== null
                        ? number_format((float) $po->outstanding_amount, 2, '.', '')
                        : bcsub($totalDec, $paidDec, 2);

                    if (bccomp($outstandingDec, '0.00', 2) <= 0 || $po->payment_status === 'paid') {
                        continue;
                    }

                    $payablePos[] = [
                        'po' => $po,
                        'total_dec' => $totalDec,
                        'paid_dec' => $paidDec,
                        'outstanding_dec' => $outstandingDec,
                    ];
                    $totalOutstandingDec = bcadd($totalOutstandingDec, $outstandingDec, 2);
                }

                if (empty($payablePos) || bccomp($totalOutstandingDec, '0.00', 2) <= 0) {
                    throw new \RuntimeException('Semua tagihan hutang yang dipilih sudah berstatus lunas.');
                }

                $hasExplicitAmount = $request->exists('amount')
                    && $request->input('amount') !== null
                    && $request->input('amount') !== '';
                $amountDec = $hasExplicitAmount
                    ? number_format((float) $data['amount'], 2, '.', '')
                    : $totalOutstandingDec;

                $roundingType = $data['rounding_type'] ?? 'none';
                $roundingAmountDec = $roundingType === 'none'
                    ? '0.00'
                    : number_format((float) ($data['rounding_amount'] ?? 0), 2, '.', '');

                $effectiveSettlementDec = $roundingType === 'underpayment'
                    ? bcadd($amountDec, $roundingAmountDec, 2)
                    : $amountDec;

                if (bccomp($effectiveSettlementDec, '0.00', 2) <= 0) {
                    throw new \RuntimeException('Nominal pembayaran atau penghapusan selisih harus lebih dari 0.');
                }

                $maxAllowedDec = $roundingType === 'overpayment'
                    ? bcadd($totalOutstandingDec, $roundingAmountDec, 2)
                    : $totalOutstandingDec;

                if (bccomp($effectiveSettlementDec, bcadd($maxAllowedDec, '0.05', 2), 2) > 0) {
                    throw new \RuntimeException(
                        'Jumlah pembayaran (Rp ' . number_format((float) $effectiveSettlementDec, 2, ',', '.')
                        . ') melebihi total sisa hutang yang dipilih (Rp ' . number_format((float) $totalOutstandingDec, 2, ',', '.') . ').'
                    );
                }

                $remainingCashDec = $amountDec;
                $remainingWriteOffDec = $roundingType === 'underpayment' ? $roundingAmountDec : '0.00';
                $excessCashDec = ($roundingType === 'overpayment' && bccomp($amountDec, $totalOutstandingDec, 2) > 0)
                    ? bcsub($amountDec, $totalOutstandingDec, 2)
                    : '0.00';
                if (bccomp($excessCashDec, '0.00', 2) > 0) {
                    $remainingCashDec = $totalOutstandingDec;
                }

                $batchCode = SupplierPoPayment::generateBatchCode();
                $settledCount = 0;
                $fullCount = 0;
                $partialCount = 0;
                $totalCashPaid = '0.00';
                $batchRef = trim((string) ($data['reference_number'] ?? ''));
                $baseNotes = trim((string) ($data['notes'] ?? '')) ?: 'Pembayaran tagihan hutang sekaligus (batch)';

                $lastTouchedIndex = null;
                $simCash = $remainingCashDec;
                $simWo = $remainingWriteOffDec;
                foreach ($payablePos as $idx => $entry) {
                    $need = $entry['outstanding_dec'];
                    $c = bccomp($simCash, $need, 2) >= 0 ? $need : $simCash;
                    $simCash = bcsub($simCash, $c, 2);
                    $remNeed = bcsub($need, $c, 2);
                    $w = bccomp($simWo, $remNeed, 2) >= 0 ? $remNeed : $simWo;
                    $simWo = bcsub($simWo, $w, 2);
                    if (bccomp(bcadd($c, $w, 2), '0.00', 2) > 0) {
                        $lastTouchedIndex = $idx;
                    }
                }

                foreach ($payablePos as $idx => $entry) {
                    /** @var SupplierPO $po */
                    $po = $entry['po'];
                    $totalDec = $entry['total_dec'];
                    $paidDec = $entry['paid_dec'];
                    $outstandingDec = $entry['outstanding_dec'];

                    $cashForPo = bccomp($remainingCashDec, $outstandingDec, 2) >= 0 ? $outstandingDec : $remainingCashDec;
                    $remainingCashDec = bcsub($remainingCashDec, $cashForPo, 2);

                    $remainingPoNeed = bcsub($outstandingDec, $cashForPo, 2);
                    $writeOffForPo = bccomp($remainingWriteOffDec, $remainingPoNeed, 2) >= 0 ? $remainingPoNeed : $remainingWriteOffDec;
                    $remainingWriteOffDec = bcsub($remainingWriteOffDec, $writeOffForPo, 2);

                    $settledDelta = bcadd($cashForPo, $writeOffForPo, 2);
                    if (bccomp($settledDelta, '0.00', 2) <= 0) {
                        continue;
                    }

                    $recordedCashForPo = $cashForPo;
                    $poNotes = $baseNotes;
                    if (bccomp($writeOffForPo, '0.00', 2) > 0) {
                        $poNotes .= ' [Penghapusan Selisih / Pembulatan Kekurangan: Rp ' . number_format((float) $writeOffForPo, 2, ',', '.') . ']';
                    }
                    if ($idx === $lastTouchedIndex && bccomp($excessCashDec, '0.00', 2) > 0) {
                        $recordedCashForPo = bcadd($recordedCashForPo, $excessCashDec, 2);
                        $poNotes .= ' [Kelebihan Bayar / Pembulatan: Rp ' . number_format((float) $excessCashDec, 2, ',', '.') . ']';
                    }

                    $newPaidDec = bcadd($paidDec, $settledDelta, 2);
                    if (bccomp($newPaidDec, $totalDec, 2) > 0) {
                        $newPaidDec = $totalDec;
                    }
                    $newOutstandingDec = bcsub($totalDec, $newPaidDec, 2);
                    if (bccomp($newOutstandingDec, '0.05', 2) <= 0) {
                        $newOutstandingDec = '0.00';
                        $newPaidDec = $totalDec;
                    }
                    $paymentStatus = bccomp($newOutstandingDec, '0.00', 2) <= 0 ? 'paid' : 'partial';

                    $paymentNumber = SupplierPoPayment::generatePaymentNumber();
                    $recordedCashFloat = round((float) $recordedCashForPo, 2);

                    $paymentData = [
                        'supplier_po_id' => $po->id,
                        'payment_number' => $paymentNumber,
                        'batch_code' => $batchCode,
                        'payment_date' => $data['payment_date'],
                        'amount' => $recordedCashFloat,
                        'payment_method' => $data['payment_method'],
                        'bank_name' => $data['bank_name'] ?? null,
                        'bank_account_number' => $data['bank_account_number'] ?? null,
                        'reference_number' => $batchRef !== '' ? $batchRef : null,
                        'notes' => $poNotes,
                        'created_by' => auth()->id(),
                    ];

                    try {
                        $apPayment = SupplierPoPayment::create($paymentData);
                    } catch (\Illuminate\Database\QueryException $e) {
                        if (str_contains($e->getMessage(), 'created_by') || (string) $e->getCode() === '1366' || str_contains($e->getMessage(), '1366')) {
                            $paymentData['created_by'] = null;
                            $apPayment = SupplierPoPayment::create($paymentData);
                        } else {
                            throw $e;
                        }
                    }

                    $po->update([
                        'paid_amount' => (float) $newPaidDec,
                        'outstanding_amount' => (float) $newOutstandingDec,
                        'payment_status' => $paymentStatus,
                    ]);

                    ActivityLogger::log('payment_batch', 'supplier_po', $po, [
                        'payment_id' => $apPayment->id,
                        'payment_number' => $paymentNumber,
                        'batch_code' => $batchCode,
                        'amount' => $recordedCashFloat,
                        'writeoff_amount' => (float) $writeOffForPo,
                        'payment_method' => $data['payment_method'],
                        'bank_name' => $data['bank_name'] ?? null,
                        'outstanding_amount' => (float) $newOutstandingDec,
                        'payment_status' => $paymentStatus,
                    ]);

                    $settledCount++;
                    if ($paymentStatus === 'paid') {
                        $fullCount++;
                    } else {
                        $partialCount++;
                    }
                    $totalCashPaid = bcadd($totalCashPaid, $recordedCashForPo, 2);
                }

                return [
                    'batch_code' => $batchCode,
                    'count' => $settledCount,
                    'full_count' => $fullCount,
                    'partial_count' => $partialCount,
                    'total' => (float) $totalCashPaid,
                    'writeoff' => (float) $roundingAmountDec,
                    'rounding_type' => $roundingType,
                ];
            });

            $fmtTotal = 'Rp ' . number_format($summary['total'], 0, ',', '.');
            $msg = "Berhasil memproses pembayaran {$summary['count']} tagihan hutang sekaligus (Nominal dibayar: {$fmtTotal}";
            if ($summary['rounding_type'] === 'underpayment' && $summary['writeoff'] > 0) {
                $msg .= ', Hapus selisih: Rp ' . number_format($summary['writeoff'], 2, ',', '.');
            }
            $msg .= ", Lunas: {$summary['full_count']}" . ($summary['partial_count'] > 0 ? ", Sebagian: {$summary['partial_count']}" : '') . ').';
            $redirect = back()->with('status', $msg);
            if ($summary['count'] > 1) {
                $redirect->with('ap_batch_receipt_url', route('finance.ap.batch-receipt', $summary['batch_code']))
                    ->with('ap_batch_code', $summary['batch_code']);
            }
            return $redirect;
        } catch (\Throwable $e) {
            return back()->with('error', \App\Support\FriendlyError::message($e, 'Gagal memproses bayar tagihan sekaligus'));
        }
    }

    /**
     * Input / Update Nomor Faktur Pajak langsung dari modul Finance Piutang (AR)
     */
    public function updateFakturPajak(Request $request, Invoice $invoice): RedirectResponse
    {
        $validated = $request->validate([
            'faktur_number' => ['nullable', 'string', 'max:64'],
        ]);

        $fakturNumber = trim((string) ($validated['faktur_number'] ?? ''));
        $invoice->update([
            'faktur_number' => $fakturNumber !== '' ? $fakturNumber : null,
        ]);

        if ($invoice->salesOrder) {
            $invoice->salesOrder->update([
                'faktur_number' => $fakturNumber !== '' ? $fakturNumber : null,
            ]);
        }

        ActivityLogger::log('update_faktur_pajak', 'finance', $invoice, [
            'invoice_number' => $invoice->invoice_number,
            'faktur_number' => $fakturNumber !== '' ? $fakturNumber : null,
        ]);

        return back()->with('status', "No. Faktur Pajak untuk invoice {$invoice->invoice_number} berhasil diperbarui.");
    }

    /**
     * Konversi pilihan 4 bank (BCA SJB, Mandiri SJB, BCA JS, Mandiri JS) ke pasangan [receiving_account, bank_name]
     */
    public static function resolveReceivingAccountAndBank(?string $rawAccount, ?string $rawBankName, string $method): array
    {
        $map = [
            'bca_sjb' => ['sjb', 'BCA SJB'],
            'mandiri_sjb' => ['sjb', 'Mandiri SJB'],
            'bca_js' => ['js', 'BCA JS'],
            'mandiri_js' => ['js', 'Mandiri JS'],
        ];

        $key = strtolower(trim((string) $rawAccount));
        if (isset($map[$key])) {
            [$entity, $bankLabel] = $map[$key];
            $bankName = $method === 'giro' && !empty($rawBankName) ? $rawBankName : $bankLabel;
            return [$entity, $bankName];
        }

        $entity = $key === 'sjb' ? 'sjb' : 'js';
        $bankName = !empty($rawBankName) ? $rawBankName : null;

        return [$entity, $bankName];
    }
}

