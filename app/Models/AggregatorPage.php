<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A page the aggregator could not process: a person has to look at it.
 */
class AggregatorPage extends Model
{
    public $timestamps = false;

    protected $fillable = ['source', 'url', 'title', 'reason', 'review_since'];

    protected $casts = ['review_since' => 'datetime'];
}
