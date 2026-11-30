<?php

namespace App\Mail;

use App\Models\OfferingLetter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Email ke company_email approver saat gilirannya menyetujui offering letter, dikirim lewat queue
 * (OfferingLetterService::notifyCurrentApprover). Nominal gaji tidak ikut di email; penerima membukanya di HRX.
 */
class OfferingLetterApprovalMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public string $letterId,
        public string $recipientName,
        public int $sequence,
        public int $total,
    ) {
    }

    public function build()
    {
        $l = OfferingLetter::with(['company', 'submitter'])->findOrFail($this->letterId);

        return $this->subject("Perlu persetujuan Anda: Offering letter {$l->letter_number} ({$l->candidate_name})")
            ->view('emails.offering-letter', [
                'l'         => $l,
                'name'      => $this->recipientName,
                'sequence'  => $this->sequence,
                'total'     => $this->total,
                'positions' => $l->positionNames(),
                'url'       => route('offeringletter.show', $l->id),
            ]);
    }
}
