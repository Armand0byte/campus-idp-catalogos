<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RefreshToken extends Model
{
    protected $guarded = [];
    protected $casts = [
        'expira_en'   => 'datetime',
        'usado_en'    => 'datetime',
        'revocado_en' => 'datetime',
    ];
}
