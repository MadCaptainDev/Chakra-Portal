<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One thing every digital-marketing client must have set up. See App\Support\ClientSetup. */
class SetupItem extends Model
{
    protected $fillable = ['group', 'label', 'hint', 'owner_id', 'due_days', 'needs_link', 'sort_order', 'active'];

    protected $casts = ['active' => 'boolean', 'needs_link' => 'boolean', 'due_days' => 'integer'];

    /** Who does it for every client, when set; else each client's account manager. */
    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** Items the portal checks by itself, from its own records. */
    public const AUTO = ['instagram', 'brand_brief', 'logo', 'credentials'];

    public function checks(): HasMany
    {
        return $this->hasMany(ClientSetupCheck::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('active', true)->orderBy('sort_order')->orderBy('id');
    }

    public function isAuto(): bool
    {
        return in_array($this->key, self::AUTO, true);
    }
}
