<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class GoogleCalendarConnection extends Model
{
    protected $primaryKey = 'user_id';
    public $incrementing = false;
    protected $guarded = ['*'];
    protected $hidden = ['access_token', 'refresh_token', 'subject_hash', 'auth_version'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'refresh_token' => 'encrypted',
            'expires_at' => 'immutable_datetime', 'auth_version' => 'integer'];
    }
}
