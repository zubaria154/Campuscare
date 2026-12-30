<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attachment extends Model
{
    public const UPDATED_AT = null;
    protected $hidden = ['filepath'];

    public function issue()
    {
        return $this->belongsTo(Issue::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
