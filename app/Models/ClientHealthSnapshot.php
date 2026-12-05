<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A client's health score on one day -- see App\Support\ClientHealth. */
class ClientHealthSnapshot extends Model
{
    protected $fillable = ['client_id', 'taken_on', 'score', 'signals'];

    protected $casts = ['taken_on' => 'date', 'signals' => 'array'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }
}
