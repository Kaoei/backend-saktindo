@php
    if (!function_exists('terbilangRupiah') && file_exists(app_path('Helpers/terbilang.php'))) {
        require_once app_path('Helpers/terbilang.php');
    }

    // Fallback jika helper belum tersedia
    if (!function_exists('terbilangWords')) {
        function terbilangWords($angka): string
        {
            $angka = (int) $angka;
            $huruf = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
            if ($angka < 0) return 'Minus ' . terbilangWords(abs($angka));
            if ($angka < 12) return $huruf[$angka];
            if ($angka < 20) return trim(terbilangWords($angka - 10) . ' Belas');
            if ($angka < 100) return trim(terbilangWords(intval($angka / 10)) . ' Puluh ' . terbilangWords($angka % 10));
            if ($angka < 200) return trim('Seratus ' . terbilangWords($angka - 100));
            if ($angka < 1000) return trim(terbilangWords(intval($angka / 100)) . ' Ratus ' . terbilangWords($angka % 100));
            if ($angka < 2000) return trim('Seribu ' . terbilangWords($angka - 1000));
            if ($angka < 1000000) return trim(terbilangWords(intval($angka / 1000)) . ' Ribu ' . terbilangWords($angka % 1000));
            if ($angka < 1000000000) return trim(terbilangWords(intval($angka / 1000000)) . ' Juta ' . terbilangWords($angka % 1000000));
            if ($angka < 1000000000000) return trim(terbilangWords(intval($angka / 1000000000)) . ' Milyar ' . terbilangWords($angka % 1000000000));
            if ($angka < 1000000000000000) return trim(terbilangWords(intval($angka / 1000000000000)) . ' Triliun ' . terbilangWords($angka % 1000000000000));
            return '';
        }
    }
    if (!function_exists('terbilangRupiah')) {
        function terbilangRupiah($angka): string
        {
            $val = round((float) $angka, 2);
            if ($val == 0.0) return 'Nol Rupiah';
            $formatted = number_format(abs($val), 2, '.', '');
            [$intStr, $decStr] = explode('.', $formatted);
            $intPart = (int) $intStr;
            $decPart = (int) $decStr;
            $hasil = $intPart === 0 ? 'Nol' : trim(preg_replace('/\s+/', ' ', terbilangWords($intPart)));
            if ($decPart > 0) {
                $decKata = $decStr[0] === '0'
                    ? 'Nol ' . trim(preg_replace('/\s+/', ' ', terbilangWords((int) $decStr[1])))
                    : trim(preg_replace('/\s+/', ' ', terbilangWords($decPart)));
                $hasil .= ' Koma ' . $decKata;
            }
            if ($val < 0) $hasil = 'Minus ' . $hasil;
            return $hasil ? $hasil . ' Rupiah' : 'Nol Rupiah';
        }
    }
    if (!function_exists('terbilang')) {
        function terbilang($angka) { return terbilangWords($angka); }
    }

    $order = $invoice->salesOrder;
    $customer = $order?->customer; // Master_customer (bisa null jika order dibuat manual dgn customer_name saja)
    $items = $order?->items ?? collect();

    // Jika faktur gabungan, kumpulkan item dari semua sales order terkait
    if ($items->isEmpty() && isset($invoice->salesOrders) && $invoice->salesOrders->isNotEmpty()) {
        $items = $invoice->salesOrders->flatMap(function($so) {
            return $so->items ?? collect();
        });
        if (!$customer) {
            $customer = $invoice->salesOrders->first()?->customer;
        }
    }

    // Ambil data custom jika disediakan dari form cetak
    $c = $custom ?? [];

    $paperSize = $c['paper_size'] ?? 'continuous_half';
    $fontMode = $c['font_mode'] ?? 'dotmatrix';
    $showLogo = isset($c['show_logo']) ? (bool) $c['show_logo'] : true;
    $isHtmlPrint = $isHtmlPrint ?? false;

    $invoiceNumber = !empty($c['invoice_number']) ? $c['invoice_number'] : ($invoice->invoice_number ?? $invoice->id);

    // Permintaan user: No Faktur dan No Reff harus sama
    $poNumber = !empty($c['po_number']) ? $c['po_number'] : $invoiceNumber;

    $invoiceDateObj = (!empty($c['invoice_date']) ? \Carbon\Carbon::parse($c['invoice_date']) : ($invoice->invoice_date ? \Carbon\Carbon::parse($invoice->invoice_date) : now()))->locale('id');
    $dueDateObj = (!empty($c['due_date']) ? \Carbon\Carbon::parse($c['due_date']) : ($invoice->due_date ? \Carbon\Carbon::parse($invoice->due_date) : null))?->locale('id');
    $notesText = isset($c['notes']) ? $c['notes'] : ($order->notes ?? '');
    // Jika keterangan kosong tetapi terdapat referensi PO customer, cantumkan di keterangan
    if (empty($notesText) && !empty($order?->customer_po_number) && !preg_match('/^(PO-\d{8}-[A-Za-z0-9]{5}|WEB-\d{14}-[A-Za-z0-9]+)$/', $order->customer_po_number)) {
        $notesText = $order->customer_po_number;
    }

    // Permintaan user: Jika bukan SJB Pajak, no seri faktur pajak tidak diperlukan
    $isSjbPajak = ($invoice->tax_type === 'sjb_pajak') || ($order?->sales_type === 'sjb_pajak');
    $fakturPajakText = '';
    if ($isSjbPajak) {
        $fakturPajakText = isset($c['faktur_pajak']) ? trim((string)$c['faktur_pajak']) : ($invoice->faktur_number ?? '');
    }

    $customerDisplayName = !empty($c['customer_name'])
        ? $c['customer_name']
        : ($order?->customer_name ?? $invoice->salesOrders?->first()?->customer_name ?? ($customer->nama_customer ?? 'CASH'));

    $customerAddressText = !empty($c['customer_address'])
        ? $c['customer_address']
        : ($customer?->alamat ? $customer->alamat . (!empty($customer->kota) ? ', ' . $customer->kota : '') : ($order->shipping_address ?? ''));

    // Items list
    $customItemsList = !empty($c['items']) && is_array($c['items']) ? collect($c['items']) : null;

    $subtotal = isset($c['subtotal']) && $c['subtotal'] !== ''
        ? (function_exists('parseFlexibleMoney') ? parseFlexibleMoney($c['subtotal']) : (float) $c['subtotal'])
        : (float) ($invoice->subtotal ?? 0);

    $taxAmount = isset($c['tax_amount']) && $c['tax_amount'] !== ''
        ? (function_exists('parseFlexibleMoney') ? parseFlexibleMoney($c['tax_amount']) : (float) $c['tax_amount'])
        : (float) ($invoice->tax_amount ?? 0);

    $grandTotal = isset($c['grand_total']) && $c['grand_total'] !== ''
        ? (function_exists('parseFlexibleMoney') ? parseFlexibleMoney($c['grand_total']) : (float) $c['grand_total'])
        : (float) ($invoice->grand_total ?? 0);

    if ($grandTotal <= 0 && $subtotal > 0) {
        $grandTotal = $subtotal + $taxAmount;
    }

    $terbilangText = !empty($c['terbilang']) && trim((string) $c['terbilang']) !== ''
        ? trim((string) $c['terbilang'])
        : (function_exists('terbilangRupiah') ? terbilangRupiah($grandTotal) : (trim(terbilang($grandTotal)) . ' Rupiah'));

    $signerName = !empty($c['signer_name']) ? $c['signer_name'] : 'FENIKI';
    $signerTitle = !empty($c['signer_title']) ? $c['signer_title'] : 'DIREKTUR';
    $userName = !empty($c['user_name']) ? $c['user_name'] : (auth()->user()?->name ?? 'SALSA');
    $computerName = !empty($c['computer_name']) ? $c['computer_name'] : 'JAYA';

    // Entity / Nama Toko
    // Pastikan tax_type pada invoice (misal setelah pindah JS -> SJB) menjadi sumber utama,
    // jangan sampai tertimpa sales_type lama milik SO.
    $taxType = strtolower((string) ($invoice->tax_type ?? ''));
    if ($taxType === '') {
        $taxType = strtolower((string) ($order?->sales_type ?? 'sjb_pajak'));
    }
    $isSjbExplicit = in_array($taxType, ['sjb_pajak', 'sjb_non_pajak', 'sjb'], true);
    $isJs = !$isSjbExplicit && (
        in_array($taxType, ['js', 'non_pajak', 'js_non_pajak'], true)
        || ($order?->sales_type === 'js')
    );
    if (!empty($c['company_name'])) {
        $upperCustomCo = strtoupper((string) $c['company_name']);
        if (str_contains($upperCustomCo, 'JAYA SAKTI')) {
            $isJs = true;
        } elseif (str_contains($upperCustomCo, 'SAKTINDO') || str_contains($upperCustomCo, 'SJB')) {
            $isJs = false;
        }
    }
    $defaultCompanyName = $isJs ? 'JAYA SAKTI' : 'PT. SAKTINDO JAYA BERSAMA';
    $companyName = !empty($c['company_name']) ? $c['company_name'] : $defaultCompanyName;
    $companyAddress = !empty($c['company_address']) ? $c['company_address'] : ($isJs 
        ? "PASAR KENARI AKS 110\nJL. SALEMBA RAYA\nSENEN , JAKARTA PUSAT"
        : "PASAR KENARI ALO D AKS 110\nJL. SALEMBA RAYA\nSENEN , JAKARTA PUSAT-10430");
    $bankAccountName = !empty($c['bank_account_name']) ? $c['bank_account_name'] : $companyName;
    $bankAccountDetails = !empty($c['bank_account_details']) ? $c['bank_account_details'] : "BCA KENARI . REK NO. 068.3055678";

    // Logo Perusahaan dari Web Customization (Sidebar Logo)
    // Sesuai arahan pengguna: Pada nota JS, logo Saktindo dihapus agar tidak pecah/buram pada printer dot-matrix
    $logoBase64 = null;
    if ($showLogo && !$isJs) {
        $sidebarLogoSetting = \App\Models\WebSetting::getValue('sidebar_logo_path');
        $possibleLogoPaths = [];

        if (!empty($sidebarLogoSetting)) {
            $cleanPath = ltrim(str_replace('public/', '', $sidebarLogoSetting), '/');
            $possibleLogoPaths[] = storage_path('app/public/' . $cleanPath);
            $possibleLogoPaths[] = public_path('storage/' . $cleanPath);
            $possibleLogoPaths[] = public_path($cleanPath);
        }
        // Fallback paths
        $possibleLogoPaths[] = storage_path('app/public/branding/logo-saktindo.png');
        $possibleLogoPaths[] = public_path('images/logo-saktindo.png');
        $possibleLogoPaths[] = public_path('src/img/gapuraWhite.png');
        $possibleLogoPaths[] = public_path('DashboardKit-main/images/logo.svg');

        foreach ($possibleLogoPaths as $path) {
            if (!empty($path) && file_exists($path) && is_readable($path) && filesize($path) > 0) {
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                $mime = match($ext) {
                    'png' => 'image/png',
                    'jpg', 'jpeg' => 'image/jpeg',
                    'svg' => 'image/svg+xml',
                    'webp' => 'image/webp',
                    default => mime_content_type($path) ?: 'image/png',
                };
                $logoBase64 = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($path));
                break;
            }
        }
    }
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Faktur {{ $invoiceNumber }}</title>
    <style>
        @page {
            @if($isHtmlPrint)
                {{-- margin: 0 menghilangkan header & footer bawaan browser (tanggal/jam & judul halaman) saat print, tetap membuka pilihan ukuran kertas --}}
                size: auto;
                margin: 0;
            @elseif($paperSize === 'b5_landscape')
                size: 250mm 176mm landscape;
                margin: 0;
            @elseif($paperSize === 'b5_portrait')
                size: 176mm 250mm portrait;
                margin: 0;
            @elseif($paperSize === 'continuous_half')
                size: 8.5in 5.5in;
                margin: 0;
            @elseif($paperSize === 'continuous_full')
                size: 8.5in 11in;
                margin: 0;
            @elseif($paperSize === 'a4_landscape')
                size: 297mm 210mm landscape;
                margin: 0;
            @else
                size: 210mm 297mm portrait;
                margin: 0;
            @endif
        }

        * {
            box-sizing: border-box;
            text-shadow: none !important;
        }

        body {
            @if($fontMode === 'dotmatrix')
                font-family: 'Consolas', 'Lucida Console', 'Tahoma', 'Courier New', monospace !important;
                font-size: 16px;
                font-weight: 400 !important;
                letter-spacing: 0.25px;
                color: #000000 !important;
                -webkit-font-smoothing: none !important;
                text-rendering: geometricPrecision !important;
            @else
                font-family: 'Tahoma', Arial, Helvetica, sans-serif !important;
                font-size: 16px;
                font-weight: 400 !important;
                letter-spacing: 0.2px;
                color: #000000 !important;
                -webkit-font-smoothing: antialiased !important;
            @endif
            margin: 0;
            padding: 0;
            background: #ffffff;
            line-height: 1.35;
            font-variant-numeric: tabular-nums;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        .page-container,
        .page-container td,
        .page-container th,
        .page-container div,
        .page-container span,
        .page-container strong,
        .page-container b {
            color: #000000 !important;
            font-weight: 400 !important;
            -webkit-text-stroke: 0 !important;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 4px;
        }

        .header-table td {
            vertical-align: top;
            padding: 0;
        }

        .company-name {
            font-size: 20px;
            font-weight: 400;
            margin-bottom: 2px;
            letter-spacing: 0.3px;
            color: #000000;
        }

        .company-address {
            font-size: 14px;
            font-weight: 400;
            line-height: 1.32;
            color: #000000;
        }

        .faktur-title {
            text-align: center;
            font-size: 25px;
            font-weight: 400;
            text-decoration: underline;
            padding-top: 2px;
            letter-spacing: 2.5px;
            color: #000000;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 2px;
            font-weight: 400;
        }

        .info-table td {
            padding: 1px 2px;
            font-size: 14.5px;
            font-weight: 400;
            vertical-align: top;
        }

        .customer-box {
            border: 2px solid #000000;
            width: 100%;
            min-height: 52px;
            text-align: left;
            padding: 5px 8px;
            font-size: 15.5px;
            font-weight: 400;
            line-height: 1.32;
            background: #ffffff;
        }

        .customer-name {
            font-weight: 400;
            font-size: 17.5px;
            letter-spacing: 0.25px;
            margin-bottom: 2px;
            color: #000000;
        }

        .ref-table {
            width: 100%;
            margin-top: 4px;
            border-collapse: collapse;
            font-size: 14.5px;
            font-weight: 400;
        }

        .ref-table td {
            padding: 2px 12px 2px 0;
            vertical-align: top;
        }
        .ref-table td.nowrap {
            white-space: nowrap;
        }
        .ref-table td:last-child {
            padding-right: 0;
        }

        .label-bold {
            font-weight: 400;
        }

        /* TABEL BARANG: GARIS HITAM TEGAS (2px) UNTUK DOT-MATRIX & LASER */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
            table-layout: fixed;
            font-size: 16px;
            font-weight: 400;
            border: 2px solid #000000;
        }

        .items-table thead {
            display: table-header-group;
        }

        .items-table tbody tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        .items-table th,
        .items-table td {
            font-size: 16px;
            font-weight: 400;
            line-height: 1.38;
            word-wrap: break-word;
            word-break: break-word;
            overflow: visible;
            font-variant-numeric: tabular-nums;
        }

        .items-table th {
            border: 2px solid #000000;
            padding: 6px 6px;
            font-weight: 400;
            text-align: center;
            background: #ffffff;
        }

        .items-table td {
            border-left: 2px solid #000000;
            border-right: 2px solid #000000;
            border-top: none;
            border-bottom: none;
            padding: 5px 6px;
            font-weight: 400;
            vertical-align: top;
        }

        .items-table td.center {
            text-align: center;
        }

        .items-table td.right {
            text-align: right;
        }

        .items-table td.nowrap {
            white-space: nowrap;
        }

        .items-table tr.last-row td {
            border-bottom: 2px solid #000000;
        }

        .items-table .spacer-row td {
            border-left: 2px solid #000000;
            border-right: 2px solid #000000;
            border-top: none;
            border-bottom: none;
        }

        .subtotal-table {
            width: 100%;
            margin-top: 4px;
            border-collapse: collapse;
            font-size: 16px;
            font-weight: 400;
            font-variant-numeric: tabular-nums;
        }

        .bottom-section {
            width: 100%;
            margin-top: 4px;
            border-collapse: collapse;
            page-break-inside: avoid;
        }

        .bottom-section td {
            vertical-align: top;
            padding: 0;
        }

        .signature-block {
            text-align: center;
            padding: 0 8px;
        }

        .signature-space {
            height: 95px;
        }

        .signature-name {
            font-weight: 400;
            font-size: 16px;
            text-decoration: underline;
        }

        .total-box {
            text-align: right;
            padding-left: 8px;
        }

        .total-line {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 8px;
            font-weight: 400;
            font-size: 15.5px;
            border-bottom: 2px solid #000000;
            padding-bottom: 2px;
            margin-top: 22px;
            white-space: nowrap;
            font-variant-numeric: tabular-nums;
        }

        .footer-table {
            width: 100%;
            margin-top: 4px;
            border-collapse: collapse;
        }

        .page-container {
            padding: {{ $isHtmlPrint ? '12mm 10mm 8mm 10mm' : '8mm 8mm 4mm 8mm' }};
        }

        .invoice-totals-footer {
            page-break-inside: avoid;
            break-inside: avoid;
            clear: both;
            margin-top: 6px;
        }

        @if($isHtmlPrint && in_array($paperSize, ['continuous_half', 'b5_landscape'], true))
        .page-container.single-page-layout {
            width: 100%;
            min-height: {{ $paperSize === 'b5_landscape' ? '170mm' : '526px' }};
            padding: 12mm 10mm 8mm 10mm;
            display: flex;
            flex-direction: column;
        }
        .page-container.single-page-layout .header-table,
        .page-container.single-page-layout .ref-table,
        .page-container.single-page-layout .invoice-totals-footer {
            flex-shrink: 0;
        }
        .page-container.single-page-layout .items-flex-wrapper {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            min-height: 0;
        }
        .page-container.single-page-layout .items-flex-wrapper .items-table {
            height: 100%;
        }
        .page-container.single-page-layout .items-flex-wrapper .items-table tr.spacer-row {
            height: 100%;
        }
        .page-container.single-page-layout .items-flex-wrapper .items-table tr.spacer-row td {
            height: auto !important;
        }
        @endif

        @media print {
            .no-print {
                display: none !important;
            }
            * {
                text-shadow: none !important;
                filter: none !important;
            }
            body {
                margin: 0 !important;
                padding: 0 !important;
                background: #ffffff !important;
                color: #000000 !important;
                -webkit-font-smoothing: none !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            /* Standard block flow during print prevents Chromium flexbox fragmentation overlapping totals on top of item rows */
            .page-container,
            .page-container.single-page-layout {
                display: block !important;
                width: 100% !important;
                min-height: 0 !important;
                height: auto !important;
                padding: 10mm 10mm 8mm 10mm !important;
            }
            .page-container.single-page-layout .items-flex-wrapper,
            .items-flex-wrapper {
                display: block !important;
                flex: none !important;
                height: auto !important;
                min-height: 0 !important;
            }
            .page-container.single-page-layout .items-flex-wrapper .items-table,
            .items-flex-wrapper .items-table {
                height: auto !important;
            }
            .items-table thead {
                display: table-header-group !important;
            }
            .items-table tbody tr {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
            }
            .invoice-totals-footer {
                page-break-inside: avoid !important;
                break-inside: avoid !important;
                clear: both !important;
                margin-top: 6px !important;
            }
            .page-container,
            .page-container td,
            .page-container th,
            .page-container div,
            .page-container span,
            .page-container strong,
            .page-container b {
                color: #000000 !important;
                font-weight: 400 !important;
                -webkit-text-stroke: 0 !important;
            }
        }
    </style>
</head>
<body>

    @if($isHtmlPrint)
        <div class="no-print" style="background: #0f172a; color: #f8fafc; padding: 12px 18px; margin-bottom: 12px; border-radius: 6px; font-family: system-ui, -apple-system, sans-serif; box-shadow: 0 2px 8px rgba(0,0,0,0.2);">
            <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #334155; padding-bottom: 8px; margin-bottom: 8px;">
                <div>
                    <strong style="color: #38bdf8; font-size: 14px;">🖨️ Mode Cetak Epson LX-310 (Direct Browser Print)</strong>
                    <div style="font-size: 12px; color: #cbd5e1; margin-top: 2px;">
                        Ukuran: <strong>Continuous Form 8.5" x 5.5" (Bagi 2)</strong> &bull; Font: <strong>Tahoma Normal &amp; Tajam</strong> (Tanpa Bold)
                    </div>
                </div>
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <select id="toolbar-paper-select" style="background: #1e293b; color: #f8fafc; border: 1px solid #475569; padding: 7px 10px; border-radius: 4px; font-size: 12px;">
                        <option value="auto" selected>Ukuran Kertas: Bebas (Pilih di Printer)</option>
                        <option value="b5_landscape">B5 Landscape (250mm x 176mm)</option>
                        <option value="b5_portrait">B5 Portrait (176mm x 250mm)</option>
                        <option value="continuous_half">Continuous Half (8.5" x 5.5" / LX-310)</option>
                        <option value="a4_landscape">A4 Landscape</option>
                        <option value="a4_portrait">A4 Portrait</option>
                    </select>
                    <button type="button" onclick="window.print()" style="background: #16a34a; color: white; border: none; padding: 8px 18px; border-radius: 4px; font-weight: 700; cursor: pointer; display: flex; align-items: center; gap: 6px; font-size: 13px;">
                        Cetak / Pilih Printer
                    </button>
                    <a href="{{ route('sales-finance.invoices.pdf', ['invoice' => $invoice->id, 'action' => 'stream', 'paper_size' => $paperSize]) }}" style="background: #2563eb; color: white; border: none; padding: 8px 14px; border-radius: 4px; font-weight: 600; text-decoration: none; font-size: 13px;">
                        Buka PDF
                    </a>
                    <button type="button" onclick="window.close()" style="background: #475569; color: white; border: none; padding: 8px 14px; border-radius: 4px; cursor: pointer; font-size: 13px;">
                        Tutup
                    </button>
                </div>
            </div>
            <div style="font-size: 11px; color: #94a3b8; display: flex; gap: 16px; flex-wrap: wrap;">
                <span>💡 <strong>Panduan Print Dialog Browser:</strong></span>
                <span>• Tata Letak (Layout): <strong style="color:#fde047;">Lanskap / Landscape</strong></span>
                <span>• Margin: <strong style="color:#fde047;">None (Tanpa Margin)</strong></span>
                <span>• Skala (Scale): <strong style="color:#fde047;">100% / Default</strong></span>
                <span>• Warna: <strong style="color:#fde047;">Hitam & Putih (Black & White)</strong></span>
            </div>
        </div>
    @endif

    @php
        // Konsolidasi item lebih awal agar dapat menentukan layout single-page vs multi-page sebelum merender container
        $rawDisplayItems = $customItemsList ?? $items;
        $consolidatedItems = collect();
        foreach ($rawDisplayItems as $item) {
            $pName = is_array($item) ? ($item['name'] ?? $item['item_name'] ?? $item['product_name'] ?? '') : ($item->product_name ?? '');
            $pCode = is_array($item) ? ($item['code'] ?? $item['product_code'] ?? '') : ($item->product_code ?? '');
            $pQty = (float) (is_array($item) ? ($item['qty'] ?? $item['quantity'] ?? 0) : ($item->quantity ?? 0));
            $pUnit = is_array($item) ? ($item['unit'] ?? 'PCS') : ($item->unit ?? 'PCS');
            $rawPrice = is_array($item) ? ($item['price'] ?? $item['unit_price'] ?? 0) : ($item->unit_price ?? 0);
            $pPrice = function_exists('parseFlexibleMoney') ? parseFlexibleMoney($rawPrice) : (float) $rawPrice;

            $d1 = (float) (is_array($item) ? ($item['discount_1'] ?? $item['discount1'] ?? 0) : ($item->discount_1 ?? $item->discount ?? 0));
            $d2 = (float) (is_array($item) ? ($item['discount_2'] ?? $item['discount2'] ?? 0) : ($item->discount_2 ?? 0));

            $pTotal = is_array($item) && isset($item['subtotal']) && $item['subtotal'] !== ''
                ? (function_exists('parseFlexibleMoney') ? parseFlexibleMoney($item['subtotal']) : (float) $item['subtotal'])
                : (is_array($item) && isset($item['line_total']) && $item['line_total'] !== ''
                    ? (function_exists('parseFlexibleMoney') ? parseFlexibleMoney($item['line_total']) : (float) $item['line_total'])
                    : ($pPrice * (1 - $d1/100) * (1 - $d2/100) * $pQty));
            if ($pTotal <= 0 && !is_array($item)) {
                $pTotal = (float) ($item->line_total ?? ($pPrice * $pQty));
            }

            $key = trim(strtolower($pName)) . '|' . round($pPrice, 2) . '|' . round($d1, 2) . '|' . round($d2, 2) . '|' . strtoupper(trim($pUnit));
            if ($consolidatedItems->has($key)) {
                $existing = $consolidatedItems->get($key);
                $existing['qty'] += $pQty;
                $existing['total'] += $pTotal;
                $consolidatedItems->put($key, $existing);
            } else {
                $discs = [];
                if ($d1 > 0) $discs[] = rtrim(rtrim(number_format($d1, 2), '0'), '.');
                if ($d2 > 0) $discs[] = rtrim(rtrim(number_format($d2, 2), '0'), '.');
                $discDisplay = !empty($discs) ? implode('+ ', $discs) : '0+ 0';

                $consolidatedItems->put($key, [
                    'name' => $pName,
                    'code' => $pCode,
                    'unit' => $pUnit,
                    'qty' => $pQty,
                    'price' => $pPrice,
                    'd1' => $d1,
                    'd2' => $d2,
                    'disc_display' => $discDisplay,
                    'total' => $pTotal,
                ]);
            }
        }
        $displayItems = $consolidatedItems->values();
        $rowCount = count($displayItems);

        $estimatedLines = 0;
        foreach ($displayItems as $it) {
            $nameLen = strlen($it['name'] ?? '');
            $lines = max(1, (int) ceil($nameLen / 34));
            $estimatedLines += $lines;
        }
        $maxSinglePageLines = match ($paperSize) {
            'continuous_half' => 6,
            'b5_landscape'    => 9,
            'a4_landscape'    => 11,
            default           => 16,
        };
        $isMultiPage = $estimatedLines > $maxSinglePageLines;

        $targetHeightPx = match ($paperSize) {
            'continuous_half' => $isHtmlPrint ? 130 : 70,
            'b5_landscape'    => $isHtmlPrint ? 190 : 140,
            'a4_landscape'    => 220,
            default           => 340,
        };
        $usedHeightPx = $estimatedLines * 24;
        $spacerHeightPx = $isMultiPage ? 0 : max(0, $targetHeightPx - $usedHeightPx);
        $showSpacerRow = !$isMultiPage && $spacerHeightPx >= 8;
    @endphp

    <div class="page-container {{ ($isHtmlPrint && !$isMultiPage && in_array($paperSize, ['continuous_half', 'b5_landscape'], true)) ? 'single-page-layout' : '' }}">
        {{-- HEADER --}}
        <table class="header-table">
            <tr>
                <td style="width: 42%;">
                    <div class="company-name">{{ $companyName }}</div>
                    <div class="company-address">
                        {!! nl2br(e($companyAddress)) !!}
                    </div>
                </td>
                <td style="width: 24%; text-align: center;">
                    <div class="faktur-title">FAKTUR</div>
                </td>
                <td style="width: 34%;">
                    <table class="info-table">
                        <tr>
                            <td style="width: 32%;">Tanggal</td>
                            <td style="width: 68%;">
                                {{ $invoiceDateObj ? $invoiceDateObj->translatedFormat('d-F-Y') : now()->translatedFormat('d-F-Y') }}
                            </td>
                        </tr>
                        <tr>
                            <td colspan="2" style="padding-top: 1px;">Kepada Yth :</td>
                        </tr>
                    </table>
                    <div class="customer-box">
                        <div class="customer-name">{{ $customerDisplayName }}</div>
                        @if(!empty($customerAddressText))
                            <div>{!! nl2br(e($customerAddressText)) !!}</div>
                        @endif
                    </div>
                </td>
            </tr>
        </table>

        {{-- NO FAKTUR / NO REFF / KETERANGAN --}}
        <table class="ref-table">
            <tr>
                <td class="nowrap" style="width: 38%;">
                    <span class="label-bold">No. Faktur :</span>
                    {{ $invoiceNumber }}
                </td>
                <td class="nowrap" style="width: 36%;">
                    <span class="label-bold">No Reff :</span>
                    {{ $poNumber }}
                </td>
                <td style="width: 26%;">
                    <span class="label-bold">Keterangan :</span>
                    {{ $notesText }}
                </td>
            </tr>
            @if($isSjbPajak)
            <tr>
                <td colspan="2">
                    <span class="label-bold">No . Seri faktur Pajak :</span>
                    {{ ($fakturPajakText !== '' && $fakturPajakText !== '-') ? $fakturPajakText : '' }}
                </td>
                <td></td>
            </tr>
            @endif
        </table>

        {{-- TABEL BARANG --}}
        <div class="items-flex-wrapper">
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 5%;">No</th>
                    <th style="width: 35%;">Nama Barang</th>
                    <th style="width: 14%;">Qty</th>
                    <th style="width: 18%;">Harga</th>
                    <th style="width: 8%;">Disc</th>
                    <th style="width: 20%;">Jumlah</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($displayItems as $index => $item)
                    <tr class="{{ (!$showSpacerRow && $index === $rowCount - 1) ? 'last-row' : '' }}">
                        <td class="center">{{ $index + 1 }}</td>
                        <td>{{ $item['name'] }}</td>
                        <td class="center nowrap">{{ number_format($item['qty'], 2, ',', '.') }} {{ strtoupper($item['unit']) }}</td>
                        <td class="right nowrap">{{ number_format($item['price'], 2, ',', '.') }}</td>
                        <td class="center nowrap">{{ $item['disc_display'] }}</td>
                        <td class="right nowrap">{{ number_format($item['total'], 2, ',', '.') }}</td>
                    </tr>
                @endforeach

                @if($showSpacerRow)
                    {{-- Spacer Row hanya untuk faktur 1 halaman agar garis vertikal rapi sampai bawah tanpa merusak paginasi multi-halaman --}}
                    <tr class="spacer-row last-row">
                        <td style="height: {{ $spacerHeightPx }}px;">&nbsp;</td>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td></td>
                        <td></td>
                    </tr>
                @endif
            </tbody>
        </table>
        </div>

        <div class="invoice-totals-footer">
        {{-- SUBTOTAL / TERBILANG --}}
        <table class="subtotal-table">
            <tr>
                <td style="width: 72%; vertical-align: top;">
                    <div style="min-height: 22px; line-height: 1.35; font-size: 16px;">
                        <span class="label-bold">Terbilang :</span>
                        {{ $terbilangText }}
                    </div>
                </td>
                <td style="width: 28%; text-align: right; vertical-align: top; font-size: 16px;">
                    {{ number_format($subtotal > 0 ? $subtotal : $grandTotal, 2, ',', '.') }}
                </td>
            </tr>
        </table>

        {{-- JATUH TEMPO, PERHATIAN | TTD DI TENGAH | TOTAL RP DI KANAN --}}
        <table class="bottom-section">
            <tr>
                {{-- KIRI: Jatuh Tempo & Perhatian --}}
                <td style="width: 45%; vertical-align: top;">
                    <div style="font-size: 13.5px; margin-bottom: 5px;">
                        <span class="label-bold">Jatuh Tempo pada Tanggal :</span>
                        {{ $dueDateObj ? $dueDateObj->translatedFormat('l, j F, Y') : ($invoiceDateObj ? $invoiceDateObj->translatedFormat('l, j F, Y') : '-') }}
                    </div>

                    <table style="width: 100%; font-size: 11px; line-height: 1.32; border-collapse: collapse;">
                        <tr>
                            <td style="width: 21%; vertical-align: top; padding: 0;">Perhatian</td>
                            <td style="width: 79%; vertical-align: top; padding: 0;">
                                1. Barang-barang yang telah dibeli tidak dapat dikembalikan.<br>
                                2. Pembayaran dengan cek/giro belum berarti lunas sebelum diuangkan.<br>
                                3. CEK/GIRO atas nama : {{ $bankAccountName }}.<br>
                                &nbsp;&nbsp;&nbsp;{{ $bankAccountDetails }}
                            </td>
                        </tr>
                    </table>
                </td>

                {{-- TENGAH: Tanda Tangan (Sesuai Arahan User) --}}
                <td style="width: 23%; text-align: center; vertical-align: top;">
                    <div class="signature-block">
                        <div style="font-size: 15px;">Hormat Kami</div>
                        <div class="signature-space"></div>
                        <div class="signature-name">{{ $signerName }}</div>
                        <div style="font-size: 14.5px;">{{ $signerTitle }}</div>
                    </div>
                </td>

                {{-- KANAN: PPN (jika ada) & Total Rp --}}
                <td style="width: 32%; vertical-align: top;">
                    <div class="total-box">
                        @if($taxAmount > 0 || $isSjbPajak)
                            <table style="width: 100%; border-collapse: collapse; margin-top: 6px; margin-bottom: 4px; font-size: 16px; font-variant-numeric: tabular-nums;">
                                <tr>
                                    <td style="text-align: left; padding: 0;">PPN Rp.</td>
                                    <td style="text-align: right; padding: 0;">{{ number_format($taxAmount, 2, ',', '.') }}</td>
                                </tr>
                            </table>
                        @endif
                        <div class="total-line" style="{{ ($taxAmount > 0 || $isSjbPajak) ? 'margin-top: 6px;' : '' }}">
                            <span>Total Rp.</span>
                            <span>{{ number_format($grandTotal, 2, ',', '.') }}</span>
                        </div>
                    </div>
                </td>
            </tr>
        </table>

        {{-- FOOTER BAWAH --}}
        <table style="width: 100%; margin-top: 8px; font-size: 11.5px; border-collapse: collapse; color: #000000;">
            <tr>
                <td style="width: 75%; text-align: left;">
                    User : {{ $userName }}, Tgl Cetak : {{ now()->format('d/m/Y H:i:s') }} ,Komp : {{ $computerName }}
                </td>
                <td style="width: 25%; text-align: right;">
                    @if(!$isHtmlPrint || !$isMultiPage)
                        Page 1 of 1
                    @endif
                </td>
            </tr>
        </table>
        </div>
    </div>

    @if($isHtmlPrint)
        <style id="dynamic-page-size-style"></style>
        <script>
            (function () {
                const selectEl = document.getElementById('toolbar-paper-select');
                const styleEl = document.getElementById('dynamic-page-size-style');
                const rules = {
                    auto: '@page { size: auto; margin: 0; }',
                    b5_landscape: '@page { size: 250mm 176mm landscape; margin: 0; }',
                    b5_portrait: '@page { size: 176mm 250mm portrait; margin: 0; }',
                    continuous_half: '@page { size: 8.5in 5.5in; margin: 0; }',
                    a4_landscape: '@page { size: 297mm 210mm landscape; margin: 0; }',
                    a4_portrait: '@page { size: 210mm 297mm portrait; margin: 0; }'
                };
                if (selectEl && styleEl) {
                    selectEl.addEventListener('change', function () {
                        styleEl.textContent = rules[this.value] || rules.auto;
                    });
                }
                window.addEventListener('load', function () {
                    setTimeout(function () {
                        window.print();
                    }, 350);
                });
            })();
        </script>
    @endif

</body>
</html>
