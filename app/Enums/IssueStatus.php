<?php

namespace App\Enums;

enum IssueStatus: string
{
    case Submitted = 'submitted';
    case Acknowledged = 'acknowledged';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Closed = 'closed';

    public const FINISHED = [self::Resolved->value, self::Closed->value];

    public function next(): ?self
    {
        return match ($this) {
            self::Submitted => self::Acknowledged,
            self::Acknowledged => self::Assigned,
            self::Assigned => self::InProgress,
            self::InProgress => self::Resolved,
            self::Resolved => self::Closed,
            self::Closed => null,
        };
    }
}
