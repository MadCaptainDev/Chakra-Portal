<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;

/**
 * The studio's Google Drive connection. One row, like notion_settings.
 *
 * A Google One (personal) account has no service accounts with storage of their own, so
 * the portal signs in as that account once (OAuth, offline access) and keeps the refresh
 * token. The OAuth client id/secret come from the studio's own Google Cloud project.
 */
class GoogleDriveSetting extends Model
{
    protected $fillable = [
        'oauth_client_id', 'oauth_client_secret', 'refresh_token', 'account_email',
        'root_folder_id', 'connected_at', 'last_synced_at', 'updated_by_id',
    ];

    protected $casts = [
        'oauth_client_secret' => 'encrypted',
        'refresh_token' => 'encrypted',
        'connected_at' => 'datetime',
        'last_synced_at' => 'datetime',
    ];

    public static function current(): self
    {
        if ($existing = static::query()->whereKey(1)->first()) {
            return $existing;
        }

        try {
            return static::forceCreate(['id' => 1]);
        } catch (QueryException $e) {
            return static::query()->whereKey(1)->first() ?? throw $e;
        }
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_id');
    }

    /** The Google Cloud OAuth client is filled in, so "Connect" can be offered. */
    public function hasClient(): bool
    {
        return filled($this->oauth_client_id) && filled($this->oauth_client_secret);
    }

    public function isConnected(): bool
    {
        return $this->hasClient() && filled($this->refresh_token);
    }
}
