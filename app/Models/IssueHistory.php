<?php

namespace App\Models;

use App\Enums\IssueStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IssueHistory extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'issue_history';

    protected $fillable = ['from_status', 'to_status', 'from_assignee_id', 'to_assignee_id', 'note'];

    protected function casts(): array
    {
        return ['from_status' => IssueStatus::class, 'to_status' => IssueStatus::class];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }

    public function fromAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_assignee_id')->withTrashed();
    }

    public function toAssignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_assignee_id')->withTrashed();
    }
}
