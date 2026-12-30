<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IssueHistory extends Model
{
    public const UPDATED_AT = null;
    protected $table = 'issue_history';

    public function issue()
    {
        return $this->belongsTo(Issue::class);
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
