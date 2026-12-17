@extends('layouts.dashboard',
[
    'title' => 'Detail Piutang',
    'pageTitle' => 'Detail Piutang',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('finance.receivables').'">Piutang Usaha</a></li><li class="breadcrumb-item">Detail Piutang</li>'
])

@section('content')

@if(session('status') || session('success'))
    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
        {{ session('status') ?? session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

<div class="row">

    <div class="col-md-8">

        <div class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="mb-1">Informasi Invoice</h5>
                    <small class="text-muted">Detail tagihan customer</small>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-1">
                    @if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
                        <button type="button"
                                class="btn btn-sm btn-outline-warning fw-semibold me-1"
                                id="btn-open-edit-ar-detail"
                                data-bs-toggle="modal"
                                data-bs-target="#editArDetailModal"
                                data-toggle="modal"
                                data-target="#editArDetailModal">
                            <i class="feather icon-edit me-1"></i> Edit Piutang
                        </button>
                    @endif
                    <span class="badge {{ str_starts_with((string) $invoice->tax_type, 'sjb') ? 'bg-primary' : 'bg-info text-dark' }}">
                        {{ strtoupper(str_replace('_', ' ', (string) $invoice->tax_type)) }}
                    </span>
                    @if(($invoice->invoice_type ?? '') === 'gabungan')
                        <span class="badge bg-secondary">GABUNGAN</span>
                    @endif
                    @if($invoice->is_revised)
                        <span class="badge bg-warning text-dark">
                            Sudah Diubah{{ ($invoice->revision_count ?? 0) > 1 ? ' (' . $invoice->revision_count . 'x)' : '' }}
                        </span>
                    @endif
                </div>
            </div>

            <div class="card-body">

                <table class="table table-bordered">
                    <tr>
                        <th width="30%">No Invoice</th>
                        <td class="fw-semibold">{{ $invoice->invoice_number }}</td>
                    </tr>

                    <tr>
                        <th>No. Faktur Pajak</th>
                        <td>
                            <form method="POST" action="{{ route('finance.invoices.update-faktur', $invoice->id) }}" class="d-flex flex-wrap align-items-center gap-2">
                                @csrf
                                <input type="text" name="faktur_number" value="{{ old('faktur_number', $invoice->faktur_number) }}" class="form-control form-control-sm" style="max-width: 280px;" placeholder="Masukkan No. Seri Faktur Pajak">
                                <button type="submit" class="btn btn-sm btn-outline-primary">Simpan</button>
                            </form>
                        </td>
                    </tr>

                    <tr>
                        <th>Customer</th>
                        <td>{{ $invoice->salesOrder->customer_name ?? '-' }}</td>
                    </tr>

                    <tr>
                        <th>Sales Order</th>
                        <td>{{ $invoice->salesOrder->id ?? '-' }}</td>
                    </tr>

                    @if(!empty($invoice->transferred_from_display))
                    <tr>
                        <th>Pindahan / Gabungan dari JS</th>
                        <td>
                            <div class="fw-semibold text-dark">{{ $invoice->transferred_from_display }}</div>
                            @if(!empty($invoice->transfer_reason))
                                <small class="text-muted d-block">Alasan: {{ $invoice->transfer_reason }}</small>
                            @endif
                            @if($invoice->transferred_at)
                                <small class="text-muted">Dipindahkan pada {{ $invoice->transferred_at->format('d M Y H:i') }} oleh {{ $invoice->transferred_by ?? 'Admin' }}</small>
                            @endif
                        </td>
                    </tr>
                    @endif

                    @if($invoice->is_revised)
                    <tr>
                        <th>Status Revisi</th>
                        <td>
                            <span class="badge bg-warning text-dark">Sudah Diubah{{ ($invoice->revision_count ?? 0) > 1 ? ' (' . $invoice->revision_count . 'x)' : '' }}</span>
                            <div class="small text-muted mt-1">
                                Terakhir diubah {{ $invoice->revised_at ? $invoice->revised_at->format('d M Y H:i') : '-' }} oleh <strong>{{ $invoice->revised_by ?? 'Admin' }}</strong>
                                @if(!empty($invoice->revision_note))
                                    <br>{{ $invoice->revision_note }}
                                @endif
                            </div>
                        </td>
                    </tr>
                    @endif

                    <tr>
                        <th>Tanggal Invoice</th>
                        <td>{{ \Carbon\Carbon::parse($invoice->invoice_date)->format('d M Y') }}</td>
                    </tr>

                    <tr>
                        <th>Jatuh Tempo</th>
                        <td>
                            {{ $invoice->due_date
                                ? \Carbon\Carbon::parse($invoice->due_date)->format('d M Y')
                                : '-'
                            }}
                        </td>
                    </tr>

                    <tr>
                        <th>Status</th>
                        <td>
                            @if($invoice->status == 'paid')
                                <span class="badge bg-success">Lunas</span>
                            @elseif($invoice->status == 'outstanding')
                                <span class="badge bg-warning">Outstanding</span>
                            @else
                                <span class="badge bg-secondary">
                                    {{ ucfirst($invoice->status) }}
                                </span>
                            @endif
                        </td>
                    </tr>
                </table>

            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header">
                <h5 class="mb-1">Riwayat Pembayaran</h5>
                <small class="text-muted">Daftar pembayaran yang sudah masuk</small>
            </div>

            <div class="card-body">

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>No Payment</th>
                                <th>Tanggal Bayar</th>
                                <th>Metode</th>
                                <th>Detail Pembayaran / Giro</th>
                                <th>Rekening</th>
                                <th class="text-end">Nominal</th>
                                <th class="text-center">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse($invoice->payments as $payment)
                                <tr>
                                    <td class="fw-semibold">
                                        {{ $payment->payment_number }}
                                        @if(!empty($payment->batch_code) && (($arBatchCounts[$payment->batch_code] ?? 0) > 1))
                                            <div>
                                                <a href="{{ route('finance.ar.batch-receipt', $payment->batch_code) }}" target="_blank" class="badge bg-light-success text-success border text-decoration-none" title="Lihat Bukti Pelunasan Gabungan">
                                                    <i class="feather icon-layers me-1"></i>Batch: {{ $payment->batch_code }}
                                                </a>
                                            </div>
                                        @endif
                                    </td>

                                    <td>
                                        {{ \Carbon\Carbon::parse($payment->payment_date)->format('d M Y') }}
                                    </td>

                                    <td>
                                        <span class="badge bg-light-primary text-primary">{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</span>
                                    </td>

                                    <td>
                                        @if($payment->method === 'giro')
                                            <div><strong>Bank:</strong> {{ $payment->bank_name ?? '-' }}</div>
                                            <div><small class="text-muted">No. Giro:</small> {{ $payment->giro_number ?? $payment->reference_number ?? '-' }}</div>
                                            <div><small class="text-muted">Jatuh Tempo:</small> {{ $payment->giro_due_date ? \Carbon\Carbon::parse($payment->giro_due_date)->format('d M Y') : '-' }}</div>
                                            <div class="mt-1">
                                                @if($payment->giro_status === 'cleared')
                                                    <span class="badge bg-success">Cair</span>
                                                @elseif($payment->giro_status === 'rejected')
                                                    <span class="badge bg-danger">Ditolak</span>
                                                @else
                                                    <span class="badge bg-warning text-dark">Pending (Belum Cair)</span>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-muted">{{ $payment->reference_number ?: '-' }}</span>
                                        @endif
                                    </td>

                                    <td>{{ strtoupper($payment->receiving_account) }}</td>

                                    <td class="text-end fw-bold text-success">
                                        Rp {{ number_format($payment->amount, 0, ',', '.') }}
                                        @if($payment->change_amount !== null && (float) $payment->change_amount > 0)
                                            <div class="text-muted fw-normal" style="font-size: 11px;">
                                                Tunai: Rp {{ number_format((float) $payment->cash_received, 0, ',', '.') }} &bull; Kembalian: Rp {{ number_format((float) $payment->change_amount, 0, ',', '.') }}
                                            </div>
                                        @endif
                                    </td>

                                    <td class="text-center">
                                        <div class="d-flex justify-content-center flex-wrap gap-1">
                                            <a href="{{ route('finance.payments.receipt', $payment->id) }}" target="_blank" class="btn btn-sm btn-outline-dark" title="Print Kwitansi Pembayaran">
                                                <i class="feather icon-printer"></i> Print
                                            </a>
                                            @if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-warning btn-edit-ar-payment"
                                                        title="Edit Pembayaran (Khusus Super Admin)"
                                                        data-action="{{ route('finance.ar.payments.update', [$invoice->id, $payment->id]) }}"
                                                        data-number="{{ $payment->payment_number }}"
                                                        data-amount="{{ (float) $payment->amount }}"
                                                        data-date="{{ $payment->payment_date ? \Carbon\Carbon::parse($payment->payment_date)->format('Y-m-d') : date('Y-m-d') }}"
                                                        data-method="{{ $payment->method }}"
                                                        data-account="{{ $payment->receiving_account }}"
                                                        data-reference="{{ $payment->reference_number ?? '' }}"
                                                        data-notes="{{ $payment->notes ?? '' }}">
                                                    <i class="feather icon-edit"></i> Edit
                                                </button>
                                                <form action="{{ route('finance.ar.payments.destroy', [$invoice->id, $payment->id]) }}"
                                                      method="POST"
                                                      class="d-inline"
                                                      onsubmit="if (!confirm('Hapus pelunasan {{ $payment->payment_number }} (Rp {{ number_format((float) $payment->amount, 0, ',', '.') }})? Sisa piutang invoice akan dihitung ulang.')) { return false; } this.querySelector('button[type=submit]').disabled = true;">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                            class="btn btn-sm btn-outline-danger"
                                                            title="Hapus Pelunasan (Khusus Super Admin)"
                                                            aria-label="Hapus Pelunasan {{ $payment->payment_number }}">
                                                        <i class="feather icon-trash-2"></i> Hapus
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted">
                                        Belum ada pembayaran.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>

                    </table>
                </div>

            </div>
        </div>

    </div>

    <div class="col-md-4">

        <div class="card">
            <div class="card-header">
                <h5 class="mb-1">Ringkasan Piutang</h5>
            </div>

            <div class="card-body">

                <div class="mb-3">
                    <small class="text-muted">Total Tagihan</small>
                    <h5>
                        Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}
                    </h5>
                </div>

                <div class="mb-3">
                    <small class="text-muted">Sudah Terbayar</small>
                    <h5 class="text-success">
                        Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}
                    </h5>
                </div>

                <div class="mb-3">
                    <small class="text-muted">Sisa Piutang</small>
                    <h5 class="text-danger">
                        Rp {{ number_format($invoice->outstanding_amount, 0, ',', '.') }}
                    </h5>
                </div>

                <hr>

                <a href="{{ route('finance.invoices.print', ['invoice' => $invoice->id, 'mode' => 'html']) }}" target="_blank"
                   class="btn btn-outline-dark w-100 mb-2">
                    <i class="feather icon-printer me-1"></i> Print Invoice (PDF)
                </a>

                <a href="{{ route('finance.invoices.receipt', $invoice->id) }}" target="_blank"
                   class="btn btn-outline-success w-100 mb-2">
                    <i class="feather icon-file-text me-1"></i> Print Bukti Pelunasan (PDF)
                </a>

                @if($invoice->status != 'paid' && $invoice->status != 'cancelled')
                    @if(auth()->user()?->canConfirmPayment())
                        <a href="{{ route('finance.payment.form', $invoice->id) }}"
                           class="btn btn-success w-100 mb-2">
                            <i class="feather icon-check-circle me-1"></i> Konfirmasi Pelunasan Piutang
                        </a>
                    @else
                        <div class="alert alert-warning small py-2 mb-2">
                            <i class="feather icon-clock me-1"></i> Menunggu konfirmasi metode pembayaran dari Finance.
                        </div>
                    @endif
                    <button type="button" class="btn btn-primary w-100" data-bs-toggle="modal" data-bs-target="#sendInvoiceEmailModal" data-toggle="modal" data-target="#sendInvoiceEmailModal">
                        <i class="feather icon-mail me-1"></i> Kirim Tagihan by Email
                    </button>
                @elseif($invoice->status == 'paid')
                    <button class="btn btn-secondary w-100" disabled>
                        Invoice Sudah Lunas
                    </button>
                @endif

                <a href="{{ route('finance.receivables') }}"
                   class="btn btn-light w-100 mt-2">
                    Kembali
                </a>

            </div>
        </div>

    </div>

</div>

<!-- Modal Kirim Email Tagihan -->
<div class="modal fade" id="sendInvoiceEmailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('finance.invoices.send-email', $invoice->id) }}">
                @csrf
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title text-white fw-bold"><i class="feather icon-mail me-1"></i> Kirim Tagihan by Email</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">No. Invoice</label>
                        <input type="text" class="form-control" value="{{ $invoice->invoice_number }}" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Customer</label>
                        <input type="text" class="form-control" value="{{ $invoice->salesOrder->customer_name ?? '-' }}" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Tujuan <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control" value="{{ $invoice->salesOrder?->customer?->email ?? '' }}" placeholder="contoh: finance@perusahaan.com" required>
                        <small class="text-muted">Rincian invoice dan nomor rekening transfer akan dikirim ke alamat email ini.</small>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Pesan Tambahan (Opsional)</label>
                        <textarea name="message" class="form-control" rows="3" placeholder="Pesan khusus untuk client"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="feather icon-send me-1"></i> Kirim Tagihan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
<!-- Edit Piutang Modal (Khusus Super Admin) -->
<div class="modal fade" id="editArDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="{{ route('finance.ar.update', $invoice->id) }}" method="POST" class="modal-content" id="formEditArDetailModal">
            @csrf
            @method('PUT')
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title text-white fw-bold">Edit Piutang (AR)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-semibold">Tanggal Invoice <span class="text-danger">*</span></label>
                        <input type="date" name="invoice_date" class="form-control" value="{{ old('invoice_date', $invoice->invoice_date ? \Carbon\Carbon::parse($invoice->invoice_date)->format('Y-m-d') : '') }}" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-semibold">Jatuh Tempo</label>
                        <input type="date" name="due_date" class="form-control" value="{{ old('due_date', $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('Y-m-d') : '') }}">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">No. Faktur Pajak</label>
                    <input type="text" name="faktur_number" class="form-control" maxlength="255" value="{{ old('faktur_number', $invoice->faktur_number) }}">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Total Tagihan (Rp) <span class="text-danger">*</span></label>
                    <input type="number" name="grand_total" class="form-control" min="{{ (float) $invoice->paid_amount }}" step="0.01" value="{{ old('grand_total', (float) $invoice->grand_total) }}" required>
                    <small class="text-muted">Sudah terbayar: <strong class="text-success">Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}</strong>.</small>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-semibold">Catatan Revisi</label>
                    <input type="text" name="notes" class="form-control" placeholder="Alasan perubahan data piutang...">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning fw-semibold" id="btnSubmitEditArDetail">
                    <i class="feather icon-save me-1"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit AR Payment Modal (Khusus Super Admin) -->
<div class="modal fade" id="editArPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form action="" method="POST" class="modal-content" id="formEditArPaymentModal">
            @csrf
            @method('PUT')
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title text-white fw-bold">Edit Pembayaran Piutang</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 bg-light p-2 rounded">
                    <label class="form-label text-muted mb-0 small">No. Pembayaran</label>
                    <div class="fw-bold text-dark" id="edit-ar-pay-number">-</div>
                </div>
                <div class="mb-3">
                    <label for="edit-ar-pay-amount" class="form-label fw-semibold">Jumlah Pembayaran (Rp) <span class="text-danger">*</span></label>
                    <input type="number" name="amount" id="edit-ar-pay-amount" class="form-control" min="0.01" step="0.01" required>
                </div>
                <div class="mb-3">
                    <label for="edit-ar-pay-date" class="form-label fw-semibold">Tanggal Bayar <span class="text-danger">*</span></label>
                    <input type="date" name="payment_date" id="edit-ar-pay-date" class="form-control" required>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="edit-ar-pay-method" class="form-label fw-semibold">Metode <span class="text-danger">*</span></label>
                        <select name="method" id="edit-ar-pay-method" class="form-select" required>
                            <option value="cash">Cash</option>
                            <option value="transfer">Transfer</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="qris">QRIS</option>
                            <option value="giro">Giro</option>
                            <option value="cheque">Cheque</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="edit-ar-pay-account" class="form-label fw-semibold">Rekening <span class="text-danger">*</span></label>
                        <input type="text" name="receiving_account" id="edit-ar-pay-account" class="form-control" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="edit-ar-pay-reference" class="form-label fw-semibold">No. Referensi / Bukti</label>
                    <input type="text" name="reference_number" id="edit-ar-pay-reference" class="form-control" maxlength="255">
                </div>
                <div class="mb-0">
                    <label for="edit-ar-pay-notes" class="form-label fw-semibold">Catatan</label>
                    <textarea name="notes" id="edit-ar-pay-notes" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning fw-semibold" id="btnSubmitEditArPayment">
                    <i class="feather icon-save me-1"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@if(auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
@push('scripts')
<script>
$(function () {
    $('#formEditArDetailModal').on('submit', function () {
        const $btn = $('#btnSubmitEditArDetail');
        if ($btn.prop('disabled')) return false;
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan...');
    });

    $(document).on('click', '.btn-edit-ar-payment', function () {
        const $btn = $(this);
        $('#formEditArPaymentModal').attr('action', $btn.data('action'));
        $('#edit-ar-pay-number').text($btn.data('number') || '-');
        $('#edit-ar-pay-amount').val($btn.data('amount') || 0);
        $('#edit-ar-pay-date').val($btn.data('date') || '');
        $('#edit-ar-pay-method').val($btn.data('method') || 'cash');
        $('#edit-ar-pay-account').val($btn.data('account') || '');
        $('#edit-ar-pay-reference').val($btn.data('reference') || '');
        $('#edit-ar-pay-notes').val($btn.data('notes') || '');

        if (typeof $.fn.modal !== 'undefined') {
            $('#editArPaymentModal').modal('show');
        } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            new bootstrap.Modal(document.getElementById('editArPaymentModal')).show();
        }
    });

    $('#formEditArPaymentModal').on('submit', function () {
        const $btn = $('#btnSubmitEditArPayment');
        if ($btn.prop('disabled')) return false;
        $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan...');
    });
});
</script>
@endpush
@endif