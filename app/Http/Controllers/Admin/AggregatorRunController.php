<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AggregatorRun;
use Illuminate\Http\Request;

class AggregatorRunController extends Controller
{
    /** The schedule is in Moscow time and starts at midnight, which is still the day before in UTC. */
    private const DAY = "(started_at at time zone 'UTC' at time zone 'Europe/Moscow')::date";

    /**
     * Runs, newest first, with totals over everything that matches the filters.
     * A page is a number of days with all their runs, so that one launch over many sites is never cut in two.
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'source' => 'nullable|string',
            'module' => 'nullable|in:main,branch_news',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
            'pageSize' => 'nullable|integer|min:1|max:31',
            'page' => 'nullable|integer|min:1',
        ]);

        $query = AggregatorRun::query()
            ->when($filters['source'] ?? null, fn($q, $source) => $q->where('source', $source))
            // Runs over the sites of the regional branches always name this module, the others never do.
            ->when($filters['module'] ?? null, fn($q, $module) => $q->whereRaw(
                "modules->'branch_news' is " . ($module === 'branch_news' ? 'not null' : 'null')
            ))
            ->when($filters['date_from'] ?? null, fn($q, $date) => $q->whereRaw(self::DAY . ' >= ?::date', [$date]))
            ->when($filters['date_to'] ?? null, fn($q, $date) => $q->whereRaw(self::DAY . ' <= ?::date', [$date]));

        $totals = (clone $query)->toBase()->selectRaw(
            'count(*) as runs, coalesce(sum(processed), 0) as processed, coalesce(sum(tokens_in), 0) as tokens_in,
             coalesce(sum(tokens_out), 0) as tokens_out, coalesce(sum(cost_rub), 0) as cost_rub'
        )->first();

        $modules = [];
        foreach ((clone $query)->whereNotNull('modules')->pluck('modules') as $run) {
            foreach ($run as $module => $spent) {
                $modules[$module]['tokens'] = ($modules[$module]['tokens'] ?? 0) + $spent['tokens'];
                $modules[$module]['cost_rub'] = ($modules[$module]['cost_rub'] ?? 0) + $spent['cost_rub'];
            }
        }

        $page = (int) ($filters['page'] ?? 1);
        $pageSize = (int) ($filters['pageSize'] ?? 7);
        $days = (clone $query)->toBase()->selectRaw('distinct ' . self::DAY . ' as day')->orderByDesc('day')->pluck('day');
        $shown = $days->forPage($page, $pageSize);
        $runs = $shown->isEmpty() ? collect() : $query
            ->whereRaw(self::DAY . ' between ?::date and ?::date', [$shown->last(), $shown->first()])
            ->orderByDesc('started_at')->orderByDesc('id')->get();

        return response()->json([
            'data' => $runs,
            'meta' => ['total' => $days->count(), 'page' => $page, 'pageSize' => $pageSize],
            'totals' => array_map('floatval', (array) $totals),
            'modules' => (object) $modules,
            'sources' => AggregatorRun::query()->distinct()->orderBy('source')->pluck('source'),
        ]);
    }

    /**
     * Called by the aggregator after each run.
     */
    public function store(Request $request)
    {
        $count = 'required|integer|min:0';
        $data = $request->validate([
            'external_id' => 'required|string|max:255',
            'source' => 'required|string|max:255',
            'status' => 'required|in:ok,partial,failed',
            'started_at' => 'required|date',
            'finished_at' => 'nullable|date',
            'found' => $count,
            'known' => $count,
            'processed' => $count,
            'skipped' => $count,
            'failed' => $count,
            'tokens_in' => $count,
            'tokens_out' => $count,
            'cost_rub' => 'required|numeric|min:0',
            'model' => 'nullable|string|max:255',
            'is_test' => 'required|boolean',
            'error' => 'nullable|string',
            'modules' => 'nullable|array',
            'modules.*.tokens' => 'required|numeric|min:0',
            'modules.*.cost_rub' => 'required|numeric|min:0',
        ]);

        $run = AggregatorRun::updateOrCreate(['external_id' => $data['external_id']], $data);

        return response()->json(['data' => $run], $run->wasRecentlyCreated ? 201 : 200);
    }
}
