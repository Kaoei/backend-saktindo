@extends('layouts.dashboard', [
    'title' => 'Piutang Usaha',
    'pageTitle' => 'Piutang Usaha',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item">Finance</li><li class="breadcrumb-item">Piutang Usaha</li>'
])

@push('styles')
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
@endpush

@section('content')
<div class="row">
    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <h6>Total Outstanding</h6>
                <h4 class="text-warning">
                    {{ $outstandingCount }} Invoice
                </h4>
                <small>
                    Rp {{ number_format($totalOutstanding, 0, ',', '.') }}
                </small>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <h6>Lewat Tempo</h6>
                <h4 class="text-danger">
                    {{ $overdueCount }} Invoice
                </h4>
                <small>
                    Rp {{ number_format($overdueAmount, 0, ',', '.') }}
                </small>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <h6>Total Pemasukan</h6>
                <h4 class="text-success">
                    {{ $paymentCount }} Pembayaran
                </h4>
                <small>
                    Rp {{ number_format($totalPaid, 0, ',', '.') }}
                </small>
            </div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card">
            <div class="card-body">
                <h6>Invoice Lunas</h6>
                <h4 class="text-primary">
                    {{ $paidCount }} Invoice
                </h4>
                <small>
                    Rp {{ number_format($paidAmount, 0, ',', '.') }}
                </small>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-1">Daftar Piutang Usaha</h5>
                    <small class="text-muted">
                        Daftar invoice customer dan status pembayarannya
                    </small>
                </div>
            </div>

            <div class="card-body">
                @if(session('success') || session('status'))
                    <div class="alert alert-success alert-dismissible fade show">
                        {{ session('success') ?? session('status') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                @if(session('error'))
                    <div class="alert alert-danger alert-dismissible fade show">
                        {{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                <div class="table-responsive">
                    <table id="receivable-table" class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>No Invoice</th>
                                <th>Customer</th>
                                <th>Tanggal Invoice</th>
                                <th>Jatuh Tempo</th>
                                <th>Total Tagihan</th>
                                <th>Terbayar</th>
                                <th>Sisa Piutang</th>
                                <th>Status</th>
                                <th width="180" class="text-end">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            @forelse($invoices as $invoice)
                                <tr>
                                    <td class="fw-semibold">
                                        {{ $invoice->invoice_number }}
                                    </td>
                                    <td>
                                        {{ $invoice->salesOrder->customer_name ?? '-' }}
                                    </td>
                                    <td>
                                        {{ \Carbon\Carbon::parse($invoice->invoice_date)->format('d M Y') }}
                                    </td>
                                    <td>
                                        {{ $invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date)->format('d M Y') : '-' }}
                                    </td>
                                    <td>
                                        Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}
                                    </td>
                                    <td class="text-success">
                                        Rp {{ number_format($invoice->paid_amount, 0, ',', '.') }}
                                    </td>
                                    <td>
                                        <strong class="text-danger">
                                            Rp {{ number_format($invoice->outstanding_amount, 0, ',', '.') }}
                                        </strong>
                                    </td>
                                    <td>
                                        @if($invoice->status == 'paid')
                                            <span class="badge bg-success">Lunas</span>
                                        @elseif($invoice->status == 'outstanding')
                                            <span class="badge bg-warning text-dark">Outstanding</span>
                                        @else
                                            <span class="badge bg-secondary">{{ ucfirst($invoice->status) }}</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <a href="{{ route('finance.showPiutang', $invoice->id) }}" class="btn btn-sm btn-outline-primary" title="Detail Invoice">
                                                <i class="feather icon-eye"></i>
                                            </a>

                                            @if($invoice->status != 'paid' && $invoice->outstanding_amount > 0 && auth()->user()?->canConfirmPayment())
                                                <button type="button" class="btn btn-sm btn-success btn-pay text-white"
                                                    data-id="{{ $invoice->id }}"
                                                    data-number="{{ $invoice->invoice_number }}"
                                                    data-customer="{{ $invoice->salesOrder->customer_name ?? '-' }}"
                                                    data-tax-type="{{ $invoice->tax_type }}"
                                                    data-outstanding="{{ $invoice->outstanding_amount }}"
                                                    data-action="{{ route('finance.payment.store', $invoice->id) }}"
                                                    data-toggle="modal"
                                                    data-target="#paymentModal"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#paymentModal"
                                                    title="Konfirmasi Pelunasan Piutang">
                                                    <i class="feather icon-credit-card me-1"></i>Konfirmasi Pelunasan
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Pelunasan Piutang -->
<div class="modal fade" id="paymentModal" tabindex="-1" aria-labelledby="paymentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form id="paymentModalForm" action="" method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="paymentModalLabel">Catat Pelunasan Piutang</h5>
                <button type="button" class="btn-close close" data-dismiss="modal" data-bs-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label text-muted mb-0">No. Invoice</label>
                    <input type="text" class="form-control-plaintext fw-bold p-0 text-dark" id="modal-invoice-number" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label text-muted mb-0">Customer</label>
                    <input type="text" class="form-control-plaintext fw-bold p-0 text-dark" id="modal-customer-name" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label text-muted mb-0">Sisa Piutang (Outstanding)</label>
                    <input type="text" class="form-control-plaintext text-danger fw-bold p-0 fs-5" id="modal-invoice-outstanding-display" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label">Tanggal Pembayaran <span class="text-danger">*</span></label>
                    <input type="date" name="payment_date" class="form-control" value="{{ date('Y-m-d') }}" required>
                </div>
                <div class="mb-3">
                    <label for="modal-payment-method" class="form-label fw-semibold">Metode Pembayaran <span class="text-danger">*</span></label>
                    <select name="method" id="modal-payment-method" class="form-select" required>
                        <option value="">-- Pilih Metode Pembayaran --</option>
                        <option value="cash">Tunai / Cash</option>
                        <option value="transfer_bank">Transfer Bank</option>
                        <option value="qris">QRIS</option>
                        <option value="giro">Giro / Cheque</option>
                    </select>
                </div>

                <!-- Detail Giro Container (Tampil hanya jika metode Giro) -->
                <div id="modal-giro-fields" class="card bg-light border p-3 mb-3" style="display: none;">
                    <div class="d-flex align-items-center mb-2">
                        <i class="feather icon-credit-card text-primary me-2"></i>
                        <h6 class="mb-0 fw-bold text-primary">Detail Warkat Giro</h6>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6 mb-2">
                            <label class="form-label small fw-semibold">Nama Bank <span class="text-danger">*</span></label>
                            <input type="text" name="bank_name" id="modal-giro-bank" class="form-control form-control-sm" placeholder="Contoh: BCA / Mandiri / BRI">
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label small fw-semibold">No. Bilyet Giro <span class="text-danger">*</span></label>
                            <input type="text" name="giro_number" id="modal-giro-number" class="form-control form-control-sm" placeholder="Nomor Bilyet Giro">
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label small fw-semibold">Tgl Jatuh Tempo Giro <span class="text-danger">*</span></label>
                            <input type="date" name="giro_due_date" id="modal-giro-due-date" class="form-control form-control-sm" value="{{ date('Y-m-d', strtotime('+30 days')) }}">
                        </div>
                        <div class="col-md-6 mb-2">
                            <label class="form-label small fw-semibold">Status Giro <span class="text-danger">*</span></label>
                            <select name="giro_status" id="modal-giro-status" class="form-select form-select-sm">
                                <option value="pending">Pending (Menunggu Jatuh Tempo)</option>
                                <option value="cleared">Cleared (Langsung Cair)</option>
                                <option value="rejected">Rejected (Ditolak)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="modal-receiving-account" class="form-label fw-semibold">Kas / Rekening Penerimaan <span class="text-danger">*</span></label>
                    <select name="receiving_account" id="modal-receiving-account" class="form-select" required>
                        <option value="">-- Pilih Kas / Rekening Penerimaan --</option>
                        <optgroup label="Kas / Tunai">
                            <option value="js">Kas / Tunai JS</option>
                            <option value="sjb">Kas / Tunai SJB</option>
                        </optgroup>
                        <optgroup label="Rekening Bank">
                            <option value="bca_sjb">BCA SJB</option>
                            <option value="mandiri_sjb">Mandiri SJB</option>
                            <option value="bca_js">BCA JS</option>
                            <option value="mandiri_js">Mandiri JS</option>
                        </optgroup>
                    </select>
                </div>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-1 mb-1">
                        <label for="modal-payment-amount" class="form-label mb-0" id="rec-modal-amount-label">Jumlah Pembayaran (Rp) <span class="text-danger">*</span></label>
                        <button type="button" id="btn-rec-exact-cash" class="btn btn-xs btn-outline-secondary" style="display: none;">Uang Pas</button>
                    </div>
                    <input type="number" name="amount" id="modal-payment-amount" class="form-control" min="0.01" step="0.01" required>
                    <small class="form-text text-muted mt-1" id="rec-cash-hint" style="display: none;">
                        Masukkan uang tunai yang diterima dari customer (contoh: tagihan 30.000, bayar 50.000 &rarr; kembalian 20.000).
                    </small>
                </div>
                <div id="rec-cash-change-box" class="border rounded p-2 mb-3 bg-light" style="display: none;">
                    <div class="d-flex justify-content-between align-items-center small mb-1">
                        <span class="text-muted">Sisa Tagihan</span>
                        <span class="fw-semibold text-dark" id="rec-cash-net-due">Rp 0</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center small mb-1">
                        <span class="text-muted">Uang Tunai Diterima</span>
                        <span class="fw-semibold text-dark" id="rec-cash-received">Rp 0</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center small mb-1">
                        <span class="text-muted">Nominal Dibukukan (Pelunasan)</span>
                        <span class="fw-semibold text-primary" id="rec-cash-booked">Rp 0</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-1 border-top">
                        <span class="fw-bold text-dark" id="rec-cash-change-label">Kembalian</span>
                        <span class="fw-bold fs-6 text-success" id="rec-cash-change-amount">Rp 0</span>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Nomor Referensi (Opsional)</label>
                    <input type="text" name="reference_number" class="form-control" placeholder="Contoh: No. transfer / bukti setor">
                </div>
                <div class="mb-3">
                    <label class="form-label">Catatan (Opsional)</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Catatan pelunasan"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal" data-bs-dismiss="modal">Batal</button>
                <button type="submit" id="btn-submit-receivable-payment" class="btn btn-success fw-semibold">Konfirmasi &amp; Simpan Pelunasan</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/dataTables.bootstrap5.min.js"></script>

<script>
$(function () {
    $('#receivable-table').DataTable({
        pageLength: 25,
        order: [[2, 'desc']],
        language: {
            emptyTable: 'Belum ada data piutang usaha.'
        },
        columnDefs: [
            {
                orderable: false,
                targets: [8]
            }
        ]
    });

    let activeTaxType = 'sjb_non_pajak';
    let activeOutstanding = 0;

    function formatIdrRec(value) {
        const num = Number(value) || 0;
        const hasDecimals = Math.abs(num - Math.round(num)) > 0.001;
        return 'Rp ' + new Intl.NumberFormat('id-ID', {
            minimumFractionDigits: hasDecimals ? 2 : 0,
            maximumFractionDigits: hasDecimals ? 2 : 0
        }).format(num);
    }

    function updateRecCashChange() {
        const method = $('#modal-payment-method').val();
        const inputVal = Math.max(0, parseFloat($('#modal-payment-amount').val()) || 0);

        if (method === 'cash') {
            $('#rec-modal-amount-label').html('Uang Tunai Diterima (Rp) <span class="text-danger">*</span>');
            $('#rec-cash-hint').show();
            $('#btn-rec-exact-cash').show();
            $('#rec-cash-change-box').show();
            $('#modal-payment-amount').removeAttr('max');

            const netDue = Math.round(activeOutstanding * 100) / 100;
            const booked = Math.min(inputVal, netDue);
            const change = Math.max(0, Math.round((inputVal - netDue) * 100) / 100);
            const remaining = Math.max(0, Math.round((netDue - inputVal) * 100) / 100);

            $('#rec-cash-net-due').text(formatIdrRec(netDue));
            $('#rec-cash-received').text(formatIdrRec(inputVal));
            $('#rec-cash-booked').text(formatIdrRec(booked));

            if (change > 0) {
                $('#rec-cash-change-label').text('Kembalian');
                $('#rec-cash-change-amount').removeClass('text-warning').addClass('text-success').text(formatIdrRec(change));
            } else if (remaining > 0) {
                $('#rec-cash-change-label').text('Sisa Belum Terbayar (Sebagian)');
                $('#rec-cash-change-amount').removeClass('text-success').addClass('text-warning').text(formatIdrRec(remaining));
            } else {
                $('#rec-cash-change-label').text('Kembalian');
                $('#rec-cash-change-amount').removeClass('text-warning').addClass('text-success').text('Rp 0 (Uang Pas)');
            }
        } else {
            $('#rec-modal-amount-label').html('Jumlah Pembayaran (Rp) <span class="text-danger">*</span>');
            $('#rec-cash-hint').hide();
            $('#btn-rec-exact-cash').hide();
            $('#rec-cash-change-box').hide();
            if (activeOutstanding > 0) {
                $('#modal-payment-amount').attr('max', activeOutstanding);
            }
        }
    }

    function toggleGiroFields() {
        const method = $('#modal-payment-method').val();
        if (method === 'giro') {
            $('#modal-giro-fields').slideDown(200);
            $('#modal-giro-bank, #modal-giro-number, #modal-giro-due-date').prop('required', true);
        } else {
            $('#modal-giro-fields').slideUp(200);
            $('#modal-giro-bank, #modal-giro-number, #modal-giro-due-date').prop('required', false);
        }
        if (method === 'cash' && !$('#modal-receiving-account').val()) {
            $('#modal-receiving-account').val(activeTaxType === 'js' ? 'js' : 'sjb').trigger('change');
        }
        updateRecCashChange();
    }

    $('#modal-payment-method').on('change', toggleGiroFields);
    $('#modal-payment-amount').on('input change', updateRecCashChange);
    $('#btn-rec-exact-cash').on('click', function () {
        $('#modal-payment-amount').val(activeOutstanding).trigger('input');
    });

    $('#paymentModalForm').on('submit', function () {
        $('#btn-submit-receivable-payment').prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Memproses...');
    });

    $(document).on('click', '.btn-pay', function (e) {
        e.preventDefault();
        const action = $(this).data('action');
        const number = $(this).data('number');
        const customer = $(this).data('customer') || '-';
        const outstanding = parseFloat($(this).data('outstanding')) || 0;
        activeOutstanding = outstanding;
        activeTaxType = String($(this).data('tax-type') || 'sjb_non_pajak');

        $('#paymentModalForm').attr('action', action);
        $('#modal-invoice-number').val(number);
        $('#modal-customer-name').val(customer);
        $('#modal-invoice-outstanding-display').val('Rp ' + new Intl.NumberFormat('id-ID').format(outstanding));
        $('#modal-payment-amount').val(outstanding).removeAttr('max');

        $('#modal-payment-method').val('');
        $('#modal-receiving-account').val('');
        $('#btn-submit-receivable-payment').prop('disabled', false).text('Konfirmasi & Simpan Pelunasan');
        toggleGiroFields();

        if (typeof $.fn.modal !== 'undefined') {
            $('#paymentModal').modal('show');
        } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
            new bootstrap.Modal(document.getElementById('paymentModal')).show();
        }
    });
});
</script>
@endpush