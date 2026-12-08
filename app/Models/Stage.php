<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stage extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'simulation_id',
        'tournament',
        'region_id',
        'name',
        'format',
        'stage_order',
    ];

    public function simulation(): BelongsTo
    {
        return $this->belongsTo(Simulation::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function stageTeams(): HasMany
    {
        return $this->hasMany(StageTeam::class);
    }

    public function matches(): HasMany
    {
        return $this->hasMany(GameMatch::class)->orderBy('id');
    }

    public function standings(): HasMany
    {
        return $this->hasMany(Standing::class)->orderBy('rank_position');
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(Qualification::class, 'from_stage_id');
    }
}
