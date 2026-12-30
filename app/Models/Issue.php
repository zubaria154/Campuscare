<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Issue extends Model
{
    use SoftDeletes;

    protected $fillable = ['title', 'description', 'category_id', 'priority', 'location_building', 'location_floor', 'location_room'];

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function attachments()
    {
        return $this->hasMany(Attachment::class);
    }

    public function feedback()
    {
        return $this->hasMany(Feedback::class);
    }

    public function history()
    {
        return $this->hasMany(IssueHistory::class);
    }

    public function followers()
    {
        return $this->belongsToMany(User::class, 'bookmarks');
    }
}
