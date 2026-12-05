<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>{{ $kpi->document_number }}</title>
    @php
        $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $tz = config('app.timezone');
        $tgl = function ($d) use ($bulan, $tz) {
            if (!$d) return '-';
            $d = \Carbon\Carbon::parse($d)->timezone($tz);
            return $d->day . ' ' . $bulan[$d->month] . ' ' . $d->year;
        };
        $fmt = fn($v) => \App\Services\KpiService::fmt($v);
        $emp = $kpi->employee;
        $signers = collect([['role' => 'Karyawan', 'name' => $emp?->employee_name, 'title' => $kpi->position_name, 'img' => $employeeSignature, 'at' => $kpi->submitted_at]])
            ->concat($steps->map(fn($s) => ['role' => 'Disetujui ' . $s->stage_label, 'name' => $s->employee?->employee_name, 'title' => $s->position_name, 'img' => $s->signatureData, 'at' => $s->acted_at]));
    @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        @page { margin: 12mm 12mm 18mm 12mm; }
        html { margin: 12mm 12mm 18mm 12mm; }
        body { font-family: 'Times New Roman', Times, serif; font-size: 10pt; color: #000; }
        .footer { position: fixed; bottom: -12mm; left: 0; right: 0; text-align: center; font-size: 7.5pt; color: #555; border-top: 1px solid #ccc; padding-top: 4px; }
        .kop { width: 100%; border-bottom: 3px double #000; padding-bottom: 6px; margin-bottom: 10px; }
        .kop table { width: 100%; border-collapse: collapse; }
        .kop-logo { width: 70px; text-align: center; vertical-align: middle; }
        .kop-logo img { max-height: 70px; max-width: 100px; }
        .kop-text { text-align: center; vertical-align: middle; }
        .kop-company { font-size: 14pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        .kop-address { font-size: 8pt; margin-top: 2px; line-height: 1.35; }
        .title { text-align: center; margin: 8px 0 2px; font-size: 13pt; font-weight: bold; text-decoration: underline; letter-spacing: 1px; }
        .number { text-align: center; margin-bottom: 10px; font-size: 9.5pt; }
        .meta { width: 100%; border-collapse: collapse; font-size: 9.5pt; margin-bottom: 8px; }
        .meta td { padding: 1px 0; vertical-align: top; }
        .meta td.k { width: 110px; }
        .meta td.s { width: 10px; }
        table.items { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
        table.items th, table.items td { border: 1px solid #333; padding: 3px 4px; vertical-align: top; }
        table.items th { background: #e8e8e8; text-align: center; font-weight: bold; }
        table.items td.n { text-align: right; white-space: nowrap; }
        table.items td.c { text-align: center; }
        table.items tfoot td { font-weight: bold; background: #f3f3f3; }
        .dir { font-size: 7.5pt; color: #444; }
        .scales { font-size: 8pt; margin-top: 4px; color: #333; }
        .note { font-size: 9pt; margin-top: 8px; }
        .note strong { display: block; }
        .signs { width: 100%; border-collapse: collapse; margin-top: 14px; font-size: 9pt; page-break-inside: avoid; }
        .signs td { width: 33%; padding: 4px; text-align: center; vertical-align: top; }
        .sign-img { height: 55px; }
        .sign-img img { height: 55px; width: auto; }
        .sign-date { font-size: 8pt; color: #444; }
    </style>
</head>
<body>
    <div class="footer">Dokumen ini diterbitkan secara elektronik oleh {{ $company?->name }} &nbsp;|&nbsp; Nomor: {{ $kpi->document_number }} &nbsp;|&nbsp; Disetujui lengkap: {{ $tgl($kpi->completed_at) }}</div>

    <div class="kop">
        <table>
            <tr>
                <td class="kop-logo">@if ($logo)<img src="{{ $logo }}" alt="Logo">@endif</td>
                <td class="kop-text">
                    <div class="kop-company">{{ $company?->name }}</div>
                    <div class="kop-address">{{ $company?->address }}</div>
                    @if ($company?->email)<div class="kop-address">Email : {{ $company->email }} Website : {{ $company->website }}</div>@endif
                </td>
                <td style="width:70px;"></td>
            </tr>
        </table>
    </div>

    <div class="title">KEY PERFORMANCE INDICATOR</div>
    <div class="number">Nomor: {{ $kpi->document_number }}{{ $kpi->revision_number ? ' (revisi ' . $kpi->revision_label . ')' : '' }}</div>

    <table class="meta">
        <tr><td class="k">Nama</td><td class="s">:</td><td>{{ $emp?->employee_name }}</td><td class="k">Periode</td><td class="s">:</td><td>{{ $kpi->period?->name }}</td></tr>
        <tr><td class="k">NIP</td><td class="s">:</td><td>{{ $emp?->employee_pengenal ?: '-' }}</td><td class="k">Tanggal periode</td><td class="s">:</td><td>{{ $tgl($kpi->period?->start_date) }} s/d {{ $tgl($kpi->period?->end_date) }}</td></tr>
        <tr><td class="k">Position</td><td class="s">:</td><td>{{ $kpi->position_name ?: '-' }}</td><td class="k">Nilai akhir</td><td class="s">:</td><td><strong>{{ number_format((float) $kpi->total_score, 2, ',', '.') }} ({{ $kpi->grade }})</strong></td></tr>
    </table>

    <table class="items">
        <thead>
            <tr><th style="width:22px">No</th><th>Indikator</th><th style="width:45px">Bobot</th><th style="width:80px">Target</th><th style="width:80px">Realisasi</th><th style="width:55px">Capaian</th><th style="width:35px">Skor</th><th style="width:50px">Skor x bobot</th></tr>
        </thead>
        <tbody>
            @foreach ($kpi->items as $i => $item)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>
                        <strong>{{ $item->name }}</strong>
                        @if ($item->description)<br>{{ $item->description }}@endif
                        <br><span class="dir">{{ \App\Models\KpiTemplateItem::DIRECTIONS[$item->direction] }}</span>
                        @if ($item->note)<br><em>Ket: {{ $item->note }}</em>@endif
                    </td>
                    <td class="n">{{ $fmt($item->weight) }}%</td>
                    <td class="n">{{ $fmt($item->target) }} {{ $item->unit }}</td>
                    <td class="n">{{ $fmt($item->actual) }} {{ $item->unit }}</td>
                    <td class="n">{{ $item->achievement !== null ? $fmt($item->achievement) . '%' : '-' }}</td>
                    <td class="c">{{ $item->score ?? '-' }}</td>
                    <td class="n">{{ $item->score !== null ? $fmt(round($item->score * $item->weight / 100, 2)) : '-' }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td></td><td>Total</td><td class="n">{{ $fmt($kpi->items->sum('weight')) }}%</td>
                <td colspan="4" class="n">Nilai akhir</td>
                <td class="n">{{ number_format((float) $kpi->total_score, 2, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>
    <div class="scales">
        Skala (capaian dibatasi maks {{ $kpi->period?->achievement_cap }}%):
        {{ $scales->map(fn($s) => 'min. ' . $fmt($s->min_achievement) . '% = ' . $s->score . ' ' . $s->label)->implode('; ') }}
    </div>

    @if ($kpi->employee_note)
        <div class="note"><strong>Catatan karyawan:</strong>{{ $kpi->employee_note }}</div>
    @endif
    @foreach ($steps->filter(fn($s) => $s->note) as $s)
        <div class="note"><strong>Catatan {{ $s->stage_label }} ({{ $s->employee?->employee_name }}):</strong>{{ $s->note }}</div>
    @endforeach

    <table class="signs">
        <tr>
            @foreach ($signers as $p)
                <td>
                    <div>{{ $p['role'] }}</div>
                    <div class="sign-img">@if ($p['img'])<img src="{{ $p['img'] }}" alt="Tanda tangan">@endif</div>
                    <strong>{{ $p['name'] }}</strong><br>
                    @if ($p['title']){{ $p['title'] }}<br>@endif
                    <span class="sign-date">{{ $tgl($p['at']) }}</span>
                </td>
            @endforeach
        </tr>
    </table>
</body>
</html>
