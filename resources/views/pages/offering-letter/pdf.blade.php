<!DOCTYPE html>
<html lang="id">
{{--
    PDF offering letter (DomPDF), satu template untuk DW dan On Job Training. Gaya surat mengikuti PDF SK:
    kop bergaris ganda, judul bergaris bawah, tabel label–nilai, blok tanda tangan per penyetuju.
    Variabel: $l, $company, $positions, $departments, $stores, $logo (path lokal|null),
              $approvals (langkah putaran terakhir + 'signature'). Pembuat/pengaju tidak ikut tanda tangan.
--}}
@php
    $tgl = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d F Y') : '-';
    $rp = fn($v) => 'Rp' . number_format((float) $v, 0, ',', '.');
    $isDW = $l->letter_type === 'DW';
    $isDraft = $l->status !== 'Issued';
    $issuedOn = $l->issued_at ?? $l->submitted_at ?? now();
    $list = fn(array $items) => $items ? implode(', ', $items) : '-';
    // Rincian upah (upah utama + komponen tambahan berurutan); total hanya komponen bersatuan sama dengan upah utama
    $wageRows = $l->wageRows();
    $wageTotal = $l->wageTotal();
    $wageAside = collect($wageRows)->contains(fn($w) => !$w['counted'] && (float) $w['amount'] > 0);
    // "PT. MAHENDRADATA JAYA MANDIRI" -> "PT. Mahendradata Jaya Mandiri" (singkatan badan usaha tetap kapital)
    $companyTitle = collect(preg_split('/\s+/', trim((string) $company?->name)))
        ->map(fn($w) => preg_match('/^(PT|CV|UD|TBK|PERSERO)\.?$/i', $w) ? strtoupper($w) : mb_convert_case(mb_strtolower($w), MB_CASE_TITLE))
        ->implode(' ');
    // Blok tanda tangan: approver berurutan, lalu kandidat; 2 kolom per baris
    $signers = collect($approvals)->map(fn($a) => ['kind' => 'approver'] + $a)
        ->push(['kind' => 'candidate', 'name' => $l->candidate_name])
        ->chunk(2);
@endphp

<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>{{ $l->letter_number }}</title>
    <style>
        /* Hallmark · shape: print letter (DomPDF) · genre: editorial · theme: letterhead, after the SK PDF
         * paper: #ffffff · ink: #111111 · rule: #000000 / #bbbbbb · display: Times New Roman · body: Times New Roman
         * signature: one page that reads top to bottom like a real offer (who, where, pay, terms) and closes with every approver's signature beside the candidate's acceptance line
         * states: draft (watermark + "belum terbit" notes), issued, approver pending, no signature image, no logo
         * Hallmark · pre-emit critique: P4 H4 E4 S4 R4 V4 · weakest: H, the old letter stacked two numbered tables and a loose salary table; answered by four lettered sections with one label column and a ruled pay box */
        /* DomPDF: margin halaman dibaca dari html, jadi reset tidak boleh menyentuh html */
        /* Margin atas memberi ruang untuk kop yang diulang di setiap halaman (lihat .kop) */
        @page { margin: 46mm 16mm 20mm 16mm; }
        html { margin: 46mm 16mm 20mm 16mm; }
        body, div, p, ul, li, table, td { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Times New Roman', Times, serif; font-size: 10.5pt; line-height: 1.45; color: #111; }

        /* Watermark: logo samar, dan DRAFT selama belum terbit (diulang di setiap halaman) */
        .wm-logo { position: fixed; top: 32%; left: 0; right: 0; text-align: center; opacity: 0.06; z-index: -1; }
        .wm-logo img { max-width: 360px; max-height: 340px; }
        .wm-draft { position: fixed; top: 40%; left: 0; right: 0; text-align: center; z-index: -1;
            font-size: 96pt; font-weight: bold; color: #c00; opacity: 0.08; transform: rotate(-30deg); }

        /* Footer di setiap halaman */
        .foot { position: fixed; bottom: -12mm; left: 0; right: 0; border-top: 1px solid #bbb; padding-top: 3px; font-size: 7.5pt; color: #555; }
        .foot table { width: 100%; border-collapse: collapse; }
        .foot td { vertical-align: top; }
        .foot .r { text-align: right; }

        /* Kop surat */
        /* Kop surat: position fixed di area margin atas, jadi DomPDF menggambarnya di setiap halaman */
        .kop { position: fixed; top: -34mm; left: 0; right: 0; height: 28mm; border-bottom: 3px double #000; padding-bottom: 7px; }
        .kop table { width: 100%; border-collapse: collapse; }
        .kop-logo { width: 90px; vertical-align: middle; text-align: center; }
        .kop-logo img { max-height: 70px; max-width: 90px; }
        .kop-text { vertical-align: middle; text-align: center; padding: 0 8px; }
        .kop-company { font-size: 15pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        .kop-sub { font-size: 10pt; font-weight: bold; margin-top: 1px; }
        .kop-address { font-size: 8.5pt; margin-top: 3px; line-height: 1.35; }
        .kop-spacer { width: 90px; }

        /* Judul */
        .title { text-align: center; margin-bottom: 2px; }
        .title span { font-size: 13pt; font-weight: bold; text-transform: uppercase; text-decoration: underline; }
        .title-en { text-align: center; font-size: 10pt; font-style: italic; }
        .number { text-align: center; font-size: 10.5pt; margin: 2px 0 14px; }

        /* Penerima & pembuka */
        .to { margin-bottom: 10px; }
        .to table { border-collapse: collapse; }
        .to td { vertical-align: top; padding: 0; }
        p.text { text-align: justify; margin-bottom: 8px; }

        /* Bagian berhuruf (A, B, C, D) */
        .sec { margin-top: 10px; page-break-inside: avoid; }
        .sec-head { font-weight: bold; margin-bottom: 3px; }
        .sec-head table { border-collapse: collapse; }
        .sec-head td { padding: 0; vertical-align: top; }
        .sec-head td.no { width: 18px; }
        .kv { width: 100%; border-collapse: collapse; margin-left: 18px; }
        .kv td { vertical-align: top; padding: 1.5px 0; }
        .kv .k { width: 34%; }
        .kv .s { width: 3%; }
        .kv .v { width: 63%; }
        .sec-note { margin: 0 0 4px 18px; font-size: 10pt; }

        /* Tabel komponen upah: bergaris penuh, kepala abu-abu, nominal rata kanan, total tebal */
        .pay { width: 92%; margin-left: 18px; border-collapse: collapse; border: 1px solid #000; font-size: 10pt; }
        .pay th, .pay td { padding: 3.5px 7px; vertical-align: top; border: 1px solid #999; text-align: left; }
        .pay thead th { background: #e9e9e9; border-bottom: 1px solid #000; font-weight: bold; }
        .pay .no { width: 26px; text-align: center; }
        .pay .amt { width: 26%; text-align: right; white-space: nowrap; }
        .pay .unit { width: 22%; white-space: nowrap; }
        .pay tr.aside td { color: #444; }
        .pay tr.total td { border-top: 1.5px solid #000; font-weight: bold; background: #f4f4f4; }
        .pay-note { margin: 3px 0 0 18px; font-size: 8.5pt; font-style: italic; color: #444; }

        ul.items { margin: 0 0 0 36px; padding: 0; }
        ul.items li { margin-bottom: 2px; }


        /* Blok tanda tangan rata kiri: "Denpasar, tanggal" + perusahaan, ruang tanda tangan, nama tebal */
        .appr { width: 100%; border-collapse: collapse; margin-top: 18px; page-break-inside: avoid; table-layout: fixed; }
        .appr td { width: 50%; vertical-align: top; text-align: left; padding: 0 8px 0 0; }
        .appr .head { line-height: 1.4; }
        .appr .space { height: 62px; padding-top: 4px; }
        .appr .space img { max-height: 56px; max-width: 170px; }
        .appr .name { font-weight: bold; }
        .appr .wait { font-size: 8.5pt; color: #777; font-style: italic; }
    </style>
</head>

<body>
    @if ($logo)<div class="wm-logo"><img src="{{ $logo }}" alt=""></div>@endif
    @if ($isDraft)<div class="wm-draft">DRAFT</div>@endif

    <div class="foot">
        <table><tr>
            <td>{{ $company?->name }}. Rahasia, hanya untuk penerima.</td>
            <td class="r">Nomor {{ $l->letter_number }}{{ $isDraft ? '. Belum terbit.' : '' }}</td>
        </tr></table>
    </div>

    {{-- Kop surat --}}
    <div class="kop">
        <table><tr>
            <td class="kop-logo">@if ($logo)<img src="{{ $logo }}" alt="Logo">@endif</td>
            <td class="kop-text">
                <div class="kop-company">{{ $company?->name }}</div>
                @if ($company?->header)<div class="kop-sub">{{ $company->header }}</div>@endif
                <div class="kop-address">
                    {{ $company?->address }}
                    @if ($company?->website || $company?->email)
                        <br>{{ collect([$company->website ? 'Website: ' . $company->website : null, $company->email ? 'Email: ' . $company->email : null])->filter()->implode(', ') }}
                    @endif
                </div>
            </td>
            <td class="kop-spacer"></td>
        </tr></table>
    </div>

    <div class="title"><span>Surat Penawaran Kerja</span></div>
    <div class="title-en">Offering Letter</div>
    <div class="number">Nomor: {{ $l->letter_number }}</div>

    <div class="to">
        <table><tr><td>
            {{-- {{ $tgl($issuedOn) }}<br><br> --}}
            Kepada Yth.<br>
            <strong>Sdr/i. {{ $l->candidate_name }}</strong><br>
            {{ $l->candidate_address ?: 'Di tempat' }}
        </td></tr></table>
    </div>

    <p class="text">Dengan hormat,</p>
    <p class="text">
        Mengacu pada rangkaian hasil proses seleksi, dengan ini kami Manajemen {{ $company?->name }} memberikan
        Surat Penawaran Kerja (Offering Letter) sebagai berikut:
    </p>

    {{-- A. Penempatan --}}
    <div class="sec">
        <div class="sec-head"><table><tr><td class="no">A.</td><td>Penempatan</td></tr></table></div>
        <table class="kv">
            <tr><td class="k">Departemen</td><td class="s">:</td><td class="v">{{ $list($departments) }}</td></tr>
            <tr><td class="k">Posisi</td><td class="s">:</td><td class="v">{{ $list($positions) }}</td></tr>
            <tr><td class="k">Grade jabatan</td><td class="s">:</td><td class="v">{{ $l->grading?->grading_name ?? '-' }}</td></tr>
            <tr><td class="k">Lokasi kerja</td><td class="s">:</td><td class="v">{{ $list($stores) }}</td></tr>
            {{-- <tr><td class="k">Atasan langsung</td><td class="s">:</td><td class="v">Manager / Asst. Manager</td></tr> --}}
            <tr><td class="k">Point of hire</td><td class="s">:</td><td class="v">{{ $l->point_of_hire }}</td></tr>
            <tr><td class="k">Status pekerja</td><td class="s">:</td><td class="v">{{ $isDW ? 'Daily Worker (DW)' : 'On Job Training selama 3 (tiga) bulan' }}</td></tr>
            <tr><td class="k">Mulai bekerja</td><td class="s">:</td><td class="v"><strong>{{ $tgl($l->join_date) }}</strong></td></tr>
        </table>
    </div>

    {{-- B. Upah --}}
    <div class="sec">
        <div class="sec-head"><table><tr><td class="no">B.</td><td>Komponen upah</td></tr></table></div>
        <p class="sec-note">Komponen pengupahan <strong>gross</strong>, sebelum dipotong iuran kepesertaan BPJS Kesehatan dan BPJS Ketenagakerjaan sebagai berikut:</p>
        <table class="pay">
            <thead><tr><th class="no">No.</th><th>Komponen</th><th class="amt">Nominal</th><th class="unit">Keterangan</th></tr></thead>
            <tbody>
                @foreach ($wageRows as $i => $w)
                    <tr class="{{ $w['counted'] ? '' : 'aside' }}">
                        <td class="no">{{ $i + 1 }}.</td>
                        <td>{{ $w['name'] }}</td>
                        <td class="amt">{{ (float) $w['amount'] > 0 ? $rp($w['amount']) : '-' }}</td>
                        <td class="unit">{{ (float) $w['amount'] > 0 ? $w['unit_label'] : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tr class="total">
                <td></td>
                <td>{{ $isDW ? 'Total upah per hari' : 'Total gaji per bulan' }}</td>
                <td class="amt">{{ $rp($wageTotal) }}</td>
                <td class="unit">{{ $isDW ? 'x hari kerja' : 'per bulan' }}</td>
            </tr>
        </table>
        @if ($wageAside)
            <p class="pay-note">Komponen {{ $isDW ? 'selain per hari' : 'selain per bulan' }} dibayar sesuai realisasi dan tidak termasuk total.</p>
        @endif
    </div>

    {{-- C. Ketentuan kerja --}}
    <div class="sec">
        <div class="sec-head"><table><tr><td class="no">C.</td><td>Ketentuan kerja</td></tr></table></div>
        <table class="kv">
            <tr><td class="k">Pola kerja</td><td class="s">:</td><td class="v">6 hari kerja, 1 hari libur{{ $isDW ? '; jadwal libur diatur di area kerja masing-masing' : ' (Minggu, kondisional)' }}.</td></tr>
            @unless ($isDW)
                <tr><td class="k"></td><td class="s"></td><td class="v">Karyawan wajib bersedia bekerja dan ataupun menyelesaikan bagian dari tugas dan tanggung jawabnya pada hari Sabtu/libur apabila diperlukan diatur di area kerja masing-masing.</td></tr>
            @endunless
            <tr><td class="k">Jam kerja</td><td class="s">:</td><td class="v">Mengikuti jadwal kerja/shift yang ditentukan di area kerja masing-masing.</td></tr>
            <tr><td class="k">Pakaian kerja</td><td class="s">:</td><td class="v">Seragam kerja yang disediakan dan sepatu kerja.</td></tr>
        </table>
    </div>

    {{-- D. Fasilitas --}}
    <div class="sec">
        <div class="sec-head"><table><tr><td class="no">D.</td><td>Fasilitas lain</td></tr></table></div>
        <ul class="items">
            @if ($isDW)
                <li>BPJS Ketenagakerjaan dan BPJS Kesehatan sesuai ketentuan Perusahaan.</li>
                <li>THR sesuai ketentuan Perusahaan.</li>
            @else
                <li>BPJS Ketenagakerjaan dan BPJS Kesehatan diberikan setelah masa On Job Training selesai.</li>
                <li>THR (sesuai gaji pokok) diberikan sesuai masa kerja; waktu pemberiannya mengikuti ketentuan Perusahaan.</li>
            @endif
        </ul>
    </div>

    <p class="text" style="margin-top: 12px;">
        Demikian Surat Penawaran Kerja ini dibuat sebagai dasar kesepakatan bersama dan akan mempunyai kekuatan hukum yang sama
        bagi Para Pihak pada hari, tanggal, dan tahun yang telah disepakati dan saling berkewajiban melanjutkan dalam Perjanjian Kerja yang merupakan bagian yang tidak terpisahkan.
    </p>

    {{-- Tanda tangan: tiap approver "Denpasar, tanggal disetujui" + perusahaan, lalu kandidat --}}
    @foreach ($signers as $row)
        <table class="appr"><tr>
            @foreach ($row as $sg)
                <td>
                    @if ($sg['kind'] === 'approver')
                        <div class="head">Denpasar, {{ $sg['approved'] ? $tgl($sg['acted_at']) : '...........................' }}<br>{{ $companyTitle }}</div>
                        <div class="space">@if ($sg['approved'] && $sg['signature'])<img src="{{ $sg['signature'] }}" alt="Tanda tangan">@endif</div>
                        <div class="name">{{ $sg['name'] }}</div>
                        @unless ($sg['approved'])<div class="wait">Belum disetujui</div>@endunless
                    @else
                        <div class="head">Diterima dan Disetujui Oleh<br>&nbsp;</div>
                        <div class="space"></div>
                        <div class="name">{{ $sg['name'] }}</div>
                    @endif
                </td>
            @endforeach
            @if ($row->count() < 2)<td></td>@endif
        </tr></table>
    @endforeach
</body>
</html>
