<?php

namespace App\Mail;

use App\Models\Memo;
use App\Services\MemoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * External memo yang sudah disetujui, ke alamat email luar (tidak punya akses HRX), lewat queue.
 * PDF memo dilampirkan; isi memo juga ditampilkan di badan email.
 */
class MemoExternalMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public string $memoId)
    {
    }

    public function build()
    {
        $memo = Memo::with(['employee', 'company'])->findOrFail($this->memoId);
        $service = app(MemoService::class);

        return $this->subject("{$memo->subject} ({$memo->document_number})")
            ->view('emails.memo-external', ['memo' => $memo])
            ->attachData($service->pdf($memo)->output(), MemoService::pdfFilename($memo), ['mime' => 'application/pdf']);
    }
}
