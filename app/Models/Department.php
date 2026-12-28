<?php

namespace App\Models;

use App\Models\Concerns\HasAuditLogs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use HasAuditLogs, HasFactory;

    protected $fillable = ['name', 'is_service_team', 'resolution_sla_hours'];

    protected function casts(): array
    {
        return ['is_service_team' => 'boolean', 'resolution_sla_hours' => 'integer'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(Issue::class);
    }
}
