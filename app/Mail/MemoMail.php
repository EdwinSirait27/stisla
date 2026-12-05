<?php

namespace App\Mail;

use App\Models\Memo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Email memo ke company_email karyawan, lewat queue (MemoService::mail).
 * Event: approval_needed (giliran approver), returned / approved (ke pengaju),
 * received (kepada, internal memo), cc (tembusan). Isi dibuka di HRX (akses dicek di sana).
 */
class MemoMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public string $memoId,
        public string $recipientName,
        public string $event,
        public ?string $note = null,
    ) {
    }

    public function build()
    {
        $memo = Memo::with(['employee', 'company'])->findOrFail($this->memoId);
        $label = $memo->type_label;

        $titles = [
            'approval_needed' => "Perlu persetujuan Anda: {$label} {$memo->document_number}",
            'returned'        => "Dikembalikan untuk revisi: {$label} {$memo->document_number}",
            'approved'        => "Disetujui: {$label} {$memo->document_number}",
            'received'        => "{$label}: {$memo->subject}",
            'cc'              => "Tembusan {$label}: {$memo->subject}",
        ];

        return $this->subject($titles[$this->event] ?? $label)
            ->view('emails.memo', [
                'memo'  => $memo,
                'name'  => $this->recipientName,
                'event' => $this->event,
                'note'  => $this->note,
                'url'   => route('memo.show', [$memo->type, $memo->id]),
            ]);
    }
}
