<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonteCarloResult extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'run_id',
        'team_id',
        'tournament',
        'appearances',
        'advanced_count',
        'finals_count',
        'titles',
        'placement_sum',
    ];

    protected $casts = [
        'run_id' => 'integer',
        'team_id' => 'integer',
        'appearances' => 'integer',
        'advanced_count' => 'integer',
        'finals_count' => 'integer',
        'titles' => 'integer',
        'placement_sum' => 'integer',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(MonteCarloRun::class, 'run_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
