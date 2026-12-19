@extends('layouts.dashboard', [
    'title' => 'Detail Retur ' . $retur->id,
    'pageTitle' => 'Detail Retur Barang',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('returs.index').'">Retur Barang</a></li><li class="breadcrumb-item">'.$retur->id.'</li>',
])

@section('content')
@if(session('status'))
    <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
        {{ session('status') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif
@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif
<x-dashboard.form-alerts />

<div class="row">
    <!-- Info Sidebar -->
    <div class="col-lg-4 mb-4">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0 fw-semibold">Informasi Retur</h5>
                @if($retur->is_purchase)
                    <span class="badge bg-info text-white">Retur Pembelian</span>
                @else
                    <span class="badge bg-primary text-white">Retur Penjualan</span>
                @endif
            </div>
            <div class="card-body">
                <table class="table table-borderless table-sm align-middle mb-0">
                    <tr>
                        <td class="text-muted" style="width: 42%;">No. Retur</td>
                        <td class="fw-bold font-monospace">{{ $retur->id }}</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Status</td>
                        <td>
                            @if($retur->status === 'received')
                                <span class="badge bg-success">Selesai (Received)</span>
                            @elseif($retur->status === 'cancelled')
                                <span class="badge bg-danger">Cancelled</span>
                            @else
                                <span class="badge bg-warning text-dark">Pending</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td class="text-muted">Sinkron Stok</td>
                        <td>
                            @if($retur->stock_synced)
                                <span class="badge bg-light text-success border border-success"><i class="feather icon-check-circle me-1"></i>Sudah Tersinkron</span>
                            @else
                                <span class="badge bg-light text-muted border">Belum / Tidak Disinkron</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td class="text-muted">{{ $retur->is_purchase ? 'Supplier' : 'Customer' }}</td>
                        <td class="fw-semibold">{{ $retur->party_display_name }}</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Dokumen Ref</td>
                        <td>
                            @if($retur->is_purchase && $retur->supplier_po_id)
                                <a href="{{ route('supplier-po.show', $retur->supplier_po_id) }}" class="fw-semibold text-decoration-none">
                                    {{ $retur->supplierPo->po_number ?? $retur->supplier_po_id }}
                                </a>
                            @elseif(!$retur->is_purchase && $retur->sales_order_id)
                                <a href="{{ route('sales-finance.show', $retur->sales_order_id) }}" class="fw-semibold text-decoration-none">
                                    {{ $retur->sales_order_id }}
                                </a>
                                @if($retur->reference_number && $retur->reference_number !== $retur->sales_order_id)
                                    <div class="small text-muted">{{ $retur->reference_number }}</div>
                                @endif
                            @else
                                <span class="text-muted">{{ $retur->reference_display }}</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td class="text-muted">Tanggal Retur</td>
                        <td>{{ $retur->return_date ? $retur->return_date->format('d/m/Y') : '-' }}</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Tanggal Selesai</td>
                        <td>{{ $retur->received_date ? $retur->received_date->format('d/m/Y') : '-' }}</td>
                    </tr>
                    <tr>
                        <td class="text-muted">PIC Penginput</td>
                        <td>{{ $retur->pic_display_name }}</td>
                    </tr>
                    <tr>
                        <td class="text-muted">Total Nominal</td>
                        <td class="fw-bold text-success fs-6">Rp {{ number_format((float) ($retur->total_amount ?? 0), 0, ',', '.') }}</td>
                    </tr>
                    @if($retur->notes)
                        <tr>
                            <td class="text-muted align-top">Catatan</td>
                            <td>{{ $retur->notes }}</td>
                        </tr>
                    @endif
                </table>

                <hr>
                <div class="small text-muted mb-3">
                    <i class="feather icon-info me-1"></i>
                    Catatan Keuangan: Retur ini hanya mencatat nominal &amp; cetak Bukti Retur (tidak memotong Piutang/Hutang otomatis).
                </div>

                <div class="d-grid gap-2">
                    <a href="{{ route('returs.pdf', $retur->id) }}" target="_blank" class="btn btn-outline-dark fw-semibold">
                        <i class="feather icon-printer me-1"></i> Cetak Bukti Retur (PDF)
                    </a>

                    @if($retur->status === 'pending')
                        <form action="{{ route('returs.receive', $retur->id) }}" method="POST" onsubmit="return confirm('Proses retur {{ $retur->id }} sekarang? Stok rak & Kartu Stok akan diperbarui otomatis.');">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn btn-success w-100 fw-semibold">
                                <i class="feather icon-check-circle me-1"></i> Proses Selesai &amp; Update Stok
                            </button>
                        </form>
                        <form action="{{ route('returs.cancel', $retur->id) }}" method="POST" onsubmit="return confirm('Batalkan retur {{ $retur->id }}?');">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn btn-outline-danger w-100">
                                <i class="feather icon-x-circle me-1"></i> Batalkan Retur
                            </button>
                        </form>
                    @elseif($retur->status === 'received' && auth()->user()?->hasRole(\App\Models\User::ROLE_SUPER_ADMIN))
                        <form action="{{ route('returs.cancel', $retur->id) }}" method="POST" onsubmit="return confirm('Batalkan retur selesai {{ $retur->id }}? Stok yang sudah dimutasi akan otomatis dikembalikan.');">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn btn-outline-danger w-100">
                                <i class="feather icon-rotate-ccw me-1"></i> Batalkan &amp; Balik Stok (Super Admin)
                            </button>
                        </form>
                    @endif

                    <a href="{{ route('returs.index') }}" class="btn btn-light">
                        <i class="feather icon-arrow-left me-1"></i> Kembali ke Daftar Retur
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Items & Stock Audit -->
    <div class="col-lg-8 mb-4">
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="card-title mb-0 fw-semibold">Rincian Barang Diretur</h5>
                    <small class="text-muted">
                        @if($retur->is_purchase)
                            Barang kondisi Baik &amp; barang ber-rak memotong stok rak asal saat status Selesai.
                        @else
                            Hanya barang kondisi Baik/Layak Jual yang menambah stok rak tujuan. Barang Rusak/Reject dicatat tanpa menambah stok jual.
                        @endif
                    </small>
                </div>
                <span class="badge bg-primary fs-6">{{ $retur->items->count() }} Item</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Barang &amp; SKU</th>
                                <th class="text-center">Qty</th>
                                <th class="text-center">Kondisi</th>
                                <th>{{ $retur->is_purchase ? 'Rak Asal' : 'Rak Tujuan' }}</th>
                                <th class="text-end">Harga Unit</th>
                                <th class="text-end">Subtotal</th>
                                <th>Alasan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($retur->items as $item)
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $item->product_name }}</div>
                                        @if($item->product_code)
                                            <code>{{ $item->product_code }}</code>
                                        @endif
                                    </td>
                                    <td class="text-center fw-bold">{{ $item->qty }} {{ $item->unit }}</td>
                                    <td class="text-center">
                                        @if($item->condition === 'damaged')
                                            <span class="badge bg-danger">Rusak / Reject</span>
                                        @else
                                            <span class="badge bg-success">Baik / Layak Jual</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($item->rack_id)
                                            <span class="badge bg-light text-dark border font-monospace">{{ $item->rack_id }}</span>
                                        @elseif(!$retur->is_purchase && $item->condition === 'damaged')
                                            <span class="text-muted small">Tidak masuk stok jual</span>
                                        @else
                                            <span class="text-muted small">-</span>
                                        @endif
                                    </td>
                                    <td class="text-end">Rp {{ number_format((float) $item->unit_price, 0, ',', '.') }}</td>
                                    <td class="text-end fw-semibold text-dark">Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}</td>
                                    <td class="small text-muted">{{ $item->reason ?: '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">Tidak ada rincian item pada dokumen retur ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if($retur->items->count() > 0)
                            <tfoot class="table-light">
                                <tr>
                                    <th colspan="5" class="text-end">Total Nominal Retur</th>
                                    <th class="text-end text-success fs-6">Rp {{ number_format((float) $retur->total_amount, 0, ',', '.') }}</th>
                                    <th></th>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        </div>

        <!-- Riwayat Mutasi Kartu Stok -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3">
                <h5 class="card-title mb-0 fw-semibold">Jejak Mutasi Kartu Stok</h5>
                <small class="text-muted">Mutasi stok gudang yang tercatat otomatis dari dokumen retur ini</small>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Tanggal</th>
                                <th>Kode Mutasi</th>
                                <th>Produk</th>
                                <th>Rak</th>
                                <th class="text-center">Masuk</th>
                                <th class="text-center">Keluar</th>
                                <th class="text-center">Saldo</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($mutations as $mut)
                                <tr>
                                    <td class="small">{{ $mut->transaction_date ? $mut->transaction_date->format('d/m/Y H:i') : '-' }}</td>
                                    <td class="font-monospace small">{{ $mut->mutation_code }}</td>
                                    <td class="small fw-semibold">{{ $mut->supplierProduct->item_name ?? $mut->supplier_product_id }}</td>
                                    <td><span class="badge bg-light text-dark border font-monospace">{{ $mut->rack_id ?: '-' }}</span></td>
                                    <td class="text-center fw-bold text-success">{{ $mut->qty_in > 0 ? '+' . $mut->qty_in : '-' }}</td>
                                    <td class="text-center fw-bold text-danger">{{ $mut->qty_out > 0 ? '-' . $mut->qty_out : '-' }}</td>
                                    <td class="text-center fw-semibold">{{ $mut->balance }}</td>
                                    <td class="small text-muted">{{ $mut->notes }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">Belum ada mutasi stok tercatat untuk retur ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
