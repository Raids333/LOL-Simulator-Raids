<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MonteCarloRun extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'label',
        'num_simulations',
        'progress',
        'base_seed',
        'status',
        'config',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'num_simulations' => 'integer',
        'progress' => 'integer',
        'base_seed' => 'integer',
        'config' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function results(): HasMany
    {
        return $this->hasMany(MonteCarloResult::class, 'run_id');
    }

    public function simulations(): HasMany
    {
        return $this->hasMany(Simulation::class, 'monte_carlo_run_id');
    }

    public function progressPercent(): float
    {
        if ($this->num_simulations <= 0) {
            return 0.0;
        }

        return min(100.0, round(($this->progress / $this->num_simulations) * 100, 1));
    }
}
