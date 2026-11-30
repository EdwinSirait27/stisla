{{-- Email giliran approver SK (SkLetterApprovalMail). Sengaja tanpa nominal gaji. --}}
@php
    $tgl = fn($d) => $d ? \Carbon\Carbon::parse($d)->locale('id')->translatedFormat('d F Y') : '-';
@endphp
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>SK {{ $sk->sk_number }}</title></head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;border:1px solid #e5e7eb;">
        <tr><td style="padding:24px 24px 8px;">
            <p style="margin:0 0 12px;font-size:15px;">Halo {{ $name }},</p>
            <p style="margin:0 0 16px;font-size:15px;line-height:1.5;">
                Ada surat keputusan yang menunggu persetujuan Anda sebagai approver ke-{{ $sequence }} dari {{ $total }}.
                @if ($sk->round > 1) Ini pengajuan ke-{{ $sk->round }} setelah diperbaiki. @endif
            </p>
            <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;font-size:14px;line-height:1.5;border-collapse:collapse;">
                <tr><td style="padding:4px 0;color:#6b7280;width:120px;">Nomor</td><td style="padding:4px 0;">{{ $sk->sk_number }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Judul</td><td style="padding:4px 0;">{{ $sk->title ?: '-' }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Jenis</td><td style="padding:4px 0;">{{ $sk->skType?->sk_name ?? '-' }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Perusahaan</td><td style="padding:4px 0;">{{ $sk->company?->name }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Karyawan</td><td style="padding:4px 0;">{{ $sk->employees_count }} orang</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Berlaku</td><td style="padding:4px 0;">{{ $tgl($sk->effective_date) }}{{ $sk->inactive_date ? ' sampai ' . $tgl($sk->inactive_date) : '' }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Diajukan oleh</td><td style="padding:4px 0;">{{ $sk->approver1?->employee_name ?? '-' }}</td></tr>
            </table>
        </td></tr>
        <tr><td style="padding:16px 24px 24px;">
            <a href="{{ $url }}" style="display:inline-block;padding:10px 18px;background:#4f46e5;color:#ffffff;text-decoration:none;border-radius:6px;font-size:14px;font-weight:bold;">Buka dan setujui</a>
            <p style="margin:16px 0 0;font-size:12px;color:#6b7280;">Email ini dikirim otomatis oleh HRX. Rincian karyawan dan gaji hanya bisa dilihat setelah masuk ke HRX.</p>
        </td></tr>
    </table>
</body>
</html>
