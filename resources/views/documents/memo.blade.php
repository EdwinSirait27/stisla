<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>{{ $memo->document_number }}</title>
    @php
        $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $tz = config('app.timezone');
        $tgl = function ($d) use ($bulan, $tz) {
            if (!$d) return '-';
            $d = \Carbon\Carbon::parse($d)->timezone($tz);
            return $d->day . ' ' . $bulan[$d->month] . ' ' . $d->year;
        };
        $jam = fn($d) => $d ? \Carbon\Carbon::parse($d)->timezone($tz)->format('H:i') : '';
        $submitter = $memo->employee;
        $person = fn($r) => $r->employee?->employee_name . (($titles[$r->employee_id] ?? null) ? ', ' . $titles[$r->employee_id] : '');
        $n = 0;
        $signers = collect([['role' => 'Dibuat oleh', 'name' => $submitter?->employee_name, 'title' => $titles[$memo->employee_id] ?? null, 'img' => $submitterSignature, 'at' => $memo->submitted_at]])
            ->concat($steps->map(function ($s) use (&$n, $titles) {
                return ['role' => 'Disetujui (' . (++$n) . ')', 'name' => $s->employee?->employee_name, 'title' => $titles[$s->employee_id] ?? null, 'img' => $s->signatureData, 'at' => $s->acted_at];
            }));
    @endphp
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        @page { margin: 12mm 15mm 20mm 15mm; }
        html { margin: 12mm 15mm 20mm 15mm; }
        body { font-family: 'Times New Roman', Times, serif; font-size: 11pt; color: #000; }
        .watermark { position: fixed; top: 70mm; left: 0; right: 0; text-align: center; opacity: 0.07; }
        .watermark img { max-height: 350px; max-width: 380px; }
        .footer { position: fixed; bottom: -14mm; left: 0; right: 0; text-align: center; font-size: 8pt; color: #555; border-top: 1px solid #ccc; padding-top: 5px; }
        .kop { width: 100%; border-bottom: 3px double #000; padding-bottom: 8px; margin-bottom: 12px; }
        .kop table { width: 100%; border-collapse: collapse; }
        .kop-logo { width: 75px; text-align: center; vertical-align: middle; }
        .kop-logo img { max-height: 80px; max-width: 110px; }
        .kop-text { text-align: center; vertical-align: middle; padding: 0 8px; }
        .kop-company { font-size: 15pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; }
        .kop-address { font-size: 8.5pt; color: #222; margin-top: 3px; line-height: 1.4; }
        .title { text-align: center; margin: 12px 0 2px; font-size: 14pt; font-weight: bold; text-decoration: underline; letter-spacing: 1px; }
        .number { text-align: center; margin-bottom: 14px; font-size: 10.5pt; }
        .meta { width: 100%; border-collapse: collapse; font-size: 10.5pt; }
        .meta td { padding: 2px 0; vertical-align: top; }
        .meta td.k { width: 90px; }
        .meta td.s { width: 12px; }
        .rule { border-top: 1px solid #000; margin: 8px 0 12px; }
        .body { font-size: 11pt; line-height: 1.55; margin-bottom: 14px; }
        .body p { margin: 0 0 8px; }
        .body ul, .body ol { margin: 0 0 8px; padding-left: 20px; }
        .body h3, .body h4 { margin: 10px 0 4px; font-size: 11pt; }
        .body blockquote { margin: 0 0 8px; padding-left: 10px; border-left: 2px solid #999; }
        .body table { width: 100%; margin: 0 0 8px; border-collapse: collapse; font-size: 10pt; }
        .body th, .body td { border: 1px solid #555; padding: 3px 5px; vertical-align: top; text-align: left; }
        .body a { color: #000; }
        .signs { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 10pt; page-break-inside: avoid; }
        .signs td { width: 33%; padding: 6px 4px 14px; text-align: center; vertical-align: top; }
        .sign-role { font-size: 9.5pt; margin-bottom: 4px; }
        .sign-img { height: 60px; }
        .sign-img img { height: 60px; width: auto; }
        .sign-date { font-size: 8.5pt; color: #444; }
        .cc { font-size: 10pt; margin-top: 8px; }
        .cc ol { margin: 2px 0 0 18px; }
    </style>
</head>
<body>
    @if ($logo)<div class="watermark"><img src="{{ $logo }}" alt=""></div>@endif
    <div class="footer">
        Dokumen ini diterbitkan secara elektronik oleh {{ $company?->name }} &nbsp;|&nbsp; Nomor: {{ $memo->document_number }} &nbsp;|&nbsp; Disetujui lengkap: {{ $tgl($memo->completed_at) }}
    </div>

    <div class="kop">
        <table>
            <tr>
                <td class="kop-logo">@if ($logo)<img src="{{ $logo }}" alt="Logo">@endif</td>
                <td class="kop-text">
                    <div class="kop-company">{{ $company?->name }}</div>
                    <div class="kop-address">{{ $company?->address }}</div>
                    @if ($company?->email)<div class="kop-address">Email : {{ $company->email }} Website : {{ $company->website }}</div>@endif
                </td>
                <td style="width:75px;"></td>
            </tr>
        </table>
    </div>

    <div class="title">{{ strtoupper($memo->type_label) }}</div>
    <div class="number">Nomor: {{ $memo->document_number }}</div>

    <table class="meta">
        <tr><td class="k">Kepada</td><td class="s">:</td><td>{{ $memo->type === 'external' ? $memo->to_text : ($to->map($person)->implode('; ') ?: '-') }}</td></tr>
        <tr><td class="k">Dari</td><td class="s">:</td><td>{{ $submitter?->employee_name }}@if ($titles[$memo->employee_id] ?? null), {{ $titles[$memo->employee_id] }}@endif</td></tr>
        <tr><td class="k">Tanggal</td><td class="s">:</td><td>{{ $tgl($memo->completed_at ?? $memo->submitted_at) }}</td></tr>
        <tr><td class="k">Perihal</td><td class="s">:</td><td><strong>{{ $memo->subject }}</strong></td></tr>
    </table>
    <div class="rule"></div>

    {{-- Isi dari TinyMCE, sudah dibersihkan (App\Support\RichText) --}}
    <div class="body">{!! $memo->bodyHtml() !!}</div>

    <p style="font-size:10.5pt">{{ $company?->city ?? 'Denpasar' }}, {{ $tgl($memo->completed_at ?? $memo->submitted_at) }}</p>

    <table class="signs">
        @foreach ($signers->chunk(3) as $row)
            <tr>
                @foreach ($row as $p)
                    <td>
                        <div class="sign-role">{{ $p['role'] }}</div>
                        <div class="sign-img">@if ($p['img'])<img src="{{ $p['img'] }}" alt="Tanda tangan">@endif</div>
                        <strong>{{ $p['name'] }}</strong><br>
                        @if ($p['title'])<span>{{ $p['title'] }}</span><br>@endif
                        @if ($p['img'])<span class="sign-date">{{ $tgl($p['at']) }} {{ $jam($p['at']) }}</span>@endif
                    </td>
                @endforeach
                @for ($i = $row->count(); $i < 3; $i++)<td></td>@endfor
            </tr>
        @endforeach
    </table>

    @if ($cc->isNotEmpty())
        <div class="cc">
            Tembusan:
            <ol>@foreach ($cc as $r)<li>{{ $person($r) }}</li>@endforeach</ol>
        </div>
    @endif
</body>
</html>
