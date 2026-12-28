<?php

namespace App\Enums;

enum ModerationStatus: string
{
    case Visible = 'visible';
    case NeedsReview = 'needs_review';
    case Hidden = 'hidden';
}
