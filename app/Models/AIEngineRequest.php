<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class AIEngineRequest extends Model
{
    public $incrementing = false;
    protected $keyType='string';
    protected $guarded=[];
    protected $hidden=['payload','result','input_hash','request_key'];
    protected function casts(): array { return ['payload'=>'encrypted:array','result'=>'encrypted:array']; }
}
