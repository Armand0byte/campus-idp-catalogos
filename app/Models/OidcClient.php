<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OidcClient extends Model
{
    protected $guarded = [];
    protected $hidden = ['secret_hash'];
    protected $casts = [
        'redirect_uris'             => 'array',
        'post_logout_redirect_uris' => 'array',
        'activo'                    => 'boolean',
    ];
}
