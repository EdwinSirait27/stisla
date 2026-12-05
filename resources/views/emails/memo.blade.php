@php
    $lead = [
        'approval_needed' => 'Ada ' . strtolower($memo->type_label) . ' yang menunggu persetujuan Anda.',
        'returned'        => ucfirst(strtolower($memo->type_label)) . ' Anda dikembalikan untuk direvisi.',
        'approved'        => ucfirst(strtolower($memo->type_label)) . ' Anda sudah disetujui semua approver dan sudah dikirim ke penerima.',
        'received'        => 'Anda menerima ' . strtolower($memo->type_label) . ' baru.',
        'cc'              => 'Anda menerima tembusan ' . strtolower($memo->type_label) . '.',
    ][$event] ?? '';
    $action = ['approval_needed' => 'Buka dan setujui', 'returned' => 'Buka dan revisi'][$event] ?? 'Buka memo';
@endphp
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>{{ $memo->type_label }}</title></head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:8px;border:1px solid #e5e7eb;">
        <tr><td style="padding:24px 24px 8px;">
            <p style="margin:0 0 12px;font-size:15px;">Halo {{ $name }},</p>
            <p style="margin:0 0 16px;font-size:15px;line-height:1.5;">{{ $lead }}</p>
            <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;font-size:14px;line-height:1.5;border-collapse:collapse;">
                <tr><td style="padding:4px 0;color:#6b7280;width:110px;">Jenis</td><td style="padding:4px 0;">{{ $memo->type_label }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Nomor</td><td style="padding:4px 0;">{{ $memo->document_number }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Perihal</td><td style="padding:4px 0;">{{ $memo->subject }}</td></tr>
                <tr><td style="padding:4px 0;color:#6b7280;">Dari</td><td style="padding:4px 0;">{{ $memo->employee?->employee_name }}</td></tr>
            </table>
            @if ($note)
                <p style="margin:16px 0 0;padding:12px;background:#fff7ed;border-radius:6px;font-size:14px;line-height:1.5;"><strong>Catatan:</strong> {{ $note }}</p>
            @endif
        </td></tr>
        <tr><td style="padding:16px 24px 24px;">
            <a href="{{ $url }}" style="display:inline-block;padding:10px 18px;background:#4f46e5;color:#ffffff;text-decoration:none;border-radius:6px;font-size:14px;font-weight:bold;">{{ $action }}</a>
            <p style="margin:16px 0 0;font-size:12px;color:#6b7280;line-height:1.5;">Email ini dikirim otomatis oleh HRX. Isi memo hanya bisa dibuka setelah login.</p>
        </td></tr>
    </table>
</body>
</html>
