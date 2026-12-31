<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use Notifiable;

    protected $hidden = ['password', 'remember_token', 'session_version'];

    protected $fillable = ['name', 'email', 'password'];

    protected $casts = ['password' => 'hashed', 'email_verified_at' => 'datetime'];

    protected static function booted(): void
    {
        // These polymorphic rows have no foreign key. Keep them if deletion fails.
        static::deleted(function (User $user) {
            $user->notifications()->delete();
            $user->tokens()->delete();
        });
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Issue::class, 'reporter_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Issue::class, 'assigned_to');
    }

    public function followedIssues(): BelongsToMany
    {
        return $this->belongsToMany(Issue::class, 'bookmarks')->withPivot('created_at');
    }
}
