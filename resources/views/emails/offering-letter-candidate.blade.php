{{-- Email ke kandidat berisi offering letter terbit (OfferingLetterCandidateMail). Password tidak ditulis, hanya formatnya. --}}
@php
    $tgl = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d F Y') : '-';
    // Contoh format password; tidak boleh sama dengan tanggal lahir kandidat (supaya email tidak membocorkan password)
    $example = collect(['1995-08-17', '1998-03-05'])->first(fn($d) => $d !== $l->candidate_date_of_birth?->format('Y-m-d'));
@endphp
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>Surat Penawaran Kerja {{ $l->letter_number }}</title></head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;border:1px solid #e5e7eb;">
        <tr><td style="padding:24px;">
            <p style="margin:0 0 12px;font-size:15px;">Yth. Sdr/i. {{ $l->candidate_name }},</p>
            <p style="margin:0 0 16px;font-size:15px;line-height:1.5;">
                Terima kasih telah mengikuti proses seleksi di {{ $l->company?->name }}. Bersama email ini kami lampirkan
                Surat Penawaran Kerja (Offering Letter) nomor {{ $l->letter_number }}.
            </p>
            <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;font-size:14px;line-height:1.5;border-collapse:collapse;margin-bottom:16px;">
                <tr><td style="padding:4px 0;color:#6b7280;width:120px;">Posisi</td><td style="padding:4px 0;">{{ $positions ? implode(', ', $positions) : '-' }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Mulai bekerja</td><td style="padding:4px 0;">{{ $tgl($l->join_date) }}</td></tr>
            </table>
            <div style="padding:12px 14px;border-radius:6px;background:#eef2ff;font-size:14px;line-height:1.5;">
                <strong>File PDF dilindungi password.</strong><br>
                Password adalah tanggal lahir Anda dengan format <strong>TahunBulanTanggal (YYYYMMDD)</strong>, tanpa spasi atau tanda baca.
                Contoh: lahir {{ $tgl($example) }}, password-nya {{ str_replace('-', '', $example) }}.
            </div>
            <p style="margin:16px 0 0;font-size:14px;line-height:1.5;">
                Silakan pelajari isi surat tersebut. Jika ada pertanyaan, silakan hubungi tim HR kami.
            </p>
            <p style="margin:16px 0 0;font-size:14px;">Hormat kami,<br>{{ $l->company?->name }}</p>
            <p style="margin:20px 0 0;font-size:12px;color:#6b7280;">Email ini bersifat rahasia dan hanya ditujukan kepada penerima. Jika Anda bukan penerima yang dimaksud, mohon hapus email ini.</p>
        </td></tr>
    </table>
</body>
</html>
