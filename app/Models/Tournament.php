<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tournament extends Model
{
    public $timestamps = false;

    protected $fillable = ['code', 'name', 'is_international', 'logo_path'];

    protected $casts = [
        'is_international' => 'boolean',
    ];
}
