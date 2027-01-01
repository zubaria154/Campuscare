<?php

namespace App\Jobs;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Broadcast;

final class PublishInboxUpdate implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [5, 30];

    public function __construct(public array $ids) {}

    public function handle(): void
    {
        // Deliver an idempotent refresh signal only. Re-read data via Sanctum.
        $channels = array_map(fn ($id) => new PrivateChannel('users.'.$id), $this->ids);
        Broadcast::connection('pusher')->broadcast($channels, 'inbox.changed', ['refresh' => true]);
    }
}
