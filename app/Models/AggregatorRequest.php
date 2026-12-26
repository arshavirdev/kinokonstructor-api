<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A run of the aggregator started by hand.
 */
class AggregatorRequest extends Model
{
    const WAITING = 'waiting';
    const RUNNING = 'running';
    const DONE = 'done';
    const FAILED = 'failed';

    protected $fillable = ['sources', 'status', 'message', 'user_id', 'started_at', 'finished_at'];

    protected $casts = ['sources' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
}
