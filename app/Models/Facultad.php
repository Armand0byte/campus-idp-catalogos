<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Facultad extends Model
{
    use HasUuids;

    protected $table = 'facultades';

    protected $fillable = ['codigo', 'nombre', 'estado'];
}
