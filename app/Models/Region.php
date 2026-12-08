<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Region extends Model
{
    public $timestamps = false;

    protected $fillable = ['code', 'name', 'rating', 'logo_path'];

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    /**
     * 60 doi chinh (khac khach moi) - dung cho cac giai khu vuc.
     */
    public function mainTeams(): HasMany
    {
        return $this->hasMany(Team::class)->where('is_guest', false);
    }

    public function stages(): HasMany
    {
        return $this->hasMany(Stage::class);
    }
}
