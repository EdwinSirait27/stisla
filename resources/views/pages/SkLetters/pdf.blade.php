<!DOCTYPE html>
<html lang="id">
{{--
    PDF Surat Keputusan (DomPDF). Satu salinan per karyawan (gaji bersifat pribadi), masing-masing mulai di halaman baru.
    Susunan baku SK: kop, judul + nomor + "tentang", Menimbang (a, b, c), Mengingat (1, 2, 3), MEMUTUSKAN,
    Menetapkan, KESATU (karyawan + tabel perubahan sebelumnya → menjadi + masa berlaku), KEDUA dst. (isi keputusan),
    ditetapkan di / pada tanggal, lalu tanda tangan pengaju dan approver berurutan.
    Variabel: $skLetter, $signers, $names (positions, departments, stores, gradings, groups), $previousPay, $logo
--}}
@php
    $sk = $skLetter;
    $type = $sk->sktype;
    $company = $sk->company;
    $tgl = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('j F Y') : '-';
    $rp = fn($v) => $v === null ? '-' : 'Rp' . number_format((float) $v, 0, ',', '.');
    $isDraft = !$sk->isFinal();
    $isTermination = $type?->categories === 'Termination';
    $ordinals = ['KESATU', 'KEDUA', 'KETIGA', 'KEEMPAT', 'KELIMA', 'KEENAM', 'KETUJUH', 'KEDELAPAN', 'KESEMBILAN', 'KESEPULUH',
                 'KESEBELAS', 'KEDUA BELAS', 'KETIGA BELAS', 'KEEMPAT BELAS', 'KELIMA BELAS'];
    $ordinal = fn($i) => $ordinals[$i] ?? 'KE-' . ($i + 1);
    $letters = range('a', 'z');
    // Isi SK dari TinyMCE: HTML yang sudah dibersihkan (App\Support\RichText); isi lama berupa teks biasa jadi paragraf
    $rich = fn($v) => \App\Support\RichText::toHtml($v);
    $menetapkan = \App\Support\RichText::plain($sk->menetapkan_text) !== '' ? $rich($sk->menetapkan_text) : '';
    $name = fn($map, $id) => $id ? ($names[$map][$id] ?? '-') : '-';
    // Salinan per karyawan; SK tanpa karyawan tetap dicetak satu kali
    $copies = $sk->employees->isNotEmpty() ? $sk->employees->sortBy('employee_name')->values() : collect([null]);
    // Sampai 4 penanda tangan dalam satu baris; lebih dari itu 3 per baris
    $signCols = $signers->count() <= 4 ? max(1, $signers->count()) : 3;
    $signerRows = $signers->chunk($signCols);
    $decidedOn = $sk->isFinal() ? $tgl($sk->completed_at) : '...........................';
@endphp

<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>SK {{ $sk->sk_number }}</title>
    <style>
        /* Hallmark · shape: print decree (DomPDF) · genre: editorial · theme: letterhead, shared with the offering letter PDF
         * paper: #ffffff · ink: #111111 · rule: #000000 / #999999 · display: Times New Roman · body: Times New Roman
         * signature: each employee's copy reads like a real decree: considerations, the decision, and one ruled table of what changes from what to what, closed by every signer in order
         * states: draft (watermark + blank date), approved, signer pending, no signature image, no logo, no employees, termination
         * Hallmark · pre-emit critique: P4 H4 E4 S4 R4 V4 · weakest: H, the old PDF paged by estimated heights and listed only pay; answered by natural flow, KESATU/KEDUA ordinals and a before/after table */
        /* DomPDF: margin halaman dibaca dari html; kop diulang di setiap halaman lewat position: fixed di area margin atas */
        @page { margin: 44mm 18mm 20mm 18mm; }
        html { margin: 44mm 18mm 20mm 18mm; }
        body, div, p, ul, li, table, td, th { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Times New Roman', Times, serif; font-size: 11pt; line-height: 1.45; color: #111; }

        .wm-draft { position: fixed; top: 38%; left: 0; right: 0; text-align: center; z-index: -1;
            font-size: 100pt; font-weight: bold; color: #c00; opacity: 0.08; transform: rotate(-30deg); }

        .kop { position: fixed; top: -34mm; left: 0; right: 0; height: 27mm; border-bottom: 3px double #000; padding-bottom: 6px; }
        .kop table { width: 100%; border-collapse: collapse; }
        .kop-logo { width: 90px; vertical-align: middle; text-align: center; }
        .kop-logo img { max-height: 68px; max-width: 90px; }
        .kop-text { vertical-align: middle; text-align: center; padding: 0 8px; }
        .kop-company { font-size: 15pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        .kop-sub { font-size: 10pt; font-weight: bold; margin-top: 1px; }
        .kop-address { font-size: 8.5pt; margin-top: 3px; line-height: 1.35; }
        .kop-spacer { width: 90px; }

        .foot { position: fixed; bottom: -12mm; left: 0; right: 0; border-top: 1px solid #999; padding-top: 3px; font-size: 7.5pt; color: #555; }
        .foot table { width: 100%; border-collapse: collapse; }
        .foot .r { text-align: right; }
        .pagenum:before { content: counter(page); }

        .copy-next { page-break-before: always; }

        .title { text-align: center; }
        .title .t1 { font-size: 13pt; font-weight: bold; text-transform: uppercase; text-decoration: underline; }
        .title .t2 { font-size: 10.5pt; margin-top: 1px; }
        .title .t3 { font-size: 10.5pt; margin-top: 6px; }
        .title .t4 { font-size: 11pt; font-weight: bold; text-transform: uppercase; margin-top: 1px; }
        .for { text-align: center; font-size: 9.5pt; color: #444; margin-top: 4px; }

        /* Bagian label kiri ("Menimbang", "KESATU") dengan isi di kanan */
        .part { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .part > tbody > tr > td { vertical-align: top; padding: 0; }
        .part .lbl { width: 92px; font-weight: bold; }
        .part .sep { width: 12px; }
        .items { width: 100%; border-collapse: collapse; }
        .items td { vertical-align: top; padding: 0 0 3px 0; text-align: justify; }
        .items td.n { width: 20px; text-align: left; }

        /* Isi berformat dari editor (paragraf, daftar, tebal/miring) di dalam sel */
        .rich p { margin: 0 0 3px; }
        .rich p:last-child, .rich ul:last-child, .rich ol:last-child { margin-bottom: 0; }
        .rich ul, .rich ol { margin: 0 0 3px 0; padding-left: 16px; }
        .rich li { margin: 0 0 1px; }
        .rich a { color: #111; text-decoration: underline; }

        .decide { text-align: center; font-weight: bold; letter-spacing: 3px; margin: 14px 0 2px; }

        /* Identitas karyawan + tabel perubahan */
        .kv { width: 100%; border-collapse: collapse; margin: 2px 0 6px; }
        .kv td { vertical-align: top; padding: 1px 0; }
        .kv .k { width: 30%; }
        .kv .s { width: 3%; }
        .chg { width: 100%; border-collapse: collapse; border: 1px solid #000; font-size: 10pt; margin: 2px 0 6px; page-break-inside: avoid; }
        .chg th, .chg td { padding: 3.5px 7px; vertical-align: top; border: 1px solid #999; text-align: left; }
        .chg thead th { background: #e9e9e9; border-bottom: 1px solid #000; font-weight: bold; }
        .chg .u { width: 38%; }
        .chg .to { font-weight: bold; }
        .chg .amt { text-align: right; white-space: nowrap; }
        .chg tr.group td { background: #f4f4f4; font-weight: bold; font-size: 9.5pt; }
        .muted { color: #555; font-size: 10pt; }

        .closing { page-break-inside: avoid; }
        .placed { width: 100%; border-collapse: collapse; margin-top: 14px; }
        .placed td { padding: 0; vertical-align: top; }
        .placed .k { width: 92px; }
        .placed .s { width: 12px; }

        /* Tanda tangan: pengaju lalu approver berurutan, 3 kolom per baris */
        .sign { width: 100%; border-collapse: collapse; margin-top: 14px; page-break-inside: avoid; table-layout: fixed; }
        .sign td { vertical-align: top; text-align: center; padding: 0 5px; }
        .sign .role { font-size: 10pt; }
        .sign .jt { font-size: 10pt; font-weight: bold; min-height: 14px; }
        .sign .space { height: 60px; padding-top: 4px; }
        .sign .space img { max-height: 56px; max-width: 150px; }
        .sign .nm { font-weight: bold; text-decoration: underline; }
        .sign .at { font-size: 8.5pt; color: #444; }
        .sign .wait { font-size: 8.5pt; color: #777; font-style: italic; }
    </style>
</head>

<body>
    @if ($isDraft)<div class="wm-draft">DRAFT</div>@endif

    <div class="kop">
        <table><tr>
            <td class="kop-logo">@if ($logo)<img src="{{ $logo }}" alt="Logo">@endif</td>
            <td class="kop-text">
                <div class="kop-company">{{ $company?->name }}</div>
                @if ($company?->header)<div class="kop-sub">{{ $company->header }}</div>@endif
                <div class="kop-address">
                    {{ $company?->address }}
                    @if ($company?->phone || $company?->website || $company?->email)
                        <br>{{ collect([$company->phone ? 'Telp: ' . $company->phone : null, $company->website ? 'Website: ' . $company->website : null, $company->email ? 'Email: ' . $company->email : null])->filter()->implode(', ') }}
                    @endif
                </div>
            </td>
            <td class="kop-spacer"></td>
        </tr></table>
    </div>

    <div class="foot">
        <table><tr>
            <td>SK {{ $sk->sk_number }}. Rahasia, hanya untuk karyawan yang bersangkutan.{{ $isDraft ? ' Belum sah.' : '' }}</td>
            <td class="r">Halaman <span class="pagenum"></span></td>
        </tr></table>
    </div>

    @foreach ($copies as $copyIndex => $employee)
        @php
            $p = $employee?->pivot;
            $prevPay = $employee ? ($previousPay[$employee->id] ?? null) : null;
            // Baris perubahan: hanya yang diisi di SK
            $changes = [];
            if ($p) {
                foreach ([
                    ['Jabatan', 'positions', 'position_id', 'new_position_id'],
                    ['Departemen', 'departments', 'department_id', 'new_department_id'],
                    ['Lokasi kerja', 'stores', 'previous_store_id', 'new_store_id'],
                    ['Grade', 'gradings', 'grading_id', 'new_grading_id'],
                    ['Group', 'groups', 'group_id', 'new_group_id'],
                ] as [$label, $map, $from, $to]) {
                    if ($p->{$to}) $changes[] = [$label, $name($map, $p->{$from}), $name($map, $p->{$to})];
                }
                if ($p->new_status_employee) $changes[] = ['Jenis karyawan', $p->previous_status_employee ?: '-', $p->new_status_employee];
                if ($isTermination) $changes[] = ['Status karyawan', 'Aktif', 'Berhenti mulai ' . $tgl($sk->effective_date)];
            }
            $pay = [];
            if ($p && $type?->affects_salary) {
                foreach ([['Gaji pokok (per bulan)', 'basic_salary', 'basic_salary'], ['Tunjangan jabatan (per bulan)', 'positional_allowance', 'position_allowance'], ['Upah harian (per hari)', 'daily_rate', 'daily_rate']] as [$label, $col, $prevCol]) {
                    if ($p->{$col} !== null) $pay[] = [$label, $prevPay ? $prevPay->{$prevCol} : null, $p->{$col}];
                }
            }
            $n = 0;
        @endphp
        <div class="{{ $copyIndex > 0 ? 'copy-next' : '' }}">
            <div class="title">
                <div class="t1">Surat Keputusan</div>
                <div class="t2">Nomor: {{ $sk->sk_number }}</div>
                <div class="t3">tentang</div>
                <div class="t4">{{ $sk->title ?: ($type?->sk_name ?? '-') }}</div>
            </div>
            @if ($employee && $copies->count() > 1)<div class="for">Salinan untuk {{ $employee->employee_name }}</div>@endif

            @if ($sk->menimbang->isNotEmpty())
                <table class="part"><tr><td class="lbl">Menimbang</td><td class="sep">:</td><td>
                    <table class="items">@foreach ($sk->menimbang as $i => $it)<tr><td class="n">{{ $letters[$i] ?? $i + 1 }}.</td><td class="rich">{!! $rich($it->content_menimbang) !!}</td></tr>@endforeach</table>
                </td></tr></table>
            @endif
            @if ($sk->mengingat->isNotEmpty())
                <table class="part"><tr><td class="lbl">Mengingat</td><td class="sep">:</td><td>
                    <table class="items">@foreach ($sk->mengingat as $i => $it)<tr><td class="n">{{ $i + 1 }}.</td><td class="rich">{!! $rich($it->content_mengingat) !!}</td></tr>@endforeach</table>
                </td></tr></table>
            @endif

            <div class="decide">MEMUTUSKAN</div>
            <table class="part" style="margin-top:4px"><tr><td class="lbl">Menetapkan</td><td class="sep">:</td><td class="rich">{!! $menetapkan !== '' ? $menetapkan : e(mb_strtoupper($sk->title ?: ($type?->sk_name ?? ''))) !!}</td></tr></table>

            @if ($employee)
                <table class="part"><tr><td class="lbl">{{ $ordinal($n++) }}</td><td class="sep">:</td><td>
                    {{ $isTermination ? 'Memberhentikan' : 'Menetapkan perubahan berikut untuk' }} karyawan:
                    <table class="kv">
                        <tr><td class="k">Nama</td><td class="s">:</td><td><strong>{{ $employee->employee_name }}</strong></td></tr>
                        <tr><td class="k">NIP</td><td class="s">:</td><td>{{ $employee->employee_pengenal ?: '-' }}</td></tr>
                        <tr><td class="k">Jabatan saat ini</td><td class="s">:</td><td>{{ $name('positions', $p->position_id) }}{{ $p->department_id ? ', ' . $name('departments', $p->department_id) : '' }}</td></tr>
                        <tr><td class="k">Lokasi kerja</td><td class="s">:</td><td>{{ $name('stores', $p->previous_store_id) }}</td></tr>
                        <tr><td class="k">Jenis karyawan</td><td class="s">:</td><td>{{ $p->previous_status_employee ?: '-' }}</td></tr>
                    </table>
                    @if ($changes || $pay)
                        <table class="chg">
                            <thead><tr><th class="u">Uraian</th><th>Sebelumnya</th><th>Menjadi</th></tr></thead>
                            <tbody>
                                @foreach ($changes as [$label, $from, $to])
                                    <tr><td class="u">{{ $label }}</td><td>{{ $from }}</td><td class="to">{{ $to }}</td></tr>
                                @endforeach
                                @if ($pay)
                                    <tr class="group"><td colspan="3">Upah, gross sebelum potongan BPJS</td></tr>
                                    @foreach ($pay as [$label, $from, $to])
                                        <tr><td class="u">{{ $label }}</td><td class="amt">{{ $rp($from) }}</td><td class="amt to">{{ $rp($to) }}</td></tr>
                                    @endforeach
                                @endif
                            </tbody>
                        </table>
                    @else
                        <p class="muted">Tidak ada perubahan data yang dicantumkan.</p>
                    @endif
                    <div>Berlaku mulai <strong>{{ $tgl($sk->effective_date) }}</strong>{{ $sk->inactive_date ? ' sampai dengan ' . $tgl($sk->inactive_date) : '' }}.</div>
                    @if ($p->notes)<div style="margin-top:3px">Keterangan: {{ $p->notes }}</div>@endif
                </td></tr></table>
            @endif

            @foreach ($sk->keputusan as $it)
                <table class="part"><tr><td class="lbl">{{ $ordinal($n++) }}</td><td class="sep">:</td><td class="rich" style="text-align:justify">{!! $rich($it->content_keputusan) !!}</td></tr></table>
            @endforeach

            {{-- Tempat/tanggal penetapan dan tanda tangan selalu satu blok (tidak terpisah halaman) --}}
            <div class="closing">
            <table class="placed">
                <tr><td class="k">Ditetapkan di</td><td class="s">:</td><td>{{ $sk->location ?: '-' }}</td></tr>
                <tr><td class="k">Pada tanggal</td><td class="s">:</td><td>{{ $decidedOn }}</td></tr>
            </table>

            @foreach ($signerRows as $row)
                <table class="sign"><tr>
                    @foreach ($row as $sg)
                        <td style="width: {{ round(100 / $signCols, 2) }}%">
                            <div class="role">{{ $sg['role'] }}</div>
                            <div class="jt">{{ $sg['title'] ?: ' ' }}</div>
                            <div class="space">@if ($sg['done'] && $sg['signature'])<img src="{{ $sg['signature'] }}" alt="Tanda tangan">@endif</div>
                            <div class="nm">{{ $sg['name'] }}</div>
                            @if ($sg['done'])<div class="at">{{ $tgl($sg['at']) }}</div>@else<div class="wait">Belum disetujui</div>@endif
                        </td>
                    @endforeach
                    @for ($i = $row->count(); $i < $signCols; $i++)<td style="width: {{ round(100 / $signCols, 2) }}%"></td>@endfor
                </tr></table>
            @endforeach
            </div>
        </div>
    @endforeach
</body>
</html>
