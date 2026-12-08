<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Standing extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'stage_id';

    protected $fillable = [
        'stage_id',
        'team_id',
        'wins',
        'losses',
        'game_wins',
        'game_losses',
        'rank_position',
    ];

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function getGameDiffAttribute(): int
    {
        return (int) $this->game_wins - (int) $this->game_losses;
    }
}
