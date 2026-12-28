<?php

namespace App\Models;

use App\Enums\Priority;
use App\Models\Concerns\HasAuditLogs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use HasAuditLogs, HasFactory;

    protected $fillable = ['name', 'default_priority', 'is_active'];

    protected function casts(): array
    {
        return ['default_priority' => Priority::class, 'is_active' => 'boolean'];
    }

    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }
}
