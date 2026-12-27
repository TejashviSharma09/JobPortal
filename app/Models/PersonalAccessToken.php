<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumToken;

class PersonalAccessToken extends SanctumToken
{
    protected function casts(): array
    {
        return parent::casts() + ['auth_version' => 'integer'];
    }
}
