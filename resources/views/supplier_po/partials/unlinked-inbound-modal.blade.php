<!-- Modal Pilih Barang Masuk Gudang (Tanpa PO / Non-PO) -->
<div class="modal fade" id="unlinkedInboundModal" tabindex="-1" aria-labelledby="unlinkedInboundModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-light py-3 border-bottom">
                <div>
                    <h5 class="modal-title fw-bold text-dark mb-0" id="unlinkedInboundModalLabel">
                        <i class="feather icon-package text-primary me-2"></i>Pilih Barang Masuk Gudang (Tanpa PO)
                    </h5>
                    <small class="text-muted">Pilih barang yang sudah masuk gudang lebih dulu agar ditautkan ke PO ini tanpa menambah stok ganda.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" data-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body py-3">
                <!-- Filter Bar -->
                <div class="row g-2 align-items-end mb-3 pb-3 border-bottom">
                    <div class="col-12 col-md-4">
                        <label for="inbound-picker-supplier" class="form-label small fw-semibold text-dark mb-1">Filter Supplier</label>
                        <select id="inbound-picker-supplier" class="form-select form-select-sm">
                            <option value="">Semua Supplier</option>
                            @foreach($suppliers as $supplier)
                                <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-5">
                        <label for="inbound-picker-search" class="form-label small fw-semibold text-dark mb-1">Cari Barang / SKU / ID Inbound / No. SJ / PIC</label>
                        <input type="text" id="inbound-picker-search" class="form-control form-control-sm" placeholder="Ketik kata kunci pencarian...">
                    </div>
                    <div class="col-12 col-md-3 d-flex gap-2">
                        <button type="button" id="btn-inbound-picker-reset" class="btn btn-sm btn-outline-secondary w-100">
                            <i class="feather icon-rotate-ccw me-1"></i> Reset
                        </button>
                    </div>
                </div>

                <!-- Info Anti Double Stock -->
                <div class="alert alert-light border py-2 px-3 small text-dark mb-3 d-flex align-items-start gap-2">
                    <i class="feather icon-shield text-primary mt-1 flex-shrink-0"></i>
                    <div>
                        Barang yang dipilih di bawah <strong>sudah tercatat masuk gudang</strong>. Saat PO disimpan, status PO otomatis menjadi <strong>Received</strong> dan referensi di Kartu Stok akan diperbarui ke nomor PO ini <strong>tanpa menambah stok dua kali</strong>.
                    </div>
                </div>

                <!-- Loading State -->
                <div id="inbound-picker-loading" class="text-center py-5" style="display: none;">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Memuat...</span>
                    </div>
                    <div class="text-muted small mt-2">Memuat daftar barang masuk tanpa PO...</div>
                </div>

                <!-- Error State -->
                <div id="inbound-picker-error" class="text-center py-4" style="display: none;">
                    <div class="text-danger fw-semibold mb-2">
                        <i class="feather icon-alert-triangle me-1"></i>
                        <span id="inbound-picker-error-text">Gagal memuat daftar barang masuk.</span>
                    </div>
                    <button type="button" id="btn-retry-inbound-picker" class="btn btn-sm btn-outline-primary">
                        <i class="feather icon-refresh-cw me-1"></i> Coba Lagi
                    </button>
                </div>

                <!-- Empty State -->
                <div id="inbound-picker-empty" class="text-center py-5 text-muted" style="display: none;">
                    <i class="feather icon-inbox d-block mb-2" style="font-size: 2rem;"></i>
                    <div class="fw-semibold text-dark">Tidak ada Barang Masuk tanpa PO yang tersedia.</div>
                    <small class="d-block mt-1">Barang masuk tanpa PO dapat diinput terlebih dahulu di menu <a href="{{ route('inbound.create') }}" target="_blank">Tambah Barang Masuk</a>.</small>
                </div>

                <!-- Table Container -->
                <div id="inbound-picker-table-wrap" style="display: none;">
                    <div class="table-responsive border rounded">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th class="text-center" style="width: 42px;">
                                        <input type="checkbox" id="inbound-picker-check-all" class="form-check-input" title="Pilih semua di halaman ini" aria-label="Pilih semua di halaman ini">
                                    </th>
                                    <th style="min-width: 145px;">ID Inbound &amp; Tanggal</th>
                                    <th style="min-width: 155px;">Supplier / No. SJ</th>
                                    <th style="min-width: 220px;">Barang &amp; SKU</th>
                                    <th class="text-center" style="width: 85px;">Qty Masuk</th>
                                    <th style="min-width: 150px;">Status &amp; Lokasi Rak</th>
                                    <th class="text-end" style="width: 120px;">Harga / HPP</th>
                                </tr>
                            </thead>
                            <tbody id="inbound-picker-tbody">
                                <!-- Dynamic rows -->
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination Bar -->
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                        <div class="small text-muted" id="inbound-picker-meta">Menampilkan 0 data</div>
                        <div class="d-flex align-items-center gap-2">
                            <button type="button" id="btn-inbound-prev-page" class="btn btn-sm btn-outline-secondary" disabled>
                                <i class="feather icon-chevron-left"></i> Sebelumnya
                            </button>
                            <span class="small fw-semibold text-dark" id="inbound-picker-page-label">Hal 1 / 1</span>
                            <button type="button" id="btn-inbound-next-page" class="btn btn-sm btn-outline-secondary" disabled>
                                Berikutnya <i class="feather icon-chevron-right"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer bg-light py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="small text-dark">
                    Terpilih: <strong class="text-primary" id="inbound-picker-selected-count">0</strong> barang masuk
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal" data-dismiss="modal">Batal</button>
                    <button type="button" id="btn-apply-selected-inbounds" class="btn btn-primary btn-sm fw-semibold" disabled>
                        <i class="feather icon-check me-1"></i> Tambahkan ke PO (<span id="inbound-picker-apply-count">0</span>)
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
