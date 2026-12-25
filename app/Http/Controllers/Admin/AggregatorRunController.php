<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AggregatorRun;
use Illuminate\Http\Request;

class AggregatorRunController extends Controller
{
    /**
     * Runs, newest first, with totals over everything that matches the filters.
     */
    public function index(Request $request)
    {
        $filters = $request->validate([
            'source' => 'nullable|string',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
            'pageSize' => 'nullable|integer|min:1|max:100',
        ]);

        $query = AggregatorRun::query()
            ->when($filters['source'] ?? null, fn($q, $source) => $q->where('source', $source))
            ->when($filters['date_from'] ?? null, fn($q, $date) => $q->whereDate('started_at', '>=', $date))
            ->when($filters['date_to'] ?? null, fn($q, $date) => $q->whereDate('started_at', '<=', $date));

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

        $runs = $query->orderByDesc('started_at')->orderByDesc('id')->paginate($filters['pageSize'] ?? 25);

        return response()->json([
            'data' => $runs->items(),
            'meta' => ['total' => $runs->total(), 'page' => $runs->currentPage(), 'pageSize' => $runs->perPage()],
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
