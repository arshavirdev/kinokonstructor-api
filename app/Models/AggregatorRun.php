<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One run of the news and events aggregator over one source, with the tokens it spent.
 */
class AggregatorRun extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'cost_rub' => 'float',
        'is_test' => 'boolean',
        'modules' => 'array',
    ];
}
