<?php

namespace App\Models;

use App\Enums\IssueStatus;
use App\Enums\Priority;
use App\Models\Concerns\HasAuditLogs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Issue extends Model
{
    use HasAuditLogs, HasFactory, SoftDeletes;

    protected $fillable = ['title', 'description', 'category_id', 'location_id', 'room_or_area', 'priority'];

    protected function casts(): array
    {
        return [
            'priority' => Priority::class,
            'status' => IssueStatus::class,
            'sla_due_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id')->withTrashed();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(IssueHistory::class)->oldest()->orderBy('id');
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'issue_follows')->withPivot('created_at');
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(Feedback::class);
    }
}
