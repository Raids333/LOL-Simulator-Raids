<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Team extends Model
{
    public $timestamps = false;

    protected $fillable = ['region_id', 'code', 'name', 'rating', 'logo_path'];

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function players(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    /**
     * Resolve logo URL if local file exists, otherwise null.
     */
    public function getLogoUrlAttribute(): ?string
    {
        if ($this->logo_path && file_exists(public_path('storage/'.$this->logo_path))) {
            return asset('storage/'.$this->logo_path);
        }

        return null;
    }
}
