@extends('layouts.dashboard', [
    'title' => 'Buat Retur Barang',
    'pageTitle' => 'Buat Retur Barang',
    'breadcrumb' => '<li class="breadcrumb-item"><a href="'.route('dashboard').'">Home</a></li><li class="breadcrumb-item"><a href="'.route('returs.index').'">Retur Barang</a></li><li class="breadcrumb-item">Buat Retur</li>',
])

@push('styles')
<style>
    .retur-type-card {
        cursor: pointer;
        border: 2px solid #e5e7eb;
        border-radius: 8px;
        transition: border-color 150ms ease-out, background-color 150ms ease-out;
    }
    .retur-type-card.active-sales {
        border-color: #2563eb;
        background-color: #eff6ff;
    }
    .retur-type-card.active-purchase {
        border-color: #0284c7;
        background-color: #f0f9ff;
    }
</style>
@endpush

@section('content')
@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if($errors->any())
    <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
        <strong class="d-block mb-1">Gagal menyimpan Retur Barang:</strong>
        <ul class="mb-0 ps-3">
            @foreach($errors->all() as $err)
                <li>{{ $err }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@php
    $activeType = old('retur_type', $defaultType ?? 'sales');
@endphp

<form action="{{ route('returs.store') }}" method="POST" id="retur-form" data-prevent-enter-submit="true">
    @csrf

    <!-- Step 1: Pilih Jenis Retur -->
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <label class="retur-type-card p-3 d-flex align-items-start gap-3 w-100 mb-0 {{ $activeType === 'sales' ? 'active-sales' : 'bg-white' }}" id="card-type-sales">
                <input type="radio" name="retur_type" value="sales" class="form-check-input mt-1 flex-shrink-0" {{ $activeType === 'sales' ? 'checked' : '' }}>
                <div>
                    <div class="fw-bold text-dark">Retur Penjualan (Dari Customer)</div>
                    <small class="text-muted">Barang dikembalikan oleh customer. Kondisi <strong>Baik</strong> otomatis menambah stok rak tujuan; kondisi <strong>Rusak/Reject</strong> dicatat tanpa menambah stok jual.</small>
                </div>
            </label>
        </div>
        <div class="col-md-6">
            <label class="retur-type-card p-3 d-flex align-items-start gap-3 w-100 mb-0 {{ $activeType === 'purchase' ? 'active-purchase' : 'bg-white' }}" id="card-type-purchase">
                <input type="radio" name="retur_type" value="purchase" class="form-check-input mt-1 flex-shrink-0" {{ $activeType === 'purchase' ? 'checked' : '' }}>
                <div>
                    <div class="fw-bold text-dark">Retur Pembelian (Ke Supplier)</div>
                    <small class="text-muted">Barang dikembalikan ke supplier dari gudang. Otomatis memotong stok dari rak asal dan mencatat mutasi keluar di Kartu Stok.</small>
                </div>
            </label>
        </div>
    </div>

    <div class="row">
        <!-- Left: Referensi & Item Table -->
        <div class="col-xl-9 col-lg-8 mb-4">
            <!-- Referensi Dokumen -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white py-3 border-bottom">
                    <h5 class="card-title mb-0 fw-semibold" id="ref-section-title">Referensi Transaksi</h5>
                    <small class="text-muted" id="ref-section-subtitle">Pilih dokumen asal untuk memuat daftar barang secara otomatis, atau input manual.</small>
                </div>
                <div class="card-body">
                    <!-- Sales Return Reference -->
                    <div id="sales-ref-fields" style="{{ $activeType === 'sales' ? '' : 'display:none;' }}">
                        <div class="row g-3">
                            <div class="col-md-7">
                                <label for="sales_order_id" class="form-label fw-semibold">Pilih Sales Order (SO)</label>
                                <select name="sales_order_id" id="sales_order_id" class="form-select">
                                    <option value="">-- Tanpa SO (Pilih Customer &amp; Input Manual) --</option>
                                    @foreach($salesOrders as $so)
                                        <option value="{{ $so->id }}"
                                                data-customer-id="{{ $so->customer_id }}"
                                                {{ (string) old('sales_order_id', $preselectedSoId ?? '') === (string) $so->id ? 'selected' : '' }}>
                                            {{ $so->id }} — {{ $so->customer_name ?: 'Customer' }}
                                            @if($so->invoice?->invoice_number) ({{ $so->invoice->invoice_number }}) @endif
                                            [{{ $so->order_date ? $so->order_date->format('d/m/Y') : '-' }}]
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label for="customer_id" class="form-label fw-semibold">Customer <span class="text-danger">*</span></label>
                                <select name="customer_id" id="customer_id" class="form-select">
                                    <option value="">-- Pilih Customer --</option>
                                    @foreach($customers as $cust)
                                        <option value="{{ $cust->id }}" {{ (string) old('customer_id') === (string) $cust->id ? 'selected' : '' }}>
                                            {{ $cust->nama_customer }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Purchase Return Reference -->
                    <div id="purchase-ref-fields" style="{{ $activeType === 'purchase' ? '' : 'display:none;' }}">
                        <div class="row g-3">
                            <div class="col-md-7">
                                <label for="supplier_po_id" class="form-label fw-semibold">Pilih Supplier PO</label>
                                <select name="supplier_po_id" id="supplier_po_id" class="form-select">
                                    <option value="">-- Tanpa PO (Pilih Supplier &amp; Input Manual) --</option>
                                    @foreach($supplierPos as $po)
                                        <option value="{{ $po->id }}"
                                                data-supplier-id="{{ $po->supplier_id }}"
                                                {{ (string) old('supplier_po_id', $preselectedPoId ?? '') === (string) $po->id ? 'selected' : '' }}>
                                            {{ $po->po_number }} — {{ $po->supplier->name ?? 'Supplier' }}
                                            [{{ $po->order_date ? $po->order_date->format('d/m/Y') : '-' }}]
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-5">
                                <label for="supplier_id" class="form-label fw-semibold">Supplier <span class="text-danger">*</span></label>
                                <select name="supplier_id" id="supplier_id" class="form-select">
                                    <option value="">-- Pilih Supplier --</option>
                                    @foreach($suppliers as $sup)
                                        <option value="{{ $sup->id }}" {{ (string) old('supplier_id') === (string) $sup->id ? 'selected' : '' }}>
                                            {{ $sup->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>

                    <div id="ref-loading-indicator" class="mt-3 text-primary small" style="display: none;">
                        <span class="spinner-border spinner-border-sm me-1" role="status"></span> Memuat daftar barang dari dokumen referensi...
                    </div>
                    <div id="ref-error-indicator" class="alert alert-danger py-2 px-3 small mt-3 mb-0" style="display: none;"></div>
                </div>
            </div>

            <!-- Tabel Rincian Barang Retur -->
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="card-title mb-0 fw-semibold">Daftar Barang Diretur</h5>
                        <small class="text-muted">Centang barang yang diretur, tentukan jumlah, kondisi (Baik/Rusak), dan rak gudang.</small>
                    </div>
                    <button type="button" id="btn-add-manual-item" class="btn btn-sm btn-outline-primary fw-semibold">
                        <i class="feather icon-plus me-1"></i> Tambah Baris Manual
                    </button>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle mb-0" id="retur-items-table">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center" style="width: 42px;">
                                        <input type="checkbox" id="check-all-retur-items" class="form-check-input" checked title="Pilih semua">
                                    </th>
                                    <th style="min-width: 220px;">Barang &amp; SKU</th>
                                    <th class="text-center" style="width: 95px;">Qty Retur</th>
                                    <th style="min-width: 155px;">Kondisi Barang</th>
                                    <th style="min-width: 190px;" id="th-rack-label">Rak Tujuan</th>
                                    <th style="width: 125px;" class="text-end">Harga Unit (Rp)</th>
                                    <th style="min-width: 150px;">Alasan Retur</th>
                                    <th class="text-center" style="width: 48px;"></th>
                                </tr>
                            </thead>
                            <tbody id="retur-items-body">
                                <!-- Dynamic rows -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Info & Summary Sidebar -->
        <div class="col-xl-3 col-lg-4 mb-4">
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white py-3 border-bottom">
                    <h5 class="card-title mb-0 fw-semibold">Informasi &amp; Ringkasan</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="return_date" class="form-label fw-medium text-dark">Tanggal Retur <span class="text-danger">*</span></label>
                        <input type="date" id="return_date" name="return_date" class="form-control" value="{{ old('return_date', now()->toDateString()) }}" required>
                    </div>

                    <div class="mb-3">
                        <label for="reference_number" class="form-label fw-medium text-dark">No. Referensi / SJ / Invoice</label>
                        <input type="text" id="reference_number" name="reference_number" class="form-control" value="{{ old('reference_number') }}" placeholder="Otomatis dari SO/PO atau isi manual">
                    </div>

                    <div class="mb-3">
                        <label for="retur_status" class="form-label fw-medium text-dark">Status Proses <span class="text-danger">*</span></label>
                        <select name="status" id="retur_status" class="form-select" required>
                            <option value="received" {{ old('status', 'received') === 'received' ? 'selected' : '' }}>Selesai (Langsung Update Stok &amp; Kartu Stok)</option>
                            <option value="pending" {{ old('status') === 'pending' ? 'selected' : '' }}>Pending (Simpan Dulu, Update Stok Nanti)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="pic_name" class="form-label fw-medium text-dark">PIC Gudang / Penginput</label>
                        <input type="text" id="pic_name" name="pic_name" class="form-control" value="{{ old('pic_name', auth()->user()?->name ?? '') }}" placeholder="Nama PIC">
                    </div>

                    <div class="mb-3">
                        <label for="retur_notes" class="form-label fw-medium text-dark">Catatan Retur</label>
                        <textarea name="notes" id="retur_notes" class="form-control" rows="2" placeholder="Catatan tambahan retur...">{{ old('notes') }}</textarea>
                    </div>

                    <hr>

                    <div class="d-flex justify-content-between align-items-center mb-1 small">
                        <span class="text-muted">Item Terpilih:</span>
                        <span class="fw-semibold text-dark" id="sum-item-count">0 item</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-1 small">
                        <span class="text-muted">Qty Kondisi Baik:</span>
                        <span class="fw-semibold text-success" id="sum-qty-good">0</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2 small">
                        <span class="text-muted">Qty Rusak / Reject:</span>
                        <span class="fw-semibold text-danger" id="sum-qty-damaged">0</span>
                    </div>
                    <div class="p-2 rounded bg-light border small mb-3">
                        <div class="text-muted">Estimasi Dampak Stok Rak:</div>
                        <div class="fw-bold text-primary" id="sum-stock-impact">0 qty</div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2 pt-2 border-top">
                        <span class="fw-semibold text-dark">Total Nominal:</span>
                        <span class="fw-bold text-success fs-5" id="sum-grand-total">Rp 0</span>
                    </div>
                    <div class="small text-muted mb-3">
                        Hanya pencatatan nominal &amp; cetak Bukti Retur (tidak memotong Piutang/Hutang otomatis).
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" id="btn-submit-retur" class="btn btn-primary py-2 fw-semibold">
                            <i class="feather icon-save me-1"></i> Simpan Retur Barang
                        </button>
                        <a href="{{ route('returs.index') }}" class="btn btn-light py-2">
                            Batal
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script>
$(function () {
    const products = @json($productsPayload);
    const racks = @json($racks);
    const salesOrderApiTemplate = '{{ route("returs.api.sales-order-items", ["salesOrder" => "__ID__"]) }}';
    const supplierPoApiTemplate = '{{ route("returs.api.supplier-po-items", ["supplierPo" => "__ID__"]) }}';

    let rowIdx = 0;

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getCurrentType() {
        return $('input[name="retur_type"]:checked').val() || 'sales';
    }

    function findProductById(id) {
        return products.find(p => String(p.id) === String(id)) || null;
    }

    function buildRackOptionsHtml(type, productRacks = [], selectedRack = '', condition = 'good') {
        if (type === 'sales') {
            if (condition === 'damaged') {
                return '<option value="">-- Tidak masuk stok layak jual --</option>';
            }
            let html = '<option value="">-- Pilih Rak Tujuan --</option>';
            racks.forEach(r => {
                const sel = String(r.rak_kode) === String(selectedRack) ? 'selected' : '';
                const loc = r.location ? ` - ${r.location}` : '';
                html += `<option value="${escapeHtml(r.rak_kode)}" ${sel}>${escapeHtml(r.rak_kode)}${escapeHtml(loc)} (${escapeHtml((r.gudang || 'JS').toUpperCase())})</option>`;
            });
            return html;
        }

        // Purchase return: tampilkan rak yang memiliki stok terlebih dahulu
        let html = condition === 'damaged'
            ? '<option value="">-- Tidak potong stok rak (Reject belum masuk rak) --</option>'
            : '<option value="">-- Pilih Rak Asal (Stok Keluar) --</option>';

        const stockMap = {};
        (productRacks || []).forEach(pr => {
            stockMap[String(pr.rack_id)] = parseInt(pr.qty) || 0;
        });

        // Rak yang punya stok di atas
        const usedCodes = new Set();
        (productRacks || []).forEach(pr => {
            const code = String(pr.rack_id);
            usedCodes.add(code);
            const rInfo = racks.find(r => String(r.rak_kode) === code);
            const loc = rInfo && rInfo.location ? ` - ${rInfo.location}` : '';
            const sel = code === String(selectedRack) ? 'selected' : '';
            html += `<option value="${escapeHtml(code)}" ${sel}>${escapeHtml(code)}${escapeHtml(loc)} [Stok: ${pr.qty}]</option>`;
        });

        // Sisa rak lainnya
        racks.forEach(r => {
            const code = String(r.rak_kode);
            if (usedCodes.has(code)) return;
            const sel = code === String(selectedRack) ? 'selected' : '';
            html += `<option value="${escapeHtml(code)}" ${sel}>${escapeHtml(code)} [Stok: 0]</option>`;
        });

        return html;
    }

    function refreshRowRackBehavior($row) {
        const type = getCurrentType();
        const condition = $row.find('.item-condition').val() || 'good';
        const $rackSelect = $row.find('.item-rack');
        const currentRackVal = $rackSelect.val() || $row.data('default-rack') || '';
        const prodId = $row.find('.item-product-id').val() || $row.find('.manual-product-select').val() || '';
        const prod = findProductById(prodId);
        const prodRacks = $row.data('product-racks') || (prod ? prod.racks : []);

        $rackSelect.html(buildRackOptionsHtml(type, prodRacks, currentRackVal, condition));

        if (type === 'sales' && condition === 'damaged') {
            $rackSelect.val('').prop('disabled', true);
            $row.find('.rack-hint').text('Kondisi Rusak: dicatat tanpa menambah stok jual').show();
        } else {
            $rackSelect.prop('disabled', false);
            $row.find('.rack-hint').hide();
        }
    }

    function addItemRow(data = {}, isManual = false) {
        const idx = rowIdx++;
        const type = getCurrentType();
        const condition = data.condition || 'good';
        const isChecked = data.is_checked !== false;
        const maxAttr = data.ordered_qty ? `max="${data.ordered_qty}"` : '';
        const prod = data.supplier_product_id ? findProductById(data.supplier_product_id) : null;
        const prodRacks = data.racks || (prod ? prod.racks : []);
        const defaultRack = data.rack_id || data.default_rack_id || (type === 'purchase' && prodRacks.length > 0 ? prodRacks[0].rack_id : '');

        let productCellHtml = '';
        if (isManual) {
            let opts = '<option value="">-- Pilih Produk Master --</option>';
            products.forEach(p => {
                const sel = String(p.id) === String(data.supplier_product_id || '') ? 'selected' : '';
                opts += `<option value="${escapeHtml(p.id)}" data-name="${escapeHtml(p.item_name)}" data-sku="${escapeHtml(p.sku)}" data-unit="${escapeHtml(p.unit)}" data-price="${p.price || 0}" ${sel}>${escapeHtml(p.item_name)} (${escapeHtml(p.sku)})</option>`;
            });
            productCellHtml = `
                <select name="items[${idx}][supplier_product_id]" class="form-select form-select-sm manual-product-select" required>
                    ${opts}
                </select>
                <input type="hidden" name="items[${idx}][product_name]" class="item-product-name" value="${escapeHtml(data.product_name || '')}">
                <input type="hidden" name="items[${idx}][product_code]" class="item-product-code" value="${escapeHtml(data.product_code || '')}">
                <input type="hidden" name="items[${idx}][unit]" class="item-unit" value="${escapeHtml(data.unit || 'pcs')}">
            `;
        } else {
            productCellHtml = `
                <div class="fw-semibold text-dark">${escapeHtml(data.product_name)}</div>
                <small class="text-muted">SKU: <code>${escapeHtml(data.product_code || '-')}</code> &bull; Qty Dokumen: <strong>${data.ordered_qty || '-'} ${escapeHtml(data.unit || 'pcs')}</strong></small>
                <input type="hidden" name="items[${idx}][supplier_product_id]" class="item-product-id" value="${escapeHtml(data.supplier_product_id || '')}">
                <input type="hidden" name="items[${idx}][product_name]" class="item-product-name" value="${escapeHtml(data.product_name)}">
                <input type="hidden" name="items[${idx}][product_code]" class="item-product-code" value="${escapeHtml(data.product_code || '')}">
                <input type="hidden" name="items[${idx}][unit]" class="item-unit" value="${escapeHtml(data.unit || 'pcs')}">
            `;
        }

        const trHtml = `
            <tr class="retur-item-row">
                <td class="text-center">
                    <input type="hidden" name="items[${idx}][is_checked]" value="0">
                    <input type="checkbox" name="items[${idx}][is_checked]" value="1" class="form-check-input item-check" ${isChecked ? 'checked' : ''}>
                </td>
                <td>${productCellHtml}</td>
                <td>
                    <input type="number" name="items[${idx}][qty]" class="form-control form-control-sm text-center fw-bold item-qty" min="1" ${maxAttr} value="${data.qty || 1}" required>
                </td>
                <td>
                    <select name="items[${idx}][condition]" class="form-select form-select-sm item-condition" required>
                        <option value="good" ${condition === 'good' ? 'selected' : ''}>Baik / Layak Jual</option>
                        <option value="damaged" ${condition === 'damaged' ? 'selected' : ''}>Rusak / Reject</option>
                    </select>
                </td>
                <td>
                    <select name="items[${idx}][rack_id]" class="form-select form-select-sm item-rack"></select>
                    <small class="text-danger rack-hint d-block mt-1" style="display:none;"></small>
                </td>
                <td>
                    <input type="number" name="items[${idx}][unit_price]" class="form-control form-control-sm text-end item-price" min="0" step="0.01" value="${parseFloat(data.unit_price || 0)}" required>
                </td>
                <td>
                    <input type="text" name="items[${idx}][reason]" class="form-control form-control-sm" placeholder="Alasan retur..." value="${escapeHtml(data.reason || '')}">
                </td>
                <td class="text-center">
                    <button type="button" class="btn btn-sm btn-outline-danger p-1 px-2 btn-remove-item" title="Hapus Baris">
                        <i class="feather icon-trash-2"></i>
                    </button>
                </td>
            </tr>
        `;

        const $row = $(trHtml);
        $row.data('product-racks', prodRacks);
        $row.data('default-rack', defaultRack);
        $('#retur-items-body').append($row);

        refreshRowRackBehavior($row);
        recalculateSummary();
    }

    function recalculateSummary() {
        const type = getCurrentType();
        let selectedCount = 0;
        let qtyGood = 0;
        let qtyDamaged = 0;
        let stockDelta = 0;
        let grandTotal = 0;

        $('#retur-items-body .retur-item-row').each(function () {
            const $row = $(this);
            const checked = $row.find('.item-check').is(':checked');
            $row.toggleClass('table-secondary text-muted', !checked);
            if (!checked) return;

            selectedCount++;
            const qty = parseInt($row.find('.item-qty').val()) || 0;
            const cond = $row.find('.item-condition').val() || 'good';
            const price = parseFloat($row.find('.item-price').val()) || 0;
            const rackVal = $row.find('.item-rack').val() || '';

            if (cond === 'damaged') {
                qtyDamaged += qty;
            } else {
                qtyGood += qty;
            }

            if (type === 'sales') {
                if (cond === 'good') stockDelta += qty;
            } else {
                if (rackVal !== '') stockDelta -= qty;
            }

            grandTotal += qty * price;
        });

        $('#sum-item-count').text(selectedCount + ' item');
        $('#sum-qty-good').text(qtyGood + ' qty');
        $('#sum-qty-damaged').text(qtyDamaged + ' qty');
        $('#sum-grand-total').text('Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(grandTotal)));

        if (stockDelta > 0) {
            $('#sum-stock-impact').text(`+${stockDelta} qty (Masuk ke Rak)`).removeClass('text-danger text-muted').addClass('text-success');
        } else if (stockDelta < 0) {
            $('#sum-stock-impact').text(`${stockDelta} qty (Keluar dari Rak)`).removeClass('text-success text-muted').addClass('text-danger');
        } else {
            $('#sum-stock-impact').text('0 qty (Tidak mengubah stok rak)').removeClass('text-success text-danger').addClass('text-muted');
        }
    }

    function switchReturTypeUi() {
        const type = getCurrentType();
        if (type === 'sales') {
            $('#card-type-sales').addClass('active-sales').removeClass('bg-white');
            $('#card-type-purchase').removeClass('active-purchase').addClass('bg-white');
            $('#sales-ref-fields').show();
            $('#purchase-ref-fields').hide();
            $('#th-rack-label').text('Rak Tujuan (Masuk)');
        } else {
            $('#card-type-purchase').addClass('active-purchase').removeClass('bg-white');
            $('#card-type-sales').removeClass('active-sales').addClass('bg-white');
            $('#sales-ref-fields').hide();
            $('#purchase-ref-fields').show();
            $('#th-rack-label').text('Rak Asal (Keluar)');
        }

        $('#retur-items-body .retur-item-row').each(function () {
            refreshRowRackBehavior($(this));
        });
        recalculateSummary();
    }

    function loadSalesOrderItems(soId) {
        $('#ref-error-indicator').hide();
        if (!soId) return;

        $('#ref-loading-indicator').show();
        $.get(salesOrderApiTemplate.replace('__ID__', encodeURIComponent(soId)))
            .done(function (res) {
                $('#ref-loading-indicator').hide();
                if (!res || !res.success || !res.data) return;

                if (res.data.customer_id) {
                    $('#customer_id').val(res.data.customer_id);
                }
                if (res.data.reference_number) {
                    $('#reference_number').val(res.data.reference_number);
                }

                $('#retur-items-body').empty();
                const items = res.data.items || [];
                if (items.length === 0) {
                    addItemRow({}, true);
                } else {
                    items.forEach(it => addItemRow({
                        supplier_product_id: it.supplier_product_id,
                        product_code: it.product_code,
                        product_name: it.product_name,
                        unit: it.unit,
                        ordered_qty: it.ordered_qty,
                        qty: 1,
                        rack_id: it.rack_id,
                        unit_price: it.unit_price,
                        condition: 'good',
                    }, false));
                }
            })
            .fail(function () {
                $('#ref-loading-indicator').hide();
                $('#ref-error-indicator').text('Gagal memuat item Sales Order. Anda tetap dapat menambah item secara manual.').show();
            });
    }

    function loadSupplierPoItems(poId) {
        $('#ref-error-indicator').hide();
        if (!poId) return;

        $('#ref-loading-indicator').show();
        $.get(supplierPoApiTemplate.replace('__ID__', encodeURIComponent(poId)))
            .done(function (res) {
                $('#ref-loading-indicator').hide();
                if (!res || !res.success || !res.data) return;

                if (res.data.supplier_id) {
                    $('#supplier_id').val(res.data.supplier_id);
                }
                if (res.data.reference_number) {
                    $('#reference_number').val(res.data.reference_number);
                }

                $('#retur-items-body').empty();
                const items = res.data.items || [];
                if (items.length === 0) {
                    addItemRow({}, true);
                } else {
                    items.forEach(it => addItemRow({
                        supplier_product_id: it.supplier_product_id,
                        product_code: it.product_code,
                        product_name: it.product_name,
                        unit: it.unit,
                        ordered_qty: it.ordered_qty,
                        qty: 1,
                        racks: it.racks || [],
                        default_rack_id: it.default_rack_id || '',
                        unit_price: it.unit_price,
                        condition: 'good',
                    }, false));
                }
            })
            .fail(function () {
                $('#ref-loading-indicator').hide();
                $('#ref-error-indicator').text('Gagal memuat item Supplier PO. Anda tetap dapat menambah item secara manual.').show();
            });
    }

    $('input[name="retur_type"]').on('change', function () {
        $('#retur-items-body').empty();
        $('#reference_number').val('');
        switchReturTypeUi();
        if (getCurrentType() === 'sales' && $('#sales_order_id').val()) {
            loadSalesOrderItems($('#sales_order_id').val());
        } else if (getCurrentType() === 'purchase' && $('#supplier_po_id').val()) {
            loadSupplierPoItems($('#supplier_po_id').val());
        } else {
            addItemRow({}, true);
        }
    });

    $('#sales_order_id').on('change', function () {
        const val = $(this).val();
        if (val) {
            loadSalesOrderItems(val);
        } else {
            $('#retur-items-body').empty();
            addItemRow({}, true);
        }
    });

    $('#supplier_po_id').on('change', function () {
        const val = $(this).val();
        if (val) {
            loadSupplierPoItems(val);
        } else {
            $('#retur-items-body').empty();
            addItemRow({}, true);
        }
    });

    $('#btn-add-manual-item').on('click', function () {
        addItemRow({}, true);
    });

    $(document).on('change', '.manual-product-select', function () {
        const $row = $(this).closest('.retur-item-row');
        const $opt = $(this).find('option:selected');
        const prodId = $(this).val();
        const prod = findProductById(prodId);

        $row.find('.item-product-name').val($opt.data('name') || '');
        $row.find('.item-product-code').val($opt.data('sku') || '');
        $row.find('.item-unit').val($opt.data('unit') || 'pcs');
        $row.find('.item-price').val($opt.data('price') || 0);
        $row.data('product-racks', prod ? prod.racks : []);
        $row.data('default-rack', (getCurrentType() === 'purchase' && prod && prod.racks.length > 0) ? prod.racks[0].rack_id : '');
        refreshRowRackBehavior($row);
        recalculateSummary();
    });

    $(document).on('change', '.item-condition', function () {
        const $row = $(this).closest('.retur-item-row');
        refreshRowRackBehavior($row);
        recalculateSummary();
    });

    $(document).on('input change', '.item-check, .item-qty, .item-price, .item-rack', function () {
        recalculateSummary();
    });

    $('#check-all-retur-items').on('change', function () {
        const checked = this.checked;
        $('#retur-items-body .item-check').prop('checked', checked);
        recalculateSummary();
    });

    $(document).on('click', '.btn-remove-item', function () {
        if ($('#retur-items-body .retur-item-row').length > 1) {
            $(this).closest('.retur-item-row').remove();
            recalculateSummary();
        } else {
            alert('Minimal harus ada 1 baris barang retur.');
        }
    });

    // Proteksi double-submit
    $('#retur-form').on('submit', function () {
        const $btn = $('#btn-submit-retur');
        if ($btn.prop('disabled')) return false;
        $btn.prop('disabled', true)
            .html('<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Menyimpan...');
    });

    // Initial load
    switchReturTypeUi();
    if (getCurrentType() === 'sales' && $('#sales_order_id').val()) {
        loadSalesOrderItems($('#sales_order_id').val());
    } else if (getCurrentType() === 'purchase' && $('#supplier_po_id').val()) {
        loadSupplierPoItems($('#supplier_po_id').val());
    } else {
        addItemRow({}, true);
    }
});
</script>
@endpush
