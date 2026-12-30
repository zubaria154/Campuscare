<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    public function issues()
    {
        return $this->hasMany(Issue::class);
    }
}
