@extends('layouts.dashboard',
[
    'title' => 'Pelunasan Piutang',
    'pageTitle' => 'Pelunasan Piutang',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('finance.receivables').'">Piutang Usaha</a></li><li class="breadcrumb-item">Pelunasan Piutang</li>'
])

@section('content')

<div class="row">

    <div class="col-md-8">

        <div class="card">
            <div class="card-header">
                <h5 class="mb-1">Form Pelunasan Piutang</h5>
                <small class="text-muted">Input pembayaran customer untuk invoice ini</small>
            </div>

            <form id="payment-piutang-form" action="{{ route('finance.payment.store', $invoice->id) }}" method="POST">
                @csrf

                <div class="card-body">

                    @if(session('error'))
                        <div class="alert alert-danger alert-dismissible fade show">
                            {{ session('error') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif

                    <div class="mb-3">
                        <label class="form-label">Tanggal Bayar</label>
                        <input type="date"
                               name="payment_date"
                               class="form-control @error('payment_date') is-invalid @enderror"
                               value="{{ old('payment_date', date('Y-m-d')) }}">
                        @error('payment_date')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="payment-method-select" class="form-label fw-semibold">Metode Pembayaran <span class="text-danger">*</span></label>
                        <select name="method"
                                id="payment-method-select"
                                class="form-select @error('method') is-invalid @enderror @error('payment_method') is-invalid @enderror" required>
                            <option value="" {{ old('method') == '' ? 'selected' : '' }}>-- Pilih Metode Pembayaran --</option>
                            <option value="cash" {{ old('method') == 'cash' ? 'selected' : '' }}>Tunai / Cash</option>
                            <option value="transfer_bank" {{ old('method') == 'transfer_bank' ? 'selected' : '' }}>Transfer Bank</option>
                            <option value="qris" {{ old('method') == 'qris' ? 'selected' : '' }}>QRIS</option>
                            <option value="giro" {{ old('method') == 'giro' ? 'selected' : '' }}>Giro</option>
                        </select>
                        @error('method')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        @error('payment_method')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <!-- Detail Giro Section -->
                    <div id="giro-detail-box" class="card bg-light border p-3 mb-3" style="display: {{ old('method') == 'giro' ? 'block' : 'none' }};">
                        <div class="d-flex align-items-center mb-2">
                            <i class="feather icon-credit-card text-primary me-2"></i>
                            <h6 class="mb-0 fw-bold text-primary">Detail Warkat Giro</h6>
                        </div>
                        <div class="row g-2">
                            <div class="col-md-6 mb-2">
                                <label class="form-label small fw-semibold">Nama Bank <span class="text-danger">*</span></label>
                                <input type="text" name="bank_name" id="giro-bank" class="form-control @error('bank_name') is-invalid @enderror" value="{{ old('bank_name') }}" placeholder="Contoh: BCA / Mandiri / BRI">
                                @error('bank_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label small fw-semibold">No. Bilyet Giro <span class="text-danger">*</span></label>
                                <input type="text" name="giro_number" id="giro-number" class="form-control @error('giro_number') is-invalid @enderror" value="{{ old('giro_number') }}" placeholder="Nomor Bilyet Giro">
                                @error('giro_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label small fw-semibold">Tgl Jatuh Tempo Giro <span class="text-danger">*</span></label>
                                <input type="date" name="giro_due_date" id="giro-due-date" class="form-control @error('giro_due_date') is-invalid @enderror" value="{{ old('giro_due_date', date('Y-m-d', strtotime('+30 days'))) }}">
                                @error('giro_due_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6 mb-2">
                                <label class="form-label small fw-semibold">Status Giro <span class="text-danger">*</span></label>
                                <select name="giro_status" id="giro-status" class="form-select @error('giro_status') is-invalid @enderror">
                                    <option value="pending" {{ old('giro_status', 'pending') == 'pending' ? 'selected' : '' }}>Pending (Menunggu Jatuh Tempo)</option>
                                    <option value="cleared" {{ old('giro_status') == 'cleared' ? 'selected' : '' }}>Cleared (Langsung Cair)</option>
                                    <option value="rejected" {{ old('giro_status') == 'rejected' ? 'selected' : '' }}>Rejected (Ditolak)</option>
                                </select>
                                @error('giro_status') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="payment-receiving-account" class="form-label fw-semibold">Kas / Rekening Penerimaan <span class="text-danger">*</span></label>
                        <select name="receiving_account"
                                id="payment-receiving-account"
                                class="form-select @error('receiving_account') is-invalid @enderror" required>
                            <option value="">-- Pilih Kas / Rekening Penerimaan --</option>
                            <optgroup label="Kas / Tunai">
                                <option value="js" {{ old('receiving_account') == 'js' ? 'selected' : '' }}>Kas / Tunai JS</option>
                                <option value="sjb" {{ old('receiving_account') == 'sjb' ? 'selected' : '' }}>Kas / Tunai SJB</option>
                            </optgroup>
                            <optgroup label="Rekening Bank">
                                <option value="bca_sjb" {{ old('receiving_account') == 'bca_sjb' ? 'selected' : '' }}>BCA SJB</option>
                                <option value="mandiri_sjb" {{ old('receiving_account') == 'mandiri_sjb' ? 'selected' : '' }}>Mandiri SJB</option>
                                <option value="bca_js" {{ old('receiving_account') == 'bca_js' ? 'selected' : '' }}>BCA JS</option>
                                <option value="mandiri_js" {{ old('receiving_account') == 'mandiri_js' ? 'selected' : '' }}>Mandiri JS</option>
                            </optgroup>
                        </select>
                        @error('receiving_account')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">
                            <label for="payment-amount-input" class="form-label mb-0" id="payment-amount-label">Nominal Bayar</label>
                            <button type="button" id="btn-piutang-exact-cash" class="btn btn-xs btn-outline-secondary" style="display: none;">Uang Pas</button>
                        </div>
                        <input type="number"
                               id="payment-amount-input"
                               name="amount"
                               class="form-control @error('amount') is-invalid @enderror"
                               value="{{ old('amount', $invoice->outstanding_amount) }}"
                               min="0"
                               step="any">
                        @error('amount')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <small class="text-muted d-block mt-1">
                            Sisa piutang saat ini:
                            <strong>Rp {{ number_format($invoice->outstanding_amount, 2, ',', '.') }}</strong>
                            <span id="piutang-cash-hint" style="display: none;"> &bull; Untuk tunai, boleh isi lebih besar dari tagihan untuk menghitung kembalian.</span>
                        </small>
                    </div>

                    <div id="piutang-cash-change-box" class="border rounded p-3 mb-3 bg-light" style="display: none;">
                        <div class="d-flex justify-content-between align-items-center small mb-1">
                            <span class="text-muted">Tagihan Efektif</span>
                            <span class="fw-semibold text-dark" id="piutang-cash-net-due">Rp 0</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center small mb-1">
                            <span class="text-muted">Uang Tunai Diterima</span>
                            <span class="fw-semibold text-dark" id="piutang-cash-received">Rp 0</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center small mb-1">
                            <span class="text-muted">Nominal Dibukukan (Pelunasan)</span>
                            <span class="fw-semibold text-primary" id="piutang-cash-booked">Rp 0</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                            <span class="fw-bold text-dark" id="piutang-cash-change-label">Kembalian</span>
                            <span class="fw-bold fs-5 text-success" id="piutang-cash-change-amount">Rp 0</span>
                        </div>
                    </div>

                    <div class="card bg-light border p-3 mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
                            <span class="fw-semibold small text-dark">
                                <i class="feather icon-sliders me-1 text-primary"></i>Penghapusan Selisih / Pembulatan (Opsional)
                            </span>
                            @if((float) $invoice->outstanding_amount > 0 && (float) $invoice->outstanding_amount <= 50000)
                                <button type="button" id="btn-writeoff-rounding" class="btn btn-xs btn-outline-warning fw-semibold">
                                    Hapus Sisa Selisih (Rp {{ number_format($invoice->outstanding_amount, 2, ',', '.') }})
                                </button>
                            @endif
                        </div>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small mb-1">Jenis Selisih</label>
                                <select name="rounding_type" id="rounding-type-select" class="form-select form-select-sm">
                                    <option value="none" @selected(old('rounding_type', 'none') === 'none')>Tidak Ada Selisih</option>
                                    <option value="underpayment" @selected(old('rounding_type') === 'underpayment')>Kekurangan / Hapus Sisa Pembulatan (Write-off)</option>
                                    <option value="overpayment" @selected(old('rounding_type') === 'overpayment')>Kelebihan Bayar (Pembulatan Naik)</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small mb-1">Nominal Selisih (Rp)</label>
                                <input type="number"
                                       name="rounding_amount"
                                       id="rounding-amount-input"
                                       class="form-control form-control-sm"
                                       value="{{ old('rounding_amount', 0) }}"
                                       min="0"
                                       step="any"
                                       placeholder="0.00">
                            </div>
                        </div>
                        <small class="text-muted mt-1 d-block" style="font-size: 11px;">
                            Gunakan <strong>Kekurangan / Write-off</strong> jika terdapat sisa desimal kecil (misal Rp 0,06) agar invoice langsung berstatus <strong>Lunas</strong>.
                        </small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Nomor Referensi</label>
                        <input type="text"
                               name="reference_number"
                               class="form-control @error('reference_number') is-invalid @enderror"
                               value="{{ old('reference_number') }}"
                               placeholder="Contoh: No transfer / bukti setor">
                        @error('reference_number')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Catatan</label>
                        <textarea name="notes"
                                  class="form-control @error('notes') is-invalid @enderror"
                                  rows="3"
                                  placeholder="Catatan tambahan">{{ old('notes') }}</textarea>
                        @error('notes')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                </div>

                <div class="card-footer text-end">
                    <a href="{{ route('finance.showPiutang', $invoice->id) }}"
                       class="btn btn-secondary">
                        Batal
                    </a>

                    <button type="submit"
                            id="btn-submit-payment-piutang"
                            class="btn btn-success">
                        Konfirmasi &amp; Simpan Pembayaran
                    </button>
                </div>

            </form>

        </div>

        @if($invoice->payments->isNotEmpty())
        <div class="card mt-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h6 class="mb-0 fw-bold">Riwayat Pelunasan Invoice Ini</h6>
                    <small class="text-muted">{{ $invoice->payments->count() }} pembayaran tercatat</small>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>No. Payment</th>
                                <th>Tanggal</th>
                                <th>Metode / Akun</th>
                                <th class="text-end">Nominal</th>
                                <th>Catatan</th>
                                @if(auth()->user()?->role === \App\Models\User::ROLE_SUPER_ADMIN)
                                    <th class="text-end">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($invoice->payments as $pay)
                                <tr>
                                    <td class="font-monospace small fw-semibold">{{ $pay->payment_number ?: '-' }}</td>
                                    <td class="small">{{ $pay->payment_date ? \Carbon\Carbon::parse($pay->payment_date)->format('d/m/Y') : '-' }}</td>
                                    <td class="small">
                                        <span class="badge bg-light text-dark border">{{ strtoupper(str_replace('_', ' ', (string) $pay->method)) }}</span>
                                        @if($pay->bank_name || $pay->receiving_account)
                                            <div class="text-muted" style="font-size: 11px;">{{ $pay->bank_name ?: strtoupper((string) $pay->receiving_account) }}</div>
                                        @endif
                                    </td>
                                    <td class="text-end fw-semibold text-success">
                                        Rp {{ number_format($pay->amount, 2, ',', '.') }}
                                        @if($pay->change_amount !== null && (float) $pay->change_amount > 0)
                                            <div class="text-muted fw-normal" style="font-size: 11px;">
                                                Tunai: Rp {{ number_format((float) $pay->cash_received, 0, ',', '.') }} &bull; Kembalian: Rp {{ number_format((float) $pay->change_amount, 0, ',', '.') }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="small text-muted">{{ $pay->notes ?: '-' }}</td>
                                    @if(auth()->user()?->role === \App\Models\User::ROLE_SUPER_ADMIN)
                                        <td class="text-end">
                                            <button type="button"
                                                    class="btn btn-xs btn-outline-warning btn-edit-ar-payment"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editPaymentModal-{{ $pay->id }}">
                                                <i class="feather icon-edit-2 me-1"></i>Edit
                                            </button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @if(auth()->user()?->role === \App\Models\User::ROLE_SUPER_ADMIN)
            @foreach($invoice->payments as $pay)
                <div class="modal fade" id="editPaymentModal-{{ $pay->id }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <form action="{{ route('finance.ar.payments.update', [$invoice->id, $pay->id]) }}" method="POST" class="modal-content">
                            @csrf
                            @method('PUT')
                            <div class="modal-header">
                                <h6 class="modal-title fw-bold">Edit Pelunasan {{ $pay->payment_number ?: '#' . $pay->id }}</h6>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Tanggal Bayar</label>
                                    <input type="date" name="payment_date" class="form-control form-control-sm" value="{{ $pay->payment_date ? \Carbon\Carbon::parse($pay->payment_date)->format('Y-m-d') : date('Y-m-d') }}" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Nominal (Rp)</label>
                                    <input type="number" name="amount" step="0.01" min="0.01" class="form-control form-control-sm" value="{{ (float) $pay->amount }}" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Metode</label>
                                    <select name="method" class="form-select form-select-sm" required>
                                        <option value="cash" @selected($pay->method === 'cash')>Cash</option>
                                        <option value="transfer" @selected(in_array($pay->method, ['transfer', 'transfer_bank', 'bank_transfer'], true))>Transfer Bank</option>
                                        <option value="qris" @selected($pay->method === 'qris')>QRIS</option>
                                        <option value="giro" @selected(in_array($pay->method, ['giro', 'cheque'], true))>Giro / Cek</option>
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Kas / Rekening Penerimaan</label>
                                    <select name="receiving_account" class="form-select form-select-sm" required>
                                        <option value="js" @selected($pay->receiving_account === 'js')>Kas / Tunai JS</option>
                                        <option value="sjb" @selected($pay->receiving_account === 'sjb')>Kas / Tunai SJB</option>
                                        <option value="bca_sjb" @selected($pay->receiving_account === 'bca_sjb')>BCA SJB</option>
                                        <option value="mandiri_sjb" @selected($pay->receiving_account === 'mandiri_sjb')>Mandiri SJB</option>
                                        <option value="bca_js" @selected($pay->receiving_account === 'bca_js')>BCA JS</option>
                                        <option value="mandiri_js" @selected($pay->receiving_account === 'mandiri_js')>Mandiri JS</option>
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">No. Referensi</label>
                                    <input type="text" name="reference_number" class="form-control form-control-sm" value="{{ $pay->reference_number }}">
                                </div>
                                <div class="mb-0">
                                    <label class="form-label small fw-semibold">Catatan</label>
                                    <textarea name="notes" rows="2" class="form-control form-control-sm">{{ $pay->notes }}</textarea>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn btn-sm btn-primary">Simpan Perubahan</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endforeach
        @endif
        @endif

    </div>

    <div class="col-md-4">

        <div class="card">
            <div class="card-header">
                <h5 class="mb-1">Ringkasan Invoice</h5>
            </div>

            <div class="card-body">

                <div class="mb-3">
                    <small class="text-muted">No Invoice</small>
                    <h6>{{ $invoice->invoice_number }}</h6>
                </div>

                <div class="mb-3">
                    <small class="text-muted">Customer</small>
                    <h6>{{ $invoice->salesOrder->customer_name ?? '-' }}</h6>
                </div>

                <div class="mb-3">
                    <small class="text-muted">Tanggal Invoice</small>
                    <h6>{{ \Carbon\Carbon::parse($invoice->invoice_date)->format('d M Y') }}</h6>
                </div>

                <div class="mb-3">
                    <small class="text-muted">Jatuh Tempo</small>
                    <h6>
                        {{ $invoice->due_date
                            ? \Carbon\Carbon::parse($invoice->due_date)->format('d M Y')
                            : '-'
                        }}
                    </h6>
                </div>

                <hr>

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
                        Rp {{ number_format($invoice->outstanding_amount, 2, ',', '.') }}
                    </h5>
                </div>

                <hr>

                <div class="mb-3">
                    <small class="text-muted">Status</small>
                    <div>
                        @if($invoice->status == 'paid')
                            <span class="badge bg-success">Lunas</span>
                        @elseif($invoice->status == 'outstanding')
                            <span class="badge bg-warning">Outstanding</span>
                        @else
                            <span class="badge bg-secondary">
                                {{ ucfirst($invoice->status) }}
                            </span>
                        @endif
                    </div>
                </div>

            </div>
        </div>

    </div>

@endsection

@push('scripts')
<script>
$(function() {
    const invoiceTaxType = @json($invoice->tax_type ?? 'sjb_non_pajak');
    const invoiceOutstanding = {{ round((float) $invoice->outstanding_amount, 2) }};

    function formatIdrPiutang(value) {
        const num = Number(value) || 0;
        const hasDecimals = Math.abs(num - Math.round(num)) > 0.001;
        return 'Rp ' + new Intl.NumberFormat('id-ID', {
            minimumFractionDigits: hasDecimals ? 2 : 0,
            maximumFractionDigits: hasDecimals ? 2 : 0
        }).format(num);
    }

    function updatePiutangCashChange() {
        const method = $('#payment-method-select').val();
        const roundingType = $('#rounding-type-select').val() || 'none';
        const roundingAmount = Math.max(0, parseFloat($('#rounding-amount-input').val()) || 0);
        const inputVal = Math.max(0, parseFloat($('#payment-amount-input').val()) || 0);

        if (method === 'cash' && roundingType !== 'overpayment') {
            $('#payment-amount-label').text('Uang Tunai Diterima (Rp)');
            $('#piutang-cash-hint').show();
            $('#btn-piutang-exact-cash').show();
            $('#piutang-cash-change-box').show();
            $('#payment-amount-input').removeAttr('max');

            const netDue = roundingType === 'underpayment'
                ? Math.max(0, Math.round((invoiceOutstanding - roundingAmount) * 100) / 100)
                : Math.round(invoiceOutstanding * 100) / 100;
            const booked = Math.min(inputVal, netDue);
            const change = Math.max(0, Math.round((inputVal - netDue) * 100) / 100);
            const remaining = Math.max(0, Math.round((netDue - inputVal) * 100) / 100);

            $('#piutang-cash-net-due').text(formatIdrPiutang(netDue));
            $('#piutang-cash-received').text(formatIdrPiutang(inputVal));
            $('#piutang-cash-booked').text(formatIdrPiutang(booked));

            if (change > 0) {
                $('#piutang-cash-change-label').text('Kembalian');
                $('#piutang-cash-change-amount').removeClass('text-warning').addClass('text-success').text(formatIdrPiutang(change));
            } else if (remaining > 0) {
                $('#piutang-cash-change-label').text('Sisa Belum Terbayar (Sebagian)');
                $('#piutang-cash-change-amount').removeClass('text-success').addClass('text-warning').text(formatIdrPiutang(remaining));
            } else {
                $('#piutang-cash-change-label').text('Kembalian');
                $('#piutang-cash-change-amount').removeClass('text-warning').addClass('text-success').text('Rp 0 (Uang Pas)');
            }
        } else {
            $('#payment-amount-label').text('Nominal Bayar');
            $('#piutang-cash-hint').hide();
            $('#btn-piutang-exact-cash').hide();
            $('#piutang-cash-change-box').hide();
        }
    }

    function toggleGiro() {
        const method = $('#payment-method-select').val();
        if (method === 'giro') {
            $('#giro-detail-box').slideDown(200);
            $('#giro-bank, #giro-number, #giro-due-date').prop('required', true);
        } else {
            $('#giro-detail-box').slideUp(200);
            $('#giro-bank, #giro-number, #giro-due-date').prop('required', false);
        }

        if (method === 'cash' && !$('#payment-receiving-account').val()) {
            $('#payment-receiving-account').val(invoiceTaxType === 'js' ? 'js' : 'sjb');
        }

        updatePiutangCashChange();
    }

    $('#payment-method-select').on('change', toggleGiro);
    $('#payment-amount-input, #rounding-type-select, #rounding-amount-input').on('input change', updatePiutangCashChange);
    $('#btn-piutang-exact-cash').on('click', function() {
        const roundingType = $('#rounding-type-select').val() || 'none';
        const roundingAmount = Math.max(0, parseFloat($('#rounding-amount-input').val()) || 0);
        const netDue = roundingType === 'underpayment'
            ? Math.max(0, Math.round((invoiceOutstanding - roundingAmount) * 100) / 100)
            : Math.round(invoiceOutstanding * 100) / 100;
        $('#payment-amount-input').val(netDue).trigger('input');
    });
    toggleGiro();
    $('#btn-writeoff-rounding').on('click', function() {
        const sisa = {{ round((float) $invoice->outstanding_amount, 2) }};
        $('#payment-amount-input').val(0);
        $('#rounding-type-select').val('underpayment');
        $('#rounding-amount-input').val(sisa);
        if (!$('#payment-method-select').val()) {
            $('#payment-method-select').val('cash').trigger('change');
        }
    });
    $('#payment-piutang-form').on('submit', function() {
        $('#btn-submit-payment-piutang').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Memproses...');
    });
});
</script>
@endpush