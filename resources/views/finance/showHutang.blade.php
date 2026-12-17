@extends('layouts.dashboard', [
    'title' => 'Detail Hutang Supplier',
    'pageTitle' => 'Detail Hutang Supplier',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('finance.ap').'">Hutang (AP)</a></li><li class="breadcrumb-item">Detail Hutang</li>'
])

@section('content')
<div class="row">
    <div class="col-12">
        @if(session('status') || session('success'))
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
                <i class="feather icon-check-circle me-1"></i> {{ session('status') ?? session('success') }}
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
    </div>

    <div class="col-md-8">
        {{-- Card Informasi PO & Tagihan --}}
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h5 class="mb-1 fw-semibold">Informasi Purchase Order & Tagihan</h5>
                    <small class="text-muted">Detail pemesanan barang dan kewajiban hutang supplier</small>
                </div>
                @if($canEditAp ?? false)
                    <button type="button"
                            class="btn btn-sm btn-outline-warning fw-semibold"
                            id="btn-open-edit-ap-modal"
                            data-toggle="modal"
                            data-target="#editApModal"
                            data-bs-toggle="modal"
                            data-bs-target="#editApModal">
                        <i class="feather icon-edit me-1"></i> Edit Hutang
                    </button>
                @endif
            </div>
            <div class="card-body">
                <table class="table table-bordered mb-0">
                    <tr>
                        <th width="35%" class="bg-light">No. PO</th>
                        <td class="fw-bold">{{ $supplierPo->po_number }}</td>
                    </tr>
                    <tr>
                        <th class="bg-light">No. Invoice / Ref. Supplier</th>
                        <td>{{ $supplierPo->reference_number ?: '-' }}</td>
                    </tr>
                    <tr>
                        <th class="bg-light">Supplier</th>
                        <td>
                            <div class="fw-semibold">{{ $supplierPo->supplier->name ?? '-' }}</div>
                            @if($supplierPo->supplier?->company_name && $supplierPo->supplier->company_name !== $supplierPo->supplier->name)
                                <small class="text-muted">{{ $supplierPo->supplier->company_name }}</small>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th class="bg-light">Tanggal Pemesanan</th>
                        <td>{{ $supplierPo->order_date ? $supplierPo->order_date->format('d M Y') : '-' }}</td>
                    </tr>
                    @if($supplierPo->faktur_pajak_number)
                    <tr>
                        <th class="bg-light">No. Faktur Pajak</th>
                        <td><span class="badge bg-light-primary text-primary border font-monospace">{{ $supplierPo->faktur_pajak_number }}</span></td>
                    </tr>
                    @endif
                    <tr>
                        <th class="bg-light">Jatuh Tempo</th>
                        <td>
                            @if($supplierPo->due_date)
                                <span class="text-danger fw-semibold">{{ $supplierPo->due_date->format('d M Y') }}</span>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th class="bg-light">Status Barang Masuk</th>
                        <td>
                            @if($supplierPo->status === 'received')
                                <span class="badge bg-success">Received (Barang Sudah Diterima)</span>
                            @elseif($supplierPo->status === 'cancelled')
                                <span class="badge bg-danger">Cancelled</span>
                            @else
                                <span class="badge bg-warning text-dark">Pending (Menunggu Penerimaan)</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th class="bg-light">Status Pembayaran</th>
                        <td>
                            @php
                                $status = $supplierPo->payment_status ?: 'unpaid';
                            @endphp
                            @if($status === 'paid')
                                <span class="badge bg-success">Lunas</span>
                            @elseif($status === 'partial')
                                <span class="badge bg-warning text-dark">Sebagian (Partial)</span>
                            @else
                                <span class="badge bg-danger">Belum Bayar</span>
                            @endif
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        {{-- Card Rincian Barang --}}
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-3">
                <h5 class="mb-1 fw-semibold">Rincian Barang yang Dipesan</h5>
                <small class="text-muted">Daftar item produk dalam Purchase Order</small>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" width="5%">No</th>
                                <th>Nama Barang / Produk</th>
                                <th class="text-center">Qty</th>
                                <th class="text-end">Harga Satuan</th>
                                <th class="text-center">Diskon (%)</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($supplierPo->items as $index => $item)
                                @php
                                    $unitPrice = (float) $item->price;
                                    $qty = (int) $item->qty;
                                    $d1 = (float) ($item->discount_1 ?? 0);
                                    $d2 = (float) ($item->discount_2 ?? 0);
                                    $d3 = (float) ($item->discount_3 ?? 0);
                                    $d4 = (float) ($item->discount_4 ?? 0);
                                    $netUnitPrice = $unitPrice * (1 - $d1/100) * (1 - $d2/100) * (1 - $d3/100) * (1 - $d4/100);
                                    $itemSubtotal = $netUnitPrice * $qty;
                                @endphp
                                <tr>
                                    <td class="text-center">{{ $index + 1 }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $item->supplierProduct?->item_name ?? 'Item PO' }}</div>
                                        @if($item->supplierProduct?->sku)
                                            <small class="text-muted">SKU: {{ $item->supplierProduct->sku }}</small>
                                        @endif
                                    </td>
                                    <td class="text-center">{{ number_format($qty, 0) }}</td>
                                    <td class="text-end">Rp {{ number_format($unitPrice, 0, ',', '.') }}</td>
                                    <td class="text-center">
                                        @php
                                            $discounts = array_filter([$d1, $d2, $d3, $d4], fn($d) => $d > 0);
                                        @endphp
                                        @if(!empty($discounts))
                                            <span class="badge bg-light text-dark border">{{ implode(' + ', $discounts) }}%</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="text-end fw-semibold">Rp {{ number_format($itemSubtotal, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-3">Tidak ada data item.</td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <td colspan="5" class="text-end fw-semibold">Subtotal</td>
                                <td class="text-end fw-semibold">Rp {{ number_format($supplierPo->subtotal, 0, ',', '.') }}</td>
                            </tr>
                            @if((float) $supplierPo->additional_discount > 0)
                                <tr>
                                    <td colspan="5" class="text-end text-danger">Diskon Tambahan</td>
                                    <td class="text-end text-danger">- Rp {{ number_format($supplierPo->additional_discount, 0, ',', '.') }}</td>
                                </tr>
                            @endif
                            @if((float) $supplierPo->tax_amount > 0)
                                <tr>
                                    <td colspan="5" class="text-end text-muted">PPN (11%)</td>
                                    <td class="text-end text-muted">Rp {{ number_format($supplierPo->tax_amount, 0, ',', '.') }}</td>
                                </tr>
                            @endif
                            <tr>
                                <td colspan="5" class="text-end fw-bold text-dark">Grand Total Tagihan</td>
                                <td class="text-end fw-bold text-dark">Rp {{ number_format($supplierPo->total_amount, 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        {{-- Card Riwayat Pembayaran --}}
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white py-3">
                <h5 class="mb-1 fw-semibold">Riwayat Pembayaran Hutang</h5>
                <small class="text-muted">Catatan pelunasan dan bukti bayar ke supplier</small>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>No. Pembayaran</th>
                                <th>Tanggal</th>
                                <th>Metode</th>
                                <th>Bank / Referensi</th>
                                <th class="text-end">Jumlah</th>
                                <th>Dicatat Oleh</th>
                                @if($canEditAp ?? false)
                                    <th class="text-center">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($supplierPo->payments as $payment)
                                <tr>
                                    <td class="fw-semibold">
                                        {{ $payment->payment_number }}
                                        @if(!empty($payment->batch_code) && (($apBatchCounts[$payment->batch_code] ?? 0) > 1))
                                            <div>
                                                <a href="{{ route('finance.ap.batch-receipt', $payment->batch_code) }}" target="_blank" class="badge bg-light-success text-success border text-decoration-none" title="Lihat Bukti Pelunasan Gabungan">
                                                    <i class="feather icon-layers me-1"></i>Batch: {{ $payment->batch_code }}
                                                </a>
                                            </div>
                                        @endif
                                    </td>
                                    <td>{{ $payment->payment_date ? $payment->payment_date->format('d/m/Y') : '-' }}</td>
                                    <td>
                                        <span class="badge bg-light-primary text-primary border">
                                            {{ strtoupper(str_replace('_', ' ', $payment->payment_method)) }}
                                        </span>
                                    </td>
                                    <td>
                                        @if($payment->bank_name)
                                            <div><strong>Bank:</strong> {{ $payment->bank_name }}</div>
                                        @endif
                                        @if($payment->reference_number)
                                            <div><small class="text-muted">Ref:</small> {{ $payment->reference_number }}</div>
                                        @endif
                                        @if(!$payment->bank_name && !$payment->reference_number)
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td class="text-end fw-bold text-success">
                                        Rp {{ number_format($payment->amount, 0, ',', '.') }}
                                    </td>
                                    <td>
                                        <small class="text-muted">{{ $payment->user->name ?? 'System' }}</small>
                                    </td>
                                    @if($canEditAp ?? false)
                                        <td class="text-center">
                                            <div class="d-flex justify-content-center flex-wrap gap-1">
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-warning btn-edit-ap-payment"
                                                        title="Edit Pembayaran (Khusus Super Admin)"
                                                        data-action="{{ route('finance.ap.payments.update', [$supplierPo->id, $payment->id]) }}"
                                                        data-number="{{ $payment->payment_number }}"
                                                        data-amount="{{ (float) $payment->amount }}"
                                                        data-date="{{ $payment->payment_date ? $payment->payment_date->format('Y-m-d') : date('Y-m-d') }}"
                                                        data-method="{{ $payment->payment_method }}"
                                                        data-bank="{{ $payment->bank_name ?? '' }}"
                                                        data-reference="{{ $payment->reference_number ?? '' }}"
                                                        data-notes="{{ $payment->notes ?? '' }}">
                                                    <i class="feather icon-edit"></i> Edit
                                                </button>
                                                <form action="{{ route('finance.ap.payments.destroy', [$supplierPo->id, $payment->id]) }}"
                                                      method="POST"
                                                      class="d-inline"
                                                      onsubmit="if (!confirm('Hapus pelunasan hutang {{ $payment->payment_number }} (Rp {{ number_format((float) $payment->amount, 0, ',', '.') }})? Sisa hutang akan dihitung ulang.')) { return false; } this.querySelector('button[type=submit]').disabled = true;">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                            class="btn btn-sm btn-outline-danger"
                                                            title="Hapus Pelunasan Hutang (Khusus Super Admin)"
                                                            aria-label="Hapus Pelunasan Hutang {{ $payment->payment_number }}">
                                                        <i class="feather icon-trash-2"></i> Hapus
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ ($canEditAp ?? false) ? 7 : 6 }}" class="text-center text-muted py-4">Belum ada riwayat pembayaran hutang untuk transaksi ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        {{-- Card Ringkasan Hutang --}}
        <div class="card border-0 shadow-sm sticky-top" style="top: 20px;">
            <div class="card-header bg-white py-3">
                <h5 class="mb-0 fw-semibold">Ringkasan Hutang</h5>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <small class="text-muted text-uppercase d-block">Total Tagihan</small>
                    <h4 class="fw-bold text-dark mb-0">
                        Rp {{ number_format($supplierPo->total_amount, 0, ',', '.') }}
                    </h4>
                </div>

                <div class="mb-3">
                    <small class="text-muted text-uppercase d-block">Sudah Terbayar</small>
                    <h5 class="fw-bold text-success mb-0">
                        Rp {{ number_format($supplierPo->paid_amount ?? 0, 0, ',', '.') }}
                    </h5>
                </div>

                <div class="mb-3">
                    <small class="text-muted text-uppercase d-block">Sisa Hutang (Outstanding)</small>
                    <h4 class="fw-bold text-danger mb-0">
                        Rp {{ number_format($supplierPo->effective_outstanding_amount, 0, ',', '.') }}
                    </h4>
                </div>

                <hr>

                @if($supplierPo->effective_outstanding_amount > 0 && $supplierPo->payment_status !== 'paid')
                    <button type="button" 
                            class="btn btn-danger w-100 mb-2 py-2 fw-semibold"
                            id="btn-open-payment-modal"
                            data-toggle="modal"
                            data-target="#paymentModal"
                            data-bs-toggle="modal" 
                            data-bs-target="#paymentModal">
                        <i class="feather icon-check-circle me-1"></i> Catat Pelunasan Hutang
                    </button>
                @else
                    <div class="alert alert-success py-2 text-center fw-semibold mb-2">
                        <i class="feather icon-check me-1"></i> Tagihan Sudah Lunas
                    </div>
                @endif

                @php
                    $showBatchCode = $supplierPo->payments
                        ?->reverse()
                        ->first(fn ($p) => !empty($p->batch_code) && (($apBatchCounts[$p->batch_code] ?? 0) > 1))
                        ?->batch_code;
                @endphp
                @if($showBatchCode)
                    <a href="{{ route('finance.ap.batch-receipt', $showBatchCode) }}"
                       target="_blank"
                       class="btn btn-dark w-100 mb-2 fw-semibold">
                        <i class="feather icon-printer me-1"></i> Print Bukti Gabungan 1x TF (PDF)
                    </a>
                    <a href="{{ route('finance.ap.receipt', ['supplierPo' => $supplierPo->id, 'scope' => 'single']) }}"
                       target="_blank"
                       class="btn btn-outline-dark w-100 mb-2">
                        <i class="feather icon-file-text me-1"></i> Print Bukti PO Ini Saja (PDF)
                    </a>
                @else
                    <a href="{{ route('finance.ap.receipt', $supplierPo->id) }}"
                       target="_blank"
                       class="btn btn-outline-dark w-100 mb-2">
                        <i class="feather icon-printer me-1"></i> Print Bukti Pelunasan Hutang (PDF)
                    </a>
                @endif

                @if($supplierPo->status === 'received')
                    <a href="{{ route('supplier-po.invoice', $supplierPo->id) }}" 
                       target="_blank" 
                       class="btn btn-outline-success w-100 mb-2">
                        <i class="feather icon-file-text me-1"></i> Unduh Faktur Pembelian
                    </a>
                @endif

                <a href="{{ route('finance.ap') }}" class="btn btn-light w-100">
                    <i class="feather icon-arrow-left me-1"></i> Kembali ke Daftar Hutang
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Payment Modal -->
<div class="modal fade" id="paymentModal" tabindex="-1" aria-labelledby="paymentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form action="{{ route('finance.payment.store') }}" method="POST" class="modal-content" id="formPaymentModal">
            @csrf
            <input type="hidden" name="type" value="ap">
            <input type="hidden" name="id" value="{{ $supplierPo->id }}">
            
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title text-white fw-bold" id="paymentModalLabel">Catat Pelunasan Hutang ke Supplier</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label text-muted mb-1">Supplier</label>
                    <input type="text" class="form-control-plaintext fw-bold p-0 text-dark" value="{{ $supplierPo->supplier->name ?? '-' }}" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label text-muted mb-1">No. Invoice / No. PO</label>
                    <input type="text" class="form-control-plaintext fw-bold p-0 text-dark" value="{{ $supplierPo->reference_number ?: $supplierPo->po_number }}" readonly>
                </div>
                <div class="row mb-3 bg-light p-2 rounded">
                    <div class="col-6">
                        <label class="form-label text-muted mb-0 small">Total Tagihan</label>
                        <div class="fw-bold text-muted">Rp {{ number_format($supplierPo->total_amount, 0, ',', '.') }}</div>
                    </div>
                    <div class="col-6">
                        <label class="form-label text-muted mb-0 small">Sisa Hutang</label>
                        <div class="fw-bold text-danger">Rp {{ number_format($supplierPo->effective_outstanding_amount, 0, ',', '.') }}</div>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="detail-ap-extra-discount" class="form-label fw-semibold">Diskon Tambahan dari Supplier (Rp)</label>
                    <input type="number" name="additional_discount" id="detail-ap-extra-discount" class="form-control" min="0" max="{{ $supplierPo->effective_outstanding_amount }}" step="0.01" value="0" data-base-outstanding="{{ $supplierPo->effective_outstanding_amount }}">
                    <small class="text-muted">Opsional: potongan tambahan sebelum pelunasan.</small>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold">Jumlah Pembayaran (Rp) <span class="text-danger">*</span></label>
                    <input type="number" name="amount" id="detail-ap-payment-amount" class="form-control" min="0" step="any" value="{{ $supplierPo->effective_outstanding_amount }}" required>
                    <small class="text-muted">Nominal default terisi sisa hutang. Dapat diubah jika membayar sebagian.</small>
                </div>
                <div class="card bg-light border p-2 mb-3">
                    <div class="fw-semibold small text-dark mb-1">Penghapusan Selisih / Pembulatan (Opsional)</div>
                    <div class="row g-2">
                        <div class="col-6">
                            <select name="rounding_type" class="form-select form-select-sm">
                                <option value="none">Tidak Ada Selisih</option>
                                <option value="underpayment">Hapus Sisa Selisih (Write-off)</option>
                                <option value="overpayment">Kelebihan Bayar</option>
                            </select>
                        </div>
                        <div class="col-6">
                            <input type="number" name="rounding_amount" class="form-control form-control-sm" min="0" step="any" value="0" placeholder="Nominal selisih">
                        </div>
                    </div>
                    <small class="text-muted mt-1 d-block" style="font-size: 11px;">Gunakan <strong>Hapus Sisa Selisih</strong> jika terdapat sisa koma/pembulatan agar tagihan langsung Lunas.</small>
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
        <form action="{{ route('finance.ap.update', $supplierPo->id) }}" method="POST" class="modal-content" id="formEditApModal">
            @csrf
            @method('PUT')

            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title text-white fw-bold" id="editApModalLabel">Edit Tagihan Hutang (AP)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="detail-edit-ap-reference" class="form-label fw-semibold">No. Invoice / Ref. Supplier</label>
                    <input type="text" name="reference_number" id="detail-edit-ap-reference" class="form-control" maxlength="255" value="{{ old('reference_number', $supplierPo->reference_number) }}">
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="detail-edit-ap-order-date" class="form-label fw-semibold">Tanggal Pembelian <span class="text-danger">*</span></label>
                        <input type="date" name="order_date" id="detail-edit-ap-order-date" class="form-control" value="{{ old('order_date', $supplierPo->order_date ? $supplierPo->order_date->format('Y-m-d') : '') }}" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="detail-edit-ap-due-date" class="form-label fw-semibold">Tanggal Jatuh Tempo</label>
                        <input type="date" name="due_date" id="detail-edit-ap-due-date" class="form-control" value="{{ old('due_date', $supplierPo->due_date ? $supplierPo->due_date->format('Y-m-d') : '') }}">
                    </div>
                </div>
                <div class="mb-3">
                    <label for="detail-edit-ap-total" class="form-label fw-semibold">Total Tagihan (Rp) <span class="text-danger">*</span></label>
                    <input type="number" name="total_amount" id="detail-edit-ap-total" class="form-control" min="{{ (float) ($supplierPo->paid_amount ?? 0) }}" step="0.01" value="{{ old('total_amount', (float) $supplierPo->total_amount) }}" required>
                    <small class="text-muted">Sudah dibayar: <strong class="text-success">Rp {{ number_format($supplierPo->paid_amount ?? 0, 0, ',', '.') }}</strong>.</small>
                </div>
                <div class="mb-3">
                    <label for="detail-edit-ap-notes" class="form-label fw-semibold">Catatan</label>
                    <textarea name="notes" id="detail-edit-ap-notes" class="form-control" rows="2">{{ old('notes', $supplierPo->notes) }}</textarea>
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

<!-- Edit AP Payment Modal (Khusus Super Admin) -->
<div class="modal fade" id="editApPaymentModal" tabindex="-1" aria-labelledby="editApPaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form action="" method="POST" class="modal-content" id="formEditApPaymentModal">
            @csrf
            @method('PUT')

            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title text-white fw-bold" id="editApPaymentModalLabel">Edit Pembayaran Hutang</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3 bg-light p-2 rounded">
                    <label class="form-label text-muted mb-0 small">No. Pembayaran</label>
                    <div class="fw-bold text-dark" id="edit-pay-number">-</div>
                </div>
                <div class="mb-3">
                    <label for="edit-pay-amount" class="form-label fw-semibold">Jumlah Pembayaran (Rp) <span class="text-danger">*</span></label>
                    <input type="number" name="amount" id="edit-pay-amount" class="form-control" min="0.01" step="0.01" required>
                </div>
                <div class="mb-3">
                    <label for="edit-pay-date" class="form-label fw-semibold">Tanggal Pembayaran <span class="text-danger">*</span></label>
                    <input type="date" name="payment_date" id="edit-pay-date" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label for="edit-pay-method" class="form-label fw-semibold">Metode Pembayaran <span class="text-danger">*</span></label>
                    <select name="payment_method" id="edit-pay-method" class="form-select" required>
                        <option value="transfer">Transfer Bank</option>
                        <option value="cash">Tunai / Kas</option>
                        <option value="qris">QRIS</option>
                        <option value="cheque">Bilyet Giro / Cheque</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="edit-pay-bank" class="form-label fw-semibold">Bank / Rekening Pengirim</label>
                    <select name="bank_name" id="edit-pay-bank" class="form-select">
                        <option value="">-- Pilih Rekening Bank --</option>
                        <option value="BCA SJB">BCA SJB</option>
                        <option value="Mandiri SJB">Mandiri SJB</option>
                        <option value="BCA JS">BCA JS</option>
                        <option value="Mandiri JS">Mandiri JS</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="edit-pay-reference" class="form-label fw-semibold">No. Bukti Transfer / Referensi</label>
                    <input type="text" name="reference_number" id="edit-pay-reference" class="form-control" maxlength="255">
                </div>
                <div class="mb-3">
                    <label for="edit-pay-notes" class="form-label fw-semibold">Catatan</label>
                    <textarea name="notes" id="edit-pay-notes" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning fw-semibold" id="btnSubmitEditApPayment">
                    <i class="feather icon-save me-1"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
    $(function() {
        $('#btn-open-payment-modal').on('click', function(e) {
            e.preventDefault();
            if (typeof $.fn.modal !== 'undefined') {
                $('#paymentModal').modal('show');
            } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                new bootstrap.Modal(document.getElementById('paymentModal')).show();
            }
        });

        $('#formPaymentModal').on('submit', function() {
            const btn = $('#btnSubmitPayment');
            btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Memproses...');
        });

        $('#detail-ap-extra-discount').on('input change', function() {
            const base = parseFloat($(this).data('base-outstanding')) || 0;
            const disc = Math.max(0, Math.min(base, parseFloat($(this).val()) || 0));
            const net = Math.max(0, Math.round((base - disc) * 100) / 100);
            $('#detail-ap-payment-amount').val(net).attr('max', net);
        });

        @if($canEditAp ?? false)
        $('#btn-open-edit-ap-modal').on('click', function(e) {
            e.preventDefault();
            if (typeof $.fn.modal !== 'undefined') {
                $('#editApModal').modal('show');
            } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                new bootstrap.Modal(document.getElementById('editApModal')).show();
            }
        });

        $('#formEditApModal').on('submit', function() {
            const $btn = $('#btnSubmitEditAp');
            if ($btn.prop('disabled')) {
                return false;
            }
            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan...');
        });

        $(document).on('click', '.btn-edit-ap-payment', function(e) {
            e.preventDefault();
            const $btn = $(this);
            $('#formEditApPaymentModal').attr('action', $btn.data('action'));
            $('#edit-pay-number').text($btn.data('number') || '-');
            $('#edit-pay-amount').val($btn.data('amount') || 0);
            $('#edit-pay-date').val($btn.data('date') || '');
            $('#edit-pay-method').val($btn.data('method') || 'transfer');
            $('#edit-pay-bank').val($btn.data('bank') || '');
            $('#edit-pay-reference').val($btn.data('reference') || '');
            $('#edit-pay-notes').val($btn.data('notes') || '');

            if (typeof $.fn.modal !== 'undefined') {
                $('#editApPaymentModal').modal('show');
            } else if (typeof bootstrap !== 'undefined' && bootstrap.Modal) {
                new bootstrap.Modal(document.getElementById('editApPaymentModal')).show();
            }
        });

        $('#formEditApPaymentModal').on('submit', function() {
            const $btn = $('#btnSubmitEditApPayment');
            if ($btn.prop('disabled')) {
                return false;
            }
            $btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan...');
        });
        @endif
    });
</script>
@endpush

