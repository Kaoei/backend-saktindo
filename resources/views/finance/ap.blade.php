@extends('layouts.dashboard', [
    'title' => 'Accounts Payable (Hutang)',
    'pageTitle' => 'Accounts Payable (Hutang)',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('finance.index').'">Finance</a></li><li class="breadcrumb-item">Hutang</li>',
])

@push('styles')
@endpush

@section('content')
<div class="row">
    <div class="col-12">
        @if(session('status') || session('success'))
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <i class="feather icon-check-circle me-1"></i> {{ session('status') ?? session('success') }}
                    </div>
                    @if(session('ap_batch_receipt_url'))
                        <a href="{{ session('ap_batch_receipt_url') }}" target="_blank" class="btn btn-sm btn-dark fw-semibold">
                            <i class="feather icon-printer me-1"></i> Cetak Bukti Pelunasan Gabungan ({{ session('ap_batch_code') }})
                        </a>
                    @endif
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" data-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                <i class="feather icon-alert-triangle me-1"></i> {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" data-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @if(isset($errors) && $errors->any())
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                <div class="fw-bold mb-1"><i class="feather icon-alert-circle me-1"></i> Terjadi kesalahan pengisian form:</div>
                <ul class="mb-0 ps-3">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
                <button type="button" class="btn-close" data-bs-dismiss="alert" data-dismiss="alert" aria-label="Close"></button>
            </div>
        @endif

        @php
            $hasApFilter = request()->filled('search') || request()->filled('supplier_id') || request()->filled('status') || request()->filled('start_date') || request()->filled('end_date');
        @endphp

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="card border shadow-sm mb-0 h-100">
                    <div class="card-body py-3">
                        <div class="text-muted small fw-semibold text-uppercase">Total Tagihan Hutang</div>
                        <div class="fs-4 fw-bold text-dark mt-1">Rp {{ number_format($apSummary['total_amount'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border shadow-sm mb-0 h-100">
                    <div class="card-body py-3">
                        <div class="text-muted small fw-semibold text-uppercase">Sudah Dibayar</div>
                        <div class="fs-4 fw-bold text-success mt-1">Rp {{ number_format($apSummary['paid_amount'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border shadow-sm mb-0 h-100">
                    <div class="card-body py-3">
                        <div class="text-muted small fw-semibold text-uppercase">Sisa Hutang Belum Lunas</div>
                        <div class="fs-4 fw-bold text-danger mt-1">Rp {{ number_format($apSummary['outstanding_amount'] ?? 0, 0, ',', '.') }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card border shadow-sm mb-3">
            <div class="card-body py-3">
                <form method="GET" action="{{ route('finance.ap') }}" class="row g-2 align-items-end">
                    <div class="col-sm-6 col-lg-3">
                        <label for="ap-search" class="form-label small fw-semibold mb-1">Cari Invoice / PO / Supplier / Barang</label>
                        <input type="text" id="ap-search" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="No. PO, No. Ref, nama supplier...">
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label for="ap-supplier" class="form-label small fw-semibold mb-1">Supplier</label>
                        <select id="ap-supplier" name="supplier_id" class="form-select form-select-sm">
                            <option value="">-- Semua Supplier --</option>
                            @foreach(($suppliers ?? []) as $sup)
                                <option value="{{ $sup->id }}" @selected(request('supplier_id') == $sup->id)>{{ $sup->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-4 col-lg-2">
                        <label for="ap-status" class="form-label small fw-semibold mb-1">Status Bayar</label>
                        <select id="ap-status" name="status" class="form-select form-select-sm">
                            <option value="">Semua Status</option>
                            <option value="unpaid" @selected(request('status') === 'unpaid')>Belum Bayar</option>
                            <option value="partial" @selected(request('status') === 'partial')>Sebagian</option>
                            <option value="paid" @selected(request('status') === 'paid')>Lunas</option>
                        </select>
                    </div>
                    <div class="col-sm-4 col-lg-1">
                        <label for="ap-start-date" class="form-label small fw-semibold mb-1">Dari Tgl</label>
                        <input type="date" id="ap-start-date" name="start_date" value="{{ request('start_date') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-sm-4 col-lg-1">
                        <label for="ap-end-date" class="form-label small fw-semibold mb-1">Sampai</label>
                        <input type="date" id="ap-end-date" name="end_date" value="{{ request('end_date') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-sm-4 col-lg-1">
                        <label for="ap-per-page" class="form-label small fw-semibold mb-1">Tampil</label>
                        <select id="ap-per-page" name="per_page" class="form-select form-select-sm">
                            @foreach([15, 25, 50, 100] as $opt)
                                <option value="{{ $opt }}" @selected(($perPage ?? 15) == $opt)>{{ $opt }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-8 col-lg-2 d-flex gap-2">
                        <button type="submit" class="btn btn-sm btn-primary flex-grow-1 fw-semibold">
                            <i class="feather icon-search me-1"></i> Filter
                        </button>
                        @if($hasApFilter)
                            <a href="{{ route('finance.ap') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                        @endif
                    </div>
                </form>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="card-title mb-0 fw-semibold">Daftar Tagihan Hutang ke Supplier</h5>
                    <small class="text-muted">Total {{ number_format($purchases->total()) }} tagihan hutang ditemukan</small>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    @if(auth()->user()?->canConfirmPayment())
                        <button type="button" id="btn-open-ap-batch-payment" class="btn btn-sm btn-danger text-white fw-semibold" data-bs-toggle="modal" data-bs-target="#apBatchPaymentModal" data-toggle="modal" data-target="#apBatchPaymentModal" disabled>
                            <i class="feather icon-check-square me-1"></i> Bayar Tagihan Sekaligus (<span id="selected-ap-count">0</span>)
                        </button>
                        <button type="button" id="btn-clear-ap-selection" class="btn btn-sm btn-outline-secondary d-none" title="Kosongkan semua tagihan yang dipilih">
                            <i class="feather icon-x me-1"></i> Kosongkan Pilihan
                        </button>
                    @endif
                    <a href="{{ route('finance.report.print', ['type' => 'ap']) }}" target="_blank" class="btn btn-sm btn-outline-dark fw-semibold">
                        <i class="feather icon-printer me-1"></i> Print Laporan Hutang
                    </a>
                    <a href="{{ route('supplier-po.index') }}" class="btn btn-sm btn-outline-secondary">
                        <i class="feather icon-list me-1"></i> Data PO Supplier
                    </a>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table id="ap-table" class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width: 36px;">
                                    @if(auth()->user()?->canConfirmPayment())
                                        <input type="checkbox" id="select-all-ap-pos" class="form-check-input" title="Pilih semua tagihan belum lunas">
                                    @endif
                                </th>
                                <th>Invoice Supplier</th>
                                <th>Supplier</th>
                                <th>Barang</th>
                                <th>Qty</th>
                                <th>Tgl Pembelian</th>
                                <th class="text-end">Total Tagihan</th>
                                <th>Status</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($purchases as $purchase)
                                @php
                                    $isPo = $purchase instanceof \App\Models\SupplierPO;
                                    $invNumber = $isPo ? ($purchase->reference_number ?: $purchase->po_number) : ($purchase->invoice_number ?: '-');
                                    $poNumber = $isPo ? $purchase->po_number : null;
                                    $supplierName = $purchase->supplier->name ?? 'N/A';
                                    $canConfirm = (bool) auth()->user()?->canConfirmPayment();
                                    
                                    if ($isPo) {
                                        $items = $purchase->items ?? collect();
                                        $itemCount = $items->count();
                                        $firstItemName = $items->first()?->supplierProduct?->item_name ?? 'Barang PO';
                                        $barangLabel = $itemCount > 1 ? $firstItemName . ' (+' . ($itemCount - 1) . ' item lainnya)' : $firstItemName;
                                        $qtyTotal = $items->sum('qty');
                                        $rawDateIso = $purchase->order_date ? \Carbon\Carbon::parse($purchase->order_date)->format('Y-m-d') : '0000-00-00';
                                        $tgl = $purchase->order_date ? \Carbon\Carbon::parse($purchase->order_date)->format('d/m/Y') : '-';
                                        $dueDate = $purchase->due_date ? \Carbon\Carbon::parse($purchase->due_date)->format('d/m/Y') : null;
                                        $totalTagihan = (float) $purchase->total_amount;
                                        $paid = (float) ($purchase->paid_amount ?? 0);
                                        $outstanding = $purchase->outstanding_amount !== null ? (float) $purchase->outstanding_amount : max(0, $totalTagihan - $paid);
                                        $payStatus = $purchase->payment_status ?: ($paid >= $totalTagihan && $totalTagihan > 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'));
                                    } else {
                                        $barangLabel = $purchase->item_name ?? '-';
                                        $qtyTotal = $purchase->quantity ?? 1;
                                        $rawDateIso = $purchase->purchase_date ? \Carbon\Carbon::parse($purchase->purchase_date)->format('Y-m-d') : '0000-00-00';
                                        $tgl = $purchase->purchase_date ? \Carbon\Carbon::parse($purchase->purchase_date)->format('d/m/Y') : '-';
                                        $dueDate = null;
                                        $totalTagihan = (float) $purchase->total_amount;
                                        $paid = $purchase->status === 'paid' ? $totalTagihan : 0;
                                        $outstanding = $purchase->status === 'paid' ? 0 : $totalTagihan;
                                        $payStatus = $purchase->status === 'paid' ? 'paid' : 'unpaid';
                                    }
                                    $canBatchPayAp = $isPo && $canConfirm && $payStatus !== 'paid' && $outstanding > 0;
                                @endphp
                                <tr data-ap-po-id="{{ $purchase->id }}" data-can-batch-pay="{{ $canBatchPayAp ? '1' : '0' }}">
                                    <td class="text-center">
                                        @if($canBatchPayAp)
                                            <input type="checkbox"
                                                   class="form-check-input ap-po-checkbox"
                                                   value="{{ $purchase->id }}"
                                                   data-number="{{ $invNumber }}"
                                                   data-po="{{ $poNumber }}"
                                                   data-supplier="{{ $supplierName }}"
                                                   data-outstanding="{{ $outstanding }}"
                                                   aria-label="Pilih {{ $invNumber }}">
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="fw-semibold">{{ $invNumber }}</span>
                                        @if($poNumber && $poNumber !== $invNumber)
                                            <div><span class="badge bg-light text-muted border">PO: {{ $poNumber }}</span></div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="fw-medium">{{ $supplierName }}</div>
                                        @if($purchase->supplier?->company_name && $purchase->supplier->company_name !== $supplierName)
                                            <small class="text-muted d-block">{{ $purchase->supplier->company_name }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        <span>{{ $barangLabel }}</span>
                                    </td>
                                    <td>{{ number_format($qtyTotal, 0, ',', '.') }}</td>
                                    <td data-order="{{ $rawDateIso }}" data-sort="{{ $rawDateIso }}">
                                        <div>{{ $tgl }}</div>
                                        @if($dueDate)
                                            <small class="text-danger d-block">Tempo: {{ $dueDate }}</small>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <div class="fw-bold text-dark">Rp {{ number_format($totalTagihan, 0, ',', '.') }}</div>
                                        @if($paid > 0 && $payStatus !== 'paid')
                                            <small class="text-success d-block">Dibayar: Rp {{ number_format($paid, 0, ',', '.') }}</small>
                                            <small class="text-danger fw-semibold d-block">Sisa: Rp {{ number_format($outstanding, 0, ',', '.') }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        @if($payStatus === 'paid')
                                            <span class="badge bg-success">Lunas</span>
                                        @elseif($payStatus === 'partial')
                                            <span class="badge bg-warning text-dark">Sebagian</span>
                                        @else
                                            <span class="badge bg-danger">Belum Bayar</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center flex-wrap gap-1">
                                            @if($payStatus !== 'paid' && $outstanding > 0)
                                                <button type="button" class="btn btn-sm btn-danger btn-pay text-white" 
                                                        data-id="{{ $purchase->id }}" 
                                                        data-number="{{ $invNumber }}"
                                                        data-supplier="{{ $supplierName }}"
                                                        data-total="{{ $totalTagihan }}"
                                                        data-outstanding="{{ $outstanding }}"
                                                        data-toggle="modal"
                                                        data-target="#paymentModal"
                                                        data-bs-toggle="modal" 
                                                        data-bs-target="#paymentModal">
                                                    <i class="feather icon-credit-card me-1"></i> Bayar Tagihan
                                                </button>
                                            @else
                                                <button class="btn btn-sm btn-outline-secondary" disabled>Lunas</button>
                                            @endif
                                            @if($isPo)
                                                <a href="{{ route('finance.ap.show', $purchase->id) }}" class="btn btn-sm btn-outline-info" title="Detail Hutang & Riwayat Pembayaran">
                                                    Detail
                                                </a>
                                                @if($canEditAp ?? false)
                                                    <button type="button"
                                                            class="btn btn-sm btn-outline-warning btn-edit-ap"
                                                            title="Edit Tagihan Hutang (Khusus Super Admin)"
                                                            data-action="{{ route('finance.ap.update', $purchase->id) }}"
                                                            data-po-number="{{ $purchase->po_number }}"
                                                            data-reference="{{ $purchase->reference_number ?? '' }}"
                                                            data-supplier="{{ $supplierName }}"
                                                            data-order-date="{{ $purchase->order_date ? \Carbon\Carbon::parse($purchase->order_date)->format('Y-m-d') : '' }}"
                                                            data-due-date="{{ $purchase->due_date ? \Carbon\Carbon::parse($purchase->due_date)->format('Y-m-d') : '' }}"
                                                            data-total="{{ $totalTagihan }}"
                                                            data-paid="{{ $paid }}"
                                                            data-notes="{{ $purchase->notes ?? '' }}"
                                                            data-edit-items-url="{{ route('supplier-po.edit', $purchase->id) }}">
                                                        <i class="feather icon-edit me-1"></i> Edit
                                                    </button>
                                                @endif
                                                @if($paid > 0 || $payStatus === 'paid')
                                                    @php
                                                        $poBatchCode = $purchase->payments
                                                            ?->reverse()
                                                            ->first(fn ($p) => !empty($p->batch_code) && ($apBatchCounts[$p->batch_code] ?? 0) > 1)
                                                            ?->batch_code;
                                                    @endphp
                                                    @if($poBatchCode)
                                                        <a href="{{ route('finance.ap.batch-receipt', $poBatchCode) }}" target="_blank" class="btn btn-sm btn-outline-success" title="Print Bukti Pelunasan Gabungan 1x Transfer ({{ $poBatchCode }})">
                                                            <i class="feather icon-printer"></i> Bukti Gabungan
                                                        </a>
                                                    @else
                                                        <a href="{{ route('finance.ap.receipt', $purchase->id) }}" target="_blank" class="btn btn-sm btn-outline-success" title="Print Bukti Pelunasan Hutang (PDF)">
                                                            <i class="feather icon-printer"></i> Bukti
                                                        </a>
                                                    @endif
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="text-center py-5 text-muted">
                                        <div class="fw-semibold mb-1">Tidak ada data hutang ditemukan.</div>
                                        @if($hasApFilter)
                                            <a href="{{ route('finance.ap') }}" class="btn btn-sm btn-outline-primary mt-2">Reset Filter</a>
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if($purchases->total() > 0)
                <div class="card-footer bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <small class="text-muted">
                        Menampilkan {{ $purchases->firstItem() }}–{{ $purchases->lastItem() }} dari {{ number_format($purchases->total()) }} tagihan hutang
                    </small>
                    <div>
                        {{ $purchases->links() }}
                    </div>
                </div>
            @endif
        </div>

        <!-- Payment Modal -->
        <div class="modal fade" id="paymentModal" tabindex="-1" aria-labelledby="paymentModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <form action="{{ route('finance.payment.store') }}" method="POST" class="modal-content" id="formPaymentModal">
                    @csrf
                    <input type="hidden" name="type" value="ap">
                    <input type="hidden" name="id" id="modal-purchase-id">
                    
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title text-white fw-bold" id="paymentModalLabel">Catat Pelunasan Hutang ke Supplier</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label text-muted mb-1">Supplier</label>
                            <input type="text" class="form-control-plaintext fw-bold p-0 text-dark" id="modal-supplier-name" readonly>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-muted mb-1">No. Invoice / No. PO</label>
                            <input type="text" class="form-control-plaintext fw-bold p-0 text-dark" id="modal-invoice-number" readonly>
                        </div>
                        <div class="row mb-3 bg-light p-2 rounded">
                            <div class="col-6">
                                <label class="form-label text-muted mb-0 small">Total Tagihan</label>
                                <input type="text" class="form-control-plaintext text-muted fw-bold p-0" id="modal-invoice-total" readonly>
                            </div>
                            <div class="col-6">
                                <label class="form-label text-muted mb-0 small">Sisa Hutang</label>
                                <input type="text" class="form-control-plaintext text-danger fw-bold p-0" id="modal-invoice-outstanding" readonly>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="modal-ap-extra-discount" class="form-label fw-semibold">Diskon Tambahan dari Supplier (Rp)</label>
                            <input type="number" name="additional_discount" id="modal-ap-extra-discount" class="form-control" min="0" step="0.01" value="0" placeholder="0">
                            <small class="text-muted">Opsional: potongan tambahan sebelum pelunasan, otomatis mengurangi sisa hutang.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Jumlah Pembayaran (Rp) <span class="text-danger">*</span></label>
                            <input type="number" name="amount" id="modal-payment-amount" class="form-control" min="0" step="any" required>
                            <small class="text-muted">Nominal default terisi sisa hutang. Dapat diubah jika membayar sebagian.</small>
                        </div>
                        <div class="card bg-light border p-2 mb-3">
                            <div class="fw-semibold small text-dark mb-1">Penghapusan Selisih / Pembulatan (Opsional)</div>
                            <div class="row g-2">
                                <div class="col-6">
                                    <select name="rounding_type" id="ap-modal-rounding-type" class="form-select form-select-sm">
                                        <option value="none">Tidak Ada Selisih</option>
                                        <option value="underpayment">Hapus Sisa Selisih (Write-off)</option>
                                        <option value="overpayment">Kelebihan Bayar</option>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <input type="number" name="rounding_amount" id="ap-modal-rounding-amount" class="form-control form-control-sm" min="0" step="any" value="0" placeholder="Nominal selisih">
                                </div>
                            </div>
                            <small class="text-muted mt-1 d-block" style="font-size: 11px;">Gunakan <strong>Hapus Sisa Selisih</strong> jika terdapat selisih koma/pembulatan agar tagihan langsung Lunas.</small>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Tanggal Pembayaran <span class="text-danger">*</span></label>
                            <input type="date" name="payment_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Metode Pembayaran <span class="text-danger">*</span></label>
                            <select name="payment_method" class="form-select" required>
                                <option value="transfer">Transfer Bank</option>
                                <option value="cash">Tunai / Kas</option>
                                <option value="qris">QRIS</option>
                                <option value="cheque">Bilyet Giro / Cheque</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Bank / Rekening Pengirim</label>
                            <select name="bank_name" class="form-select">
                                <option value="">-- Pilih Rekening Bank --</option>
                                <option value="BCA SJB">BCA SJB</option>
                                <option value="Mandiri SJB">Mandiri SJB</option>
                                <option value="BCA JS">BCA JS</option>
                                <option value="Mandiri JS">Mandiri JS</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">No. Bukti Transfer / No. Referensi / No. Giro</label>
                            <input type="text" name="reference_number" class="form-control" placeholder="Contoh: TRF-20261103-01 atau No. Bilyet Giro">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Catatan (Opsional)</label>
                            <textarea name="notes" class="form-control" rows="2" placeholder="Catatan pembayaran hutang..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-danger" id="btnSubmitPayment">
                            <i class="feather icon-check me-1"></i> Simpan Pembayaran
                        </button>
                    </div>
                </form>
            </div>
        </div>

        @if($canEditAp ?? false)
        <!-- Edit AP Modal (Khusus Super Admin) -->
        <div class="modal fade" id="editApModal" tabindex="-1" aria-labelledby="editApModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <form action="" method="POST" class="modal-content" id="formEditApModal">
                    @csrf
                    @method('PUT')

                    <div class="modal-header bg-dark text-white">
                        <h5 class="modal-title text-white fw-bold" id="editApModalLabel">Edit Tagihan Hutang (AP)</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="row mb-3 bg-light p-2 rounded">
                            <div class="col-6">
                                <label class="form-label text-muted mb-0 small">No. PO</label>
                                <div class="fw-bold text-dark" id="edit-ap-po-number">-</div>
                            </div>
                            <div class="col-6">
                                <label class="form-label text-muted mb-0 small">Supplier</label>
                                <div class="fw-bold text-dark" id="edit-ap-supplier">-</div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="edit-ap-reference" class="form-label fw-semibold">No. Invoice / Ref. Supplier</label>
                            <input type="text" name="reference_number" id="edit-ap-reference" class="form-control" maxlength="255" placeholder="Contoh: INDO/26-12-37010">
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="edit-ap-order-date" class="form-label fw-semibold">Tanggal Pembelian <span class="text-danger">*</span></label>
                                <input type="date" name="order_date" id="edit-ap-order-date" class="form-control" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="edit-ap-due-date" class="form-label fw-semibold">Tanggal Jatuh Tempo</label>
                                <input type="date" name="due_date" id="edit-ap-due-date" class="form-control">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="edit-ap-total" class="form-label fw-semibold">Total Tagihan (Rp) <span class="text-danger">*</span></label>
                            <input type="number" name="total_amount" id="edit-ap-total" class="form-control" min="0" step="0.01" required>
                            <small class="text-muted">Sudah dibayar: <strong class="text-success" id="edit-ap-paid-label">Rp 0</strong>. Sisa hutang &amp; status pembayaran akan dihitung ulang otomatis.</small>
                        </div>

                        <div class="mb-3">
                            <label for="edit-ap-notes" class="form-label fw-semibold">Catatan</label>
                            <textarea name="notes" id="edit-ap-notes" class="form-control" rows="2" placeholder="Catatan tagihan hutang..."></textarea>
                        </div>

                        <div class="border-top pt-2">
                            <a href="#" id="edit-ap-items-link" class="small text-decoration-none fw-semibold">
                                <i class="feather icon-external-link me-1"></i> Edit rincian item / harga / pajak pada form PO Supplier
                            </a>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-warning fw-semibold" id="btnSubmitEditAp">
                            <i class="feather icon-save me-1"></i> Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        @if(auth()->user()?->canConfirmPayment())
        <!-- Batch AP Payment Modal (Bayar Tagihan Sekaligus) -->
        <div class="modal fade" id="apBatchPaymentModal" tabindex="-1" aria-labelledby="apBatchPaymentModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <form id="apBatchPaymentForm" action="{{ route('finance.ap.payment.batch') }}" method="POST" class="modal-content">
                    @csrf
                    <div id="batch-ap-hidden-inputs"></div>
                    <div class="modal-header bg-danger text-white">
                        <h5 class="modal-title text-white fw-semibold" id="apBatchPaymentModalLabel">
                            <i class="feather icon-check-square me-1"></i> Bayar Tagihan Hutang Sekaligus (<span id="ap-batch-modal-count">0</span> Tagihan)
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-light border mb-3">
                            <div class="fw-semibold text-dark mb-1">Daftar Tagihan Hutang yang Akan Dibayar:</div>
                            <div id="ap-batch-modal-list" class="small text-secondary">Belum ada tagihan dipilih.</div>
                            <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                                <span class="fw-semibold">Total Tagihan Gabungan:</span>
                                <span class="fs-5 fw-bold text-danger" id="ap-batch-modal-total">Rp 0</span>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12">
                                <label for="ap-batch-payment-amount" class="form-label fw-semibold">Nominal Pembayaran / Transfer (Rp) <span class="text-danger">*</span></label>
                                <input type="number" name="amount" id="ap-batch-payment-amount" class="form-control" min="0" step="any" required placeholder="Masukkan nominal transfer aktual">
                                <small class="text-muted d-block mt-1">Default terisi total gabungan tagihan terpilih. Ubah sesuai nominal transfer aktual (bisa sebagian atau selisih pembulatan).</small>
                                <div id="ap-batch-diff-info" class="small mt-1 fw-semibold"></div>
                            </div>
                            <div class="col-12">
                                <div class="card bg-light border p-2 mb-0">
                                    <div class="fw-semibold small text-dark mb-1">Penghapusan Selisih / Pembulatan (Opsional)</div>
                                    <div class="row g-2">
                                        <div class="col-6">
                                            <select name="rounding_type" id="ap-batch-rounding-type" class="form-select form-select-sm no-select2">
                                                <option value="none">Tidak Ada Selisih</option>
                                                <option value="underpayment">Hapus Sisa Selisih (Write-off)</option>
                                                <option value="overpayment">Kelebihan Bayar</option>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <input type="number" name="rounding_amount" id="ap-batch-rounding-amount" class="form-control form-control-sm" min="0" step="any" value="0" placeholder="Nominal selisih">
                                        </div>
                                    </div>
                                    <small class="text-muted mt-1 d-block" style="font-size: 11px;">Gunakan <strong>Hapus Sisa Selisih</strong> jika nominal TF lebih kecil karena potongan/pembulatan agar tagihan langsung Lunas.</small>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label for="ap-batch-payment-date" class="form-label fw-semibold">Tanggal Pembayaran <span class="text-danger">*</span></label>
                                <input type="date" id="ap-batch-payment-date" name="payment_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                            </div>
                            <div class="col-md-6">
                                <label for="ap-batch-payment-method" class="form-label fw-semibold">Metode Pembayaran <span class="text-danger">*</span></label>
                                <select name="payment_method" id="ap-batch-payment-method" class="form-select" required>
                                    <option value="transfer_bank">Transfer Bank</option>
                                    <option value="cash">Tunai / Kas</option>
                                    <option value="qris">QRIS</option>
                                    <option value="giro">Bilyet Giro / Cheque</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="ap-batch-bank-name" class="form-label fw-semibold">Bank / Rekening Pengirim</label>
                                <select name="bank_name" id="ap-batch-bank-name" class="form-select">
                                    <option value="">-- Pilih Rekening Bank --</option>
                                    <option value="BCA SJB">BCA SJB</option>
                                    <option value="Mandiri SJB">Mandiri SJB</option>
                                    <option value="BCA JS">BCA JS</option>
                                    <option value="Mandiri JS">Mandiri JS</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="ap-batch-reference-number" class="form-label fw-semibold">No. Bukti Transfer / Referensi / Giro</label>
                                <input type="text" id="ap-batch-reference-number" name="reference_number" class="form-control" placeholder="Contoh: TRF-20261217-01 atau No. Giro">
                            </div>
                            <div class="col-12">
                                <label for="ap-batch-notes" class="form-label fw-semibold">Catatan (Opsional)</label>
                                <textarea id="ap-batch-notes" name="notes" class="form-control" rows="2" placeholder="Catatan pembayaran tagihan sekaligus..."></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                        <button type="submit" id="btn-submit-ap-batch-payment" class="btn btn-danger fw-semibold">
                            <i class="feather icon-check-circle me-1"></i> Proses Bayar Sekaligus
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

    </div>
</div>
@endsection

@push('scripts')
    <script>
        $(function () {
            function showBsModal(id) {
                const el = document.getElementById(id);
                if (!el) return;
                if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                    (bootstrap.Modal.getInstance(el) || new bootstrap.Modal(el)).show();
                } else if (typeof $.fn.modal !== 'undefined') {
                    $('#' + id).modal('show');
                }
            }

            @if(auth()->user()?->canConfirmPayment())
            // Batch multi-select bayar tagihan hutang sekaligus (AP — persisted across search, filter, and pagination)
            const AP_SELECTION_STORAGE_KEY = 'finance_ap_selected_pos_v1';
            const apBatchJustCompleted = @json((bool) session('ap_batch_code'));
            const selectedAp = new Map();
            let currentApBatchTotal = 0;
            const fmtRpAp = (v) => 'Rp ' + Math.round(v || 0).toLocaleString('id-ID');
            const fmtRpApDec = (v) => 'Rp ' + Number(v || 0).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 });

            function saveSelectedAp() {
                try {
                    const serialized = Array.from(selectedAp.entries());
                    if (serialized.length > 0) {
                        sessionStorage.setItem(AP_SELECTION_STORAGE_KEY, JSON.stringify(serialized));
                    } else {
                        sessionStorage.removeItem(AP_SELECTION_STORAGE_KEY);
                    }
                } catch (e) {}
            }

            function loadSelectedAp() {
                try {
                    if (apBatchJustCompleted) {
                        sessionStorage.removeItem(AP_SELECTION_STORAGE_KEY);
                        return;
                    }
                    const raw = sessionStorage.getItem(AP_SELECTION_STORAGE_KEY);
                    if (!raw) return;
                    const parsed = JSON.parse(raw);
                    if (!Array.isArray(parsed)) return;
                    parsed.forEach(function (entry) {
                        if (Array.isArray(entry) && entry.length === 2 && entry[0] && entry[1]) {
                            const id = String(entry[0]);
                            selectedAp.set(id, {
                                number: String(entry[1].number || id),
                                po: String(entry[1].po || ''),
                                supplier: String(entry[1].supplier || '-'),
                                outstanding: parseFloat(entry[1].outstanding) || 0,
                            });
                        }
                    });
                } catch (e) {}
            }

            function syncVisibleApCheckboxes() {
                const $visibleCbs = $('#ap-table tbody .ap-po-checkbox');
                let checkedVisible = 0;

                $('#ap-table tbody tr[data-ap-po-id]').each(function () {
                    const rowId = String($(this).attr('data-ap-po-id') || '');
                    const canPay = String($(this).attr('data-can-batch-pay') || '0') === '1';
                    if (rowId && !canPay && selectedAp.has(rowId)) {
                        selectedAp.delete(rowId);
                    }
                });

                $visibleCbs.each(function () {
                    const $cb = $(this);
                    const id = String($cb.val());
                    const isSelected = selectedAp.has(id);
                    $cb.prop('checked', isSelected);
                    if (isSelected) {
                        checkedVisible++;
                        selectedAp.set(id, {
                            number: $cb.data('number') || id,
                            po: $cb.data('po') || '',
                            supplier: $cb.data('supplier') || '-',
                            outstanding: parseFloat($cb.data('outstanding')) || 0,
                        });
                    }
                });

                $('#select-all-ap-pos').prop('checked', $visibleCbs.length > 0 && checkedVisible === $visibleCbs.length);
            }

            function updateApBatchDiffInfo() {
                const paid = parseFloat($('#ap-batch-payment-amount').val()) || 0;
                const rType = $('#ap-batch-rounding-type').val() || 'none';
                const rAmt = parseFloat($('#ap-batch-rounding-amount').val()) || 0;
                const effective = rType === 'underpayment' ? (paid + rAmt) : paid;
                const diff = Math.round((currentApBatchTotal - effective) * 100) / 100;
                const $info = $('#ap-batch-diff-info');

                if (currentApBatchTotal <= 0) {
                    $info.text('').attr('class', 'small mt-1 fw-semibold');
                    return;
                }

                if (Math.abs(diff) <= 0.05) {
                    const text = rType === 'underpayment' && rAmt > 0
                        ? `Nominal TF ${fmtRpApDec(paid)} + hapus selisih ${fmtRpApDec(rAmt)} = Lunas seluruh tagihan terpilih.`
                        : `Nominal TF pas (${fmtRpApDec(paid)}) — seluruh tagihan terpilih langsung Lunas.`;
                    $info.text(text).attr('class', 'small mt-1 fw-semibold text-success');
                } else if (diff > 0.05) {
                    $info.text(`Kurang ${fmtRpApDec(diff)} dari total tagihan. Sisa akan tetap berstatus Sebagian, atau pilih "Hapus Sisa Selisih" untuk melunasi.`)
                        .attr('class', 'small mt-1 fw-semibold text-warning');
                } else {
                    const excess = Math.abs(diff);
                    if (rType === 'overpayment' && excess <= (rAmt + 0.05)) {
                        $info.text(`Nominal TF ${fmtRpApDec(paid)} (kelebihan bayar ${fmtRpApDec(excess)}) — seluruh tagihan terpilih Lunas.`)
                            .attr('class', 'small mt-1 fw-semibold text-success');
                    } else {
                        $info.text(`Nominal melebihi total tagihan sebesar ${fmtRpApDec(excess)}. Pilih "Kelebihan Bayar" jika disengaja.`)
                            .attr('class', 'small mt-1 fw-semibold text-danger');
                    }
                }
            }

            function refreshApBatchUI() {
                const count = selectedAp.size;
                $('#selected-ap-count').text(count);
                $('#ap-batch-modal-count').text(count);
                $('#btn-open-ap-batch-payment').prop('disabled', count === 0);
                $('#btn-submit-ap-batch-payment').prop('disabled', count === 0);
                $('#btn-clear-ap-selection').toggleClass('d-none', count === 0);

                const $hidden = $('#batch-ap-hidden-inputs').empty();
                let total = 0;
                const rows = [];

                selectedAp.forEach(function (item, id) {
                    total += item.outstanding;
                    $hidden.append($('<input>', { type: 'hidden', name: 'supplier_po_ids[]', value: id }));
                    const labelNo = item.po && item.po !== item.number ? `${item.number} (${item.po})` : item.number;
                    rows.push(
                        '<div class="d-flex justify-content-between align-items-center gap-2 py-1 border-bottom">' +
                        '<span><strong>' + $('<div>').text(labelNo).html() + '</strong> &mdash; ' + $('<div>').text(item.supplier).html() + '</span>' +
                        '<span class="d-flex align-items-center gap-2 shrink-0">' +
                        '<span class="fw-semibold text-danger">' + fmtRpAp(item.outstanding) + '</span>' +
                        '<button type="button" class="btn btn-sm btn-link text-muted p-0 btn-remove-selected-ap" data-id="' + $('<div>').text(id).html() + '" title="Hapus dari pilihan" aria-label="Hapus dari pilihan">&times;</button>' +
                        '</span>' +
                        '</div>'
                    );
                });

                currentApBatchTotal = Math.round(total * 100) / 100;
                $('#ap-batch-modal-list').html(rows.length ? rows.join('') : 'Belum ada tagihan dipilih.');
                $('#ap-batch-modal-total').text(fmtRpAp(currentApBatchTotal));
                $('#ap-batch-payment-amount').val(currentApBatchTotal > 0 ? currentApBatchTotal : 0);
                $('#ap-batch-rounding-type').val('none');
                $('#ap-batch-rounding-amount').val(0);
                updateApBatchDiffInfo();
                saveSelectedAp();
            }

            $('#ap-batch-rounding-type').on('change', function () {
                const rType = $(this).val();
                const paid = parseFloat($('#ap-batch-payment-amount').val()) || 0;
                if (rType === 'none') {
                    $('#ap-batch-rounding-amount').val(0);
                } else if (rType === 'underpayment' && currentApBatchTotal > paid) {
                    $('#ap-batch-rounding-amount').val(Math.round((currentApBatchTotal - paid) * 100) / 100);
                } else if (rType === 'overpayment' && paid > currentApBatchTotal) {
                    $('#ap-batch-rounding-amount').val(Math.round((paid - currentApBatchTotal) * 100) / 100);
                }
                updateApBatchDiffInfo();
            });

            $('#ap-batch-payment-amount, #ap-batch-rounding-amount').on('input change', updateApBatchDiffInfo);

            $(document).on('change', '.ap-po-checkbox', function () {
                const $cb = $(this);
                const id = String($cb.val());
                if ($cb.is(':checked')) {
                    selectedAp.set(id, {
                        number: $cb.data('number') || id,
                        po: $cb.data('po') || '',
                        supplier: $cb.data('supplier') || '-',
                        outstanding: parseFloat($cb.data('outstanding')) || 0,
                    });
                } else {
                    selectedAp.delete(id);
                }
                const totalCbs = $('.ap-po-checkbox').length;
                $('#select-all-ap-pos').prop('checked', totalCbs > 0 && $('.ap-po-checkbox:checked').length === totalCbs);
                refreshApBatchUI();
            });

            $('#select-all-ap-pos').on('change', function () {
                const checked = $(this).is(':checked');
                $('#ap-table tbody .ap-po-checkbox').each(function () {
                    const $cb = $(this);
                    const id = String($cb.val());
                    $cb.prop('checked', checked);
                    if (checked) {
                        selectedAp.set(id, {
                            number: $cb.data('number') || id,
                            po: $cb.data('po') || '',
                            supplier: $cb.data('supplier') || '-',
                            outstanding: parseFloat($cb.data('outstanding')) || 0,
                        });
                    } else {
                        selectedAp.delete(id);
                    }
                });
                refreshApBatchUI();
            });

            $(document).on('click', '.btn-remove-selected-ap', function () {
                const id = String($(this).attr('data-id') || '');
                if (!id) return;
                selectedAp.delete(id);
                syncVisibleApCheckboxes();
                refreshApBatchUI();
            });

            $('#btn-clear-ap-selection').on('click', function () {
                selectedAp.clear();
                syncVisibleApCheckboxes();
                refreshApBatchUI();
            });

            loadSelectedAp();
            syncVisibleApCheckboxes();
            refreshApBatchUI();

            $('#apBatchPaymentForm').on('submit', function () {
                const $btn = $('#btn-submit-ap-batch-payment');
                if ($btn.prop('disabled')) {
                    return false;
                }
                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Memproses...');
            });
            @endif

            $(document).on('click', '.btn-pay', function(e) {
                e.preventDefault();
                const id = $(this).data('id') || $(this).attr('data-id');
                const number = $(this).data('number') || $(this).attr('data-number');
                const supplier = $(this).data('supplier') || $(this).attr('data-supplier');
                const total = parseFloat($(this).data('total') || $(this).attr('data-total')) || 0;
                const outstanding = parseFloat($(this).data('outstanding') || $(this).attr('data-outstanding')) || total;

                $('#modal-purchase-id').val(id);
                $('#modal-supplier-name').val(supplier || '-');
                $('#modal-invoice-number').val(number);
                $('#modal-invoice-total').val('Rp ' + new Intl.NumberFormat('id-ID').format(total));
                $('#modal-invoice-outstanding').val('Rp ' + new Intl.NumberFormat('id-ID').format(outstanding));
                
                const amountInput = $('#modal-payment-amount');
                $('#modal-ap-extra-discount').val(0).data('base-outstanding', outstanding).attr('max', outstanding);
                amountInput.val(outstanding);
                amountInput.removeAttr('max');
                $('#ap-modal-rounding-type').val('none');
                $('#ap-modal-rounding-amount').val(0);

                showBsModal('paymentModal');
            });

            $('#formPaymentModal').on('submit', function() {
                const btn = $('#btnSubmitPayment');
                btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Memproses...');
            });

            $('#modal-ap-extra-discount').on('input change', function() {
                const base = parseFloat($(this).data('base-outstanding')) || 0;
                const disc = Math.max(0, Math.min(base, parseFloat($(this).val()) || 0));
                const net = Math.max(0, Math.round((base - disc) * 100) / 100);
                $('#modal-payment-amount').val(net).removeAttr('max');
            });

            @if($canEditAp ?? false)
            $(document).on('click', '.btn-edit-ap', function(e) {
                e.preventDefault();
                const $btn = $(this);
                const paid = parseFloat($btn.data('paid')) || 0;

                $('#formEditApModal').attr('action', $btn.data('action'));
                $('#edit-ap-po-number').text($btn.data('po-number') || '-');
                $('#edit-ap-supplier').text($btn.data('supplier') || '-');
                $('#edit-ap-reference').val($btn.data('reference') || '');
                $('#edit-ap-order-date').val($btn.data('order-date') || '');
                $('#edit-ap-due-date').val($btn.data('due-date') || '');
                $('#edit-ap-total').val($btn.data('total') || 0).attr('min', paid);
                $('#edit-ap-paid-label').text('Rp ' + new Intl.NumberFormat('id-ID').format(paid));
                $('#edit-ap-notes').val($btn.data('notes') || '');
                $('#edit-ap-items-link').attr('href', $btn.data('edit-items-url') || '#');

                showBsModal('editApModal');
            });

            $('#formEditApModal').on('submit', function() {
                const $btn = $('#btnSubmitEditAp');
                if ($btn.prop('disabled')) {
                    return false;
                }
                $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan...');
            });
            @endif
        });
    </script>
@endpush
