<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>{{ $memo->subject }}</title></head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;margin:0 auto;background:#ffffff;border-radius:8px;border:1px solid #e5e7eb;">
        <tr><td style="padding:24px;">
            <p style="margin:0 0 4px;font-size:13px;color:#6b7280;">{{ $memo->company?->name }}</p>
            <p style="margin:0 0 16px;font-size:18px;font-weight:bold;">{{ $memo->subject }}</p>
            <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;font-size:14px;line-height:1.5;border-collapse:collapse;margin-bottom:16px;">
                <tr><td style="padding:2px 0;color:#6b7280;width:90px;">Nomor</td><td style="padding:2px 0;">{{ $memo->document_number }}</td></tr>
                @if ($memo->to_text)<tr><td style="padding:2px 0;color:#6b7280;">Kepada</td><td style="padding:2px 0;">{{ $memo->to_text }}</td></tr>@endif
                <tr><td style="padding:2px 0;color:#6b7280;">Dari</td><td style="padding:2px 0;">{{ $memo->employee?->employee_name }}, {{ $memo->company?->name }}</td></tr>
            </table>
            {{-- Isi dari TinyMCE, sudah dibersihkan App\Support\RichText --}}
            <div style="font-size:14px;line-height:1.6;">{!! $memo->bodyHtml() !!}</div>
            <p style="margin:20px 0 0;font-size:12px;color:#6b7280;line-height:1.5;">Memo resmi bertanda tangan terlampir dalam format PDF.</p>
        </td></tr>
    </table>
</body>
</html>
