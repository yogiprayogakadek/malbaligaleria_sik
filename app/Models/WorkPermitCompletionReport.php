<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkPermitCompletionReport extends Model
{
    protected $fillable = ['attachments', 'notes', 'status', 'review_notes', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['attachments' => 'array', 'reviewed_at' => 'datetime'];
    }
}
