<!DOCTYPE html>
<html lang="id">
{{--
    PDF SOP (DomPDF) untuk isi editor / Word. Arsip saat terbit, atau salinan terkendali ($copyFor diisi:
    nama pengunduh & waktu tercetak di setiap halaman).
    Susunan: tabel identitas (perusahaan, nomor, revisi, tanggal berlaku, pemilik), judul, isi, lalu
    pengesahan (approver berurutan dengan tanda tangan). Variabel: $version, $sop, $steps, $copyFor
--}}
@php
    $tgl = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('j F Y') : '-';
    $cols = max(1, min(4, $steps->count()));
@endphp
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>{{ $sop->code }} {{ $version->revision_label }}</title>
    <style>
        /* Hallmark · shape: print document (DomPDF) · genre: editorial · theme: letterhead, shared with the SK PDF
         * paper: #ffffff · ink: #111111 · rule: #000000 / #999999 · body: DejaVu Sans · v2.0.0 */
        @page { margin: 16mm 16mm 20mm 16mm; }
        html { margin: 16mm 16mm 20mm 16mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5px; line-height: 1.5; color: #111111; }
        table.id { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.id td { border: 1px solid #000000; padding: 5px 7px; vertical-align: top; }
        table.id .brand { width: 34%; font-weight: bold; font-size: 12px; text-align: center; vertical-align: middle; }
        table.id .kind { text-align: center; font-weight: bold; font-size: 12px; vertical-align: middle; }
        table.id .k { width: 22%; color: #444444; }
        h1 { margin: 0 0 12px; font-size: 15px; text-align: center; }
        .rich p { margin: 0 0 6px; }
        .rich p:last-child { margin-bottom: 0; }
        .rich h3 { margin: 12px 0 4px; font-size: 12px; }
        .rich h4 { margin: 10px 0 4px; font-size: 11px; }
        .rich ul, .rich ol { margin: 0 0 6px; padding-left: 18px; }
        .rich table { width: 100%; border-collapse: collapse; margin: 0 0 8px; }
        .rich th, .rich td { border: 1px solid #999999; padding: 3px 5px; vertical-align: top; }
        .rich blockquote { margin: 0 0 6px; padding-left: 8px; border-left: 2px solid #999999; }
        .sign { width: 100%; border-collapse: collapse; margin-top: 18px; page-break-inside: avoid; }
        .sign td { border: 1px solid #999999; padding: 6px; text-align: center; vertical-align: top; }
        .sign .role { font-size: 9px; color: #444444; }
        .sign img { height: 48px; }
        .sign .gap { height: 48px; }
        .foot { position: fixed; bottom: -14mm; left: 0; right: 0; font-size: 8.5px; color: #444444; border-top: 1px solid #999999; padding-top: 3px; }
        .foot .r { float: right; }
        .copy { position: fixed; top: 110mm; left: 0; right: 0; text-align: center; font-size: 26px; font-weight: bold; color: #e6e6e6; transform: rotate(-30deg); }
    </style>
</head>
<body>
    @if ($copyFor)
        <div class="copy">SALINAN TERKENDALI<br><span style="font-size:13px">{{ $copyFor }}</span></div>
    @endif
    <div class="foot">
        <span class="r">{{ $copyFor ? 'Salinan terkendali untuk ' . $copyFor : 'Dokumen terkendali. Dilarang memperbanyak tanpa izin HR.' }}</span>
        {{ $sop->code }} {{ $version->revision_label }}, berlaku {{ $tgl($version->effective_date) }}
    </div>

    <table class="id">
        <tr>
            <td class="brand" rowspan="4">{{ $sop->company?->name ?? config('app.name') }}</td>
            <td class="kind" colspan="2">STANDARD OPERATING PROCEDURE</td>
        </tr>
        <tr><td class="k">Nomor</td><td>{{ $sop->code }}</td></tr>
        <tr><td class="k">Revisi</td><td>{{ $version->revision_label }}, berlaku {{ $tgl($version->effective_date) }}</td></tr>
        <tr><td class="k">Pemilik</td><td>{{ $sop->ownerDepartment?->department_name ?? '-' }}{{ $sop->owner ? ', ' . $sop->owner->employee_name : '' }}</td></tr>
    </table>

    <h1>{{ $sop->title }}</h1>

    <div class="rich">{!! $version->bodyHtml() !!}</div>

    @if ($version->change_summary && $version->revision_no > 0)
        <p style="margin-top:12px"><strong>Perubahan dari revisi sebelumnya:</strong><br>{!! nl2br(e($version->change_summary)) !!}</p>
    @endif

    @if ($steps->isNotEmpty())
        <table class="sign">
            @foreach ($steps->chunk($cols) as $row)
                <tr>
                    @foreach ($row as $s)
                        <td style="width:{{ floor(100 / $cols) }}%">
                            <div class="role">Disetujui, {{ $tgl($s->acted_at) }}</div>
                            @if ($s->signatureData)<img src="{{ $s->signatureData }}" alt="">@else<div class="gap"></div>@endif
                            <div><strong>{{ $s->employee?->employee_name }}</strong></div>
                        </td>
                    @endforeach
                    @for ($i = $row->count(); $i < $cols; $i++)<td></td>@endfor
                </tr>
            @endforeach
        </table>
    @endif
</body>
</html>
