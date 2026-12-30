<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    public function actor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
