<?php

namespace App\Mail;

use App\Models\OfferingLetter;
use App\Services\OfferingLetterService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Offering letter yang sudah terbit ke email kandidat, lewat queue (OfferingLetterService::sendToCandidate).
 * PDF dibuat saat worker mengirim dan dikunci password tanggal lahir kandidat (YYYYMMDD);
 * password tidak ditulis di email, hanya formatnya.
 */
class OfferingLetterCandidateMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 120;

    public function __construct(public string $letterId)
    {
    }

    public function build(OfferingLetterService $service)
    {
        $l = OfferingLetter::with(['company', 'grading', 'approvals.employee'])->findOrFail($this->letterId);

        return $this->subject("Surat Penawaran Kerja {$l->company?->name} ({$l->letter_number})")
            ->view('emails.offering-letter-candidate', ['l' => $l, 'positions' => $l->positionNames()])
            ->attachData($service->protectedPdf($l), OfferingLetterService::pdfFileName($l), ['mime' => 'application/pdf']);
    }
}
