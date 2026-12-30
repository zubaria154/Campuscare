<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Department extends Model
{
    public function head()
    {
        return $this->belongsTo(User::class, 'head_user_id');
    }

    public function members()
    {
        return $this->hasMany(User::class);
    }

    public function issues()
    {
        return $this->hasMany(Issue::class);
    }
}
