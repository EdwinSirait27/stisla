{{-- Email giliran approver offering letter (OfferingLetterApprovalMail). Sengaja tanpa nominal gaji. --}}
@php
    $tgl = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d F Y') : '-';
@endphp
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>Offering letter {{ $l->letter_number }}</title></head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;border:1px solid #e5e7eb;">
        <tr><td style="padding:24px 24px 8px;">
            <p style="margin:0 0 12px;font-size:15px;">Halo {{ $name }},</p>
            <p style="margin:0 0 16px;font-size:15px;line-height:1.5;">
                Ada offering letter yang menunggu persetujuan Anda sebagai approver ke-{{ $sequence }} dari {{ $total }}.
                @if ($l->round > 1) Ini pengajuan ke-{{ $l->round }} setelah diperbaiki. @endif
            </p>
            <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;font-size:14px;line-height:1.5;border-collapse:collapse;">
                <tr><td style="padding:4px 0;color:#6b7280;width:120px;">Nomor</td><td style="padding:4px 0;">{{ $l->letter_number }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Kandidat</td><td style="padding:4px 0;">{{ $l->candidate_name }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Jenis</td><td style="padding:4px 0;">{{ $l->letter_type }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Jabatan</td><td style="padding:4px 0;">{{ $positions ? implode(', ', $positions) : '-' }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Perusahaan</td><td style="padding:4px 0;">{{ $l->company?->name }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Mulai kerja</td><td style="padding:4px 0;">{{ $tgl($l->join_date) }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Diajukan oleh</td><td style="padding:4px 0;">{{ $l->submitter?->employee_name ?? '-' }}</td></tr>
            </table>
        </td></tr>
        <tr><td style="padding:16px 24px 24px;">
            <a href="{{ $url }}" style="display:inline-block;padding:10px 18px;background:#4f46e5;color:#ffffff;text-decoration:none;border-radius:6px;font-size:14px;font-weight:bold;">Buka dan setujui</a>
            <p style="margin:16px 0 0;font-size:12px;color:#6b7280;">Email ini dikirim otomatis oleh HRX. Rincian upah hanya bisa dilihat setelah masuk ke HRX.</p>
        </td></tr>
    </table>
</body>
</html>
