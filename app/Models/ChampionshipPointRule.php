<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChampionshipPointRule extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'region_id',
        'split',
        'phase',
        'place_from',
        'place_to',
        'points',
        'game_point_multiplier',
        'is_aq',
    ];

    protected $casts = [
        'is_aq' => 'boolean',
    ];

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }
}
