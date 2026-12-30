<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Redis;

class PublishUpdate implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $backoff = 2;

    public function __construct(public array $recipients)
    {
    }

    public function handle(): void
    {
        Redis::connection()->client()->executeRaw([
            'PUBLISH', 'campus:updates', json_encode(['recipients' => $this->recipients], JSON_THROW_ON_ERROR),
        ]);
    }
}
