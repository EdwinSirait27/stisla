<?php

namespace App\Mail;

use App\Models\SkLetter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Email ke company_email approver SK saat gilirannya menyetujui, dikirim lewat queue
 * (SkLetterService::notifyCurrentApprover). Nominal gaji tidak ikut di email; penerima membukanya di HRX.
 */
class SkLetterApprovalMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public string $skLetterId,
        public string $recipientName,
        public int $sequence,
        public int $total,
    ) {
    }

    public function build()
    {
        $sk = SkLetter::with(['skType', 'company', 'approver1'])->withCount('employees')->findOrFail($this->skLetterId);

        return $this->subject("Perlu persetujuan Anda: SK {$sk->sk_number}" . ($sk->title ? " ({$sk->title})" : ''))
            ->view('emails.sk-letter', [
                'sk'       => $sk,
                'name'     => $this->recipientName,
                'sequence' => $this->sequence,
                'total'    => $this->total,
                'url'      => route('SkLetters.show', $sk->id),
            ]);
    }
}
