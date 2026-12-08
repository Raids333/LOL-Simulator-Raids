<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Simulation extends Model
{
    public $timestamps = false;

    protected $fillable = ['seed', 'status', 'monte_carlo_run_id', 'created_at'];

    protected $casts = [
        'seed' => 'integer',
        'monte_carlo_run_id' => 'integer',
        'created_at' => 'datetime',
    ];

    public function monteCarloRun(): BelongsTo
    {
        return $this->belongsTo(MonteCarloRun::class, 'monte_carlo_run_id');
    }

    public function stages(): HasMany
    {
        return $this->hasMany(Stage::class)->orderBy('stage_order');
    }

    public function qualifications(): HasMany
    {
        return $this->hasMany(Qualification::class);
    }

    public function championshipPoints(): HasMany
    {
        return $this->hasMany(ChampionshipPoint::class);
    }
}
