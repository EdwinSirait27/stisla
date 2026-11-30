<?php

namespace App\Jobs;

use App\Services\PushNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Kirim satu notifikasi push di queue. Lihat PushNotifier::queue(). */
class SendPushNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 120;

    public function __construct(
        public ?array $employeeIds,
        public string $type,
        public string $ref,
        public string $title,
        public string $body,
        public array $data = [],
    ) {}

    public function handle(PushNotifier $notifier): void
    {
        $notifier->send($this->employeeIds, $this->type, $this->ref, $this->title, $this->body, $this->data);
    }
}
