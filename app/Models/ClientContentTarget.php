<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a client's monthly content plan: this many scripts of this
 * purpose, this month. See the migration's docblock for why there is no
 * recurring-default row.
 */
class ClientContentTarget extends Model
{
    use HasFactory;

    protected $fillable = [
        'client_id',
        'month',
        'content_purpose_id',
        'target_count',
    ];

    protected $casts = [
        'month' => 'date',
        'target_count' => 'integer',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function purpose(): BelongsTo
    {
        return $this->belongsTo(TaxonomyTerm::class, 'content_purpose_id');
    }
}
