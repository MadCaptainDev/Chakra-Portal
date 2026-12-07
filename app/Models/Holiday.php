<?php

namespace App\Models;

use App\Models\Concerns\DateOnly;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    use DateOnly;

    protected function day(): Attribute
    {
        return self::dateOnly();
    }

    protected $fillable = ['day', 'name'];

    
}
