<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Player extends Model
{
    public const ROLES = ['TOP', 'JUNGLE', 'MID', 'ADC', 'SUPPORT'];

    protected $fillable = [
        'team_id',
        'nickname',
        'full_name',
        'role',
        'is_starter',
        'photo_path',
    ];

    protected $casts = [
        'is_starter' => 'boolean',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function getPhotoUrlAttribute(): ?string
    {
        if ($this->photo_path && file_exists(public_path('storage/'.$this->photo_path))) {
            return asset('storage/'.$this->photo_path);
        }

        return null;
    }
}
