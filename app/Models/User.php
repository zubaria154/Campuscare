<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
    use \Illuminate\Notifications\Notifiable;
    use \Illuminate\Database\Eloquent\Factories\HasFactory;

    protected $hidden = ['password', 'remember_token', 'session_version'];
    protected $fillable = ['name', 'email', 'password'];
    protected $casts = ['password' => 'hashed'];

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function reports()
    {
        return $this->hasMany(Issue::class, 'reporter_id');
    }

    public function assignments()
    {
        return $this->hasMany(Issue::class, 'assigned_to');
    }

    public function followedIssues()
    {
        return $this->belongsToMany(Issue::class, 'bookmarks');
    }
}
