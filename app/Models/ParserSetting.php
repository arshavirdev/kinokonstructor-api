<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * How much the aggregator reads for one module of the site. A new module needs a line in DEFAULTS.
 */
class ParserSetting extends Model
{
    /** count: new cards per site and run. date: cards published in the last `days` days. */
    public const MODES = ['count', 'date'];

    public const DEFAULTS = [
        'events' => ['mode' => 'date', 'count' => 30, 'days' => 90],
        'news' => ['mode' => 'date', 'count' => 30, 'days' => 14],
        // News on the pages of the regional branches.
        'branch_news' => ['mode' => 'date', 'count' => 30, 'days' => 14],
    ];

    protected $primaryKey = 'module';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = ['module', 'mode', 'count', 'days'];

    protected $casts = ['count' => 'integer', 'days' => 'integer'];

    /** Settings of every module, with the defaults for those nobody has changed yet. */
    public static function forAll(): array
    {
        $saved = self::query()->get()->keyBy('module');

        return collect(self::DEFAULTS)
            ->map(fn(array $default, string $module) => $saved->get($module)?->only(['mode', 'count', 'days']) ?? $default)
            ->all();
    }
}
