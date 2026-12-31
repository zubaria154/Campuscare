<?php

namespace App\Events;

use App\Models\Issue;

final readonly class IssueChanged
{
    public function __construct(public Issue $issue, public string $kind, public bool $internal = false) {}
}
