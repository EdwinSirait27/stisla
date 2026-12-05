<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>{{ $appraisal->document_number }}</title>
    @php
        $fmt = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d F Y') : '-';
        $levelHeads = ['Melampaui Harapan', 'Sangat Bagus', 'Bagus', 'Perlu Perbaikan', 'Sangat Perlu Perbaikan'];
        // Bagian II/III/V ditulis per baris: jadikan poin
        $bullets = function (?string $text) {
            $lines = collect(preg_split('/\r\n|\r|\n/', (string) $text))->map(fn($l) => trim(preg_replace('/^[\-\*\x{2022}]\s*/u', '', $l)))->filter();
            return $lines->isEmpty() ? '<p>-</p>' : '<ul>' . $lines->map(fn($l) => '<li>' . e($l) . '</li>')->implode('') . '</ul>';
        };
        $employee = $appraisal->employee;
        $byStage = $steps->keyBy('stage');
        $signers = collect([['name' => $employee?->employee_name, 'title' => $appraisal->position_name, 'sig' => $employeeSignature]])
            ->merge(collect(['manager', 'hr', 'director'])->filter(fn($s) => $byStage->has($s))->map(fn($s) => [
                'name' => $byStage[$s]->employee?->employee_name, 'title' => $byStage[$s]->position_name, 'sig' => $byStage[$s]->signatureData,
            ]))->values();
        $prev = null;
    @endphp
    <style>
        @page { margin: 42mm 12mm 14mm 12mm; }
        body { font-family: 'Times New Roman', Times, serif; font-size: 9.5pt; color: #000; }
        .check { font-family: 'DejaVu Sans', sans-serif; }

        /* Kop diulang di setiap halaman */
        .header { position: fixed; top: -34mm; left: 0; right: 0; height: 28mm; }
        .header table { width: 100%; border-collapse: collapse; }
        .logo { width: 30mm; vertical-align: middle; }
        .logo img { max-height: 20mm; max-width: 30mm; }
        .company { vertical-align: middle; font-size: 11pt; line-height: 1.3; padding-left: 4mm; }
        .meta { width: 72mm; vertical-align: middle; }
        .meta table { border: 1px dashed #555; font-size: 9.5pt; }
        .meta td { padding: 1px 4px; border-bottom: 1px dashed #999; }
        .meta td.c { width: 6px; }
        .pagenum:after { content: counter(page); }

        h1 { margin: 0; text-align: center; font-size: 15pt; }
        .sub { margin: 0 0 10px; text-align: center; font-style: italic; font-size: 10pt; }
        .ident { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 10pt; }
        .ident td { padding: 1px 2px; vertical-align: top; }
        .ident td.c { width: 8px; }
        .part { margin: 10px 0 4px; font-weight: bold; font-size: 10.5pt; }

        .factors { width: 100%; border-collapse: collapse; }
        .factors th, .factors td { border: 1px solid #000; padding: 4px; vertical-align: middle; }
        .factors thead th { font-size: 8pt; text-align: center; }
        .factors tr { page-break-inside: avoid; }
        .cat td { background: #d9d9d9; text-align: center; font-weight: bold; font-style: italic; font-size: 8.5pt; padding: 1px; }
        .cat.spv td { background: #f4b183; }
        .spv-row td { color: #c55a11; }
        .num { width: 7mm; text-align: center; font-weight: bold; font-size: 12pt; }
        .fname { width: 40mm; font-style: italic; font-size: 8.5pt; }
        .fname b { display: block; }
        .lvl { width: 23mm; font-style: italic; font-size: 8pt; }
        .lvl.on { background: #e2efda; font-weight: bold; }
        .score { width: 15mm; text-align: center; font-weight: bold; font-size: 12pt; }
        .overall td { text-align: center; height: 14mm; }
        .overall .label { font-weight: bold; font-size: 9pt; }

        .box { width: 100%; border-collapse: collapse; border: 1px solid #000; }
        .box th { background: #f2f2f2; padding: 4px; font-size: 9.5pt; }
        .box td { padding: 6px 10px; vertical-align: top; font-size: 9.5pt; line-height: 1.4; }
        .box ul { margin: 0; padding-left: 16px; }
        .box p { margin: 0; }
        .box .split { border-left: 1px dashed #000; }
        .box .bar { background: #f2f2f2; text-align: center; font-style: italic; font-weight: bold; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 2px; }

        .signs { width: 100%; border-collapse: collapse; margin-top: 14px; page-break-inside: avoid; }
        .signs .title { text-align: center; font-weight: bold; font-style: italic; padding-bottom: 6px; }
        .signs td { text-align: center; vertical-align: bottom; font-size: 9.5pt; }
        .signs .sig { height: 24mm; }
        .signs .sig img { max-height: 22mm; max-width: 40mm; }
        .signs .name { border-bottom: 1px solid #000; padding-top: 2px; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td class="logo">@if ($logo)<img src="{{ $logo }}" alt="Logo">@endif</td>
                <td class="company">{{ strtoupper($company?->name ?? '') }}<br><span style="font-size:9.5pt">FORM EMPLOYEE PERFORMANCE APPRAISAL</span></td>
                <td class="meta">
                    <table style="width:100%">
                        <tr><td>Nomor</td><td class="c">:</td><td>{{ $appraisal->document_number }}</td></tr>
                        <tr><td>Revisi</td><td class="c">:</td><td>{{ $appraisal->revision_label }}</td></tr>
                        <tr><td>Tanggal penilaian</td><td class="c">:</td><td>{{ $fmt($appraisal->appraisal_date) }}</td></tr>
                        <tr><td>Halaman</td><td class="c">:</td><td><b class="pagenum"></b> dari <b>{{ $totalPages ?? 1 }}</b></td></tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <h1>EMPLOYEE PERFORMANCE APPRAISAL</h1>
    <p class="sub">PENILAIAN KERJA KARYAWAN</p>

    <table class="ident">
        <tr>
            <td style="width:42mm">Nama</td><td class="c">:</td><td>{{ $employee?->employee_name }}</td>
            <td style="width:42mm">Nomor Induk Pegawai</td><td class="c">:</td><td>{{ $employee?->employee_pengenal ?: '-' }}</td>
        </tr>
        <tr>
            <td>Tanggal Dalam Posisi</td><td class="c">:</td><td>{{ $fmt($appraisal->position_since) }}</td>
            <td>Tanggal Penilaian Terakhir</td><td class="c">:</td><td>{{ $fmt($appraisal->last_appraisal_date) }}</td>
        </tr>
        <tr>
            <td>Posisi</td><td class="c">:</td><td>{{ $appraisal->position_name ?: '-' }}</td>
            <td>Tanggal Bergabung</td><td class="c">:</td><td>{{ $fmt($appraisal->join_date) }}</td>
        </tr>
        <tr>
            <td>Dinilai Berdasarkan Posisi</td><td class="c">:</td><td>{{ $appraisal->rated_position_name ?: '-' }}</td>
            <td>Berlaku Tanggal</td><td class="c">:</td><td>{{ $fmt($appraisal->effective_date) }}</td>
        </tr>
    </table>

    <div class="part"><span class="check">&#9642;</span> BAGIAN I</div>
    <table class="factors">
        <thead>
            <tr>
                <th>#</th><th>Faktor</th>
                @foreach ($levelHeads as $i => $h)<th>{{ $h }}<br>{{ $i + 1 }}</th>@endforeach
                <th>Peringkat</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($scores as $n => $s)
                @if ($s->category_name !== $prev)
                    @php $prev = $s->category_name; @endphp
                    <tr class="cat {{ $s->supervisor_only ? 'spv' : '' }}"><td colspan="8">{{ $s->category_name }}</td></tr>
                @endif
                <tr class="{{ $s->supervisor_only ? 'spv-row' : '' }}">
                    <td class="num">{{ $n + 1 }}</td>
                    <td class="fname"><b>{{ $s->factor_name }}</b>{{ $s->description }}</td>
                    @foreach ($s->levels as $i => $text)
                        <td class="lvl {{ $s->score === $i + 1 ? 'on' : '' }}">{{ $text }}</td>
                    @endforeach
                    <td class="score">{{ $s->score ? number_format($s->score, 2) : '-' }}</td>
                </tr>
            @endforeach
            <tr class="overall">
                <td colspan="2" class="label">KINERJA KESELURUHAN</td>
                @foreach ($grades->take(5) as $g)
                    <td><span class="check">{{ $appraisal->overall_grade === $g->label ? '✓' : '☐' }}</span><br><i>{{ $g->label }}</i></td>
                @endforeach
                @for ($i = $grades->count(); $i < 5; $i++)<td></td>@endfor
                <td class="score">{{ $appraisal->overall_score !== null ? number_format($appraisal->overall_score, 2) : '-' }}</td>
            </tr>
        </tbody>
    </table>

    <div class="part"><span class="check">&#9642;</span> BAGIAN II</div>
    <table class="box">
        <tr><th style="width:50%">Bidang apa yang perlu ditingkatkan oleh karyawan?</th><th>Bidang apa yang sudah sangat bagus?</th></tr>
        <tr><td>{!! $bullets($appraisal->improvement_areas) !!}</td><td class="split">{!! $bullets($appraisal->strengths) !!}</td></tr>
    </table>

    <div class="part"><span class="check">&#9642;</span> BAGIAN III</div>
    <table class="box">
        <tr><th style="text-align:left"><i>RENCANA PENGEMBANGAN &amp; PELATIHAN PERORANGAN</i><br><span style="font-weight:normal">Sebutkan rencana untuk mengembangkan area yang perlu ditingkatkan</span></th></tr>
        <tr><td>{!! $bullets($appraisal->development_plan) !!}</td></tr>
    </table>

    <div class="part"><span class="check">&#9642;</span> BAGIAN IV</div>
    <table class="box">
        <tr><td colspan="2" class="bar">DISKUSI KARYAWAN DAN PENILAI</td></tr>
        <tr><th style="width:50%;font-weight:normal">TARGET/TUJUAN</th><th style="font-weight:normal">KARIR</th></tr>
        <tr>
            <td style="text-align:center">{!! nl2br(e($appraisal->career_target ?: '-')) !!}</td>
            <td class="split" style="text-align:center;vertical-align:middle">{!! nl2br(e($appraisal->career_goal ?: '-')) !!}</td>
        </tr>
        <tr><td colspan="2" class="bar">KOMENTAR KARYAWAN</td></tr>
        <tr><td colspan="2" style="text-align:center;padding:10px">{!! nl2br(e($appraisal->employee_comment ?: '-')) !!}</td></tr>
    </table>

    <div class="part"><span class="check">&#9642;</span> BAGIAN V</div>
    <table class="box">
        <tr><td class="bar" style="border-top:0">KOMENTAR DAN REKOMENDASI PENILAI</td></tr>
        <tr><td style="padding:10px 16px">{!! $bullets($appraisal->appraiser_comment) !!}</td></tr>
    </table>

    <table class="signs">
        <tr><td colspan="{{ $signers->count() }}" class="title">TANDA TANGAN DAN TANGGAL</td></tr>
        <tr>
            @foreach ($signers as $s)
                <td class="sig">@if ($s['sig'])<img src="{{ $s['sig'] }}" alt="">@endif</td>
            @endforeach
        </tr>
        <tr>
            @foreach ($signers as $s)
                <td class="name">{{ $s['name'] ?? '-' }}</td>
            @endforeach
        </tr>
        <tr>
            @foreach ($signers as $s)
                <td>{{ $s['title'] ?? '' }}</td>
            @endforeach
        </tr>
    </table>
</body>
</html>
