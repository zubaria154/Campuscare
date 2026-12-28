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
}
