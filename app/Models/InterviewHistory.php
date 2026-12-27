<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterviewHistory extends Model
{
    public $timestamps = false;
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'revision' => 'integer', 'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime', 'occurred_at' => 'immutable_datetime',
        ];
    }
}
