<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GameMatch extends Model
{
    public $timestamps = false;

    protected $table = 'matches';

    protected $fillable = [
        'stage_id',
        'round_name',
        'bracket_slot',
        'team_a_id',
        'team_b_id',
        'best_of',
        'score_a',
        'score_b',
        'winner_id',
        'winner_next_slot',
        'loser_next_slot',
    ];

    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    public function teamA(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_a_id');
    }

    public function teamB(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'team_b_id');
    }

    public function winner(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_id');
    }
}
