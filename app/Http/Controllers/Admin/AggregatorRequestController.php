<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AggregatorRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AggregatorRequestController extends Controller
{
    /**
     * Sites to choose from and the latest run started by hand.
     */
    public function index()
    {
        return response()->json(['data' => [
            'sources' => DB::table('aggregator_sources')->orderBy('name')->pluck('name'),
            'last' => AggregatorRequest::query()->latest('id')->first(),
        ]]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'sources' => 'required|array|min:1',
            'sources.*' => ['string', 'distinct', Rule::exists('aggregator_sources', 'name')],
        ]);

        return DB::transaction(function () use ($data) {
            // Two clicks at once must not start two paid runs.
            DB::select("SELECT pg_advisory_xact_lock(hashtext('aggregator_requests'))");
            if (AggregatorRequest::query()->whereIn('status', [AggregatorRequest::WAITING, AggregatorRequest::RUNNING])->exists()) {
                return response()->json(['message' => 'Предыдущий запуск ещё не закончился'], 409);
            }

            $created = AggregatorRequest::create([...$data, 'status' => AggregatorRequest::WAITING, 'user_id' => auth()->id()]);

            return response()->json(['data' => $created], 201);
        });
    }

    /**
     * Called by the aggregator when it is free: brings its sites, takes the waiting run.
     */
    public function take(Request $request)
    {
        $data = $request->validate(['sources' => 'required|array|min:1', 'sources.*' => 'string|distinct|max:255']);

        $taken = DB::transaction(function () use ($data) {
            $known = DB::table('aggregator_sources')->pluck('name');
            if ($known->sort()->values()->all() !== collect($data['sources'])->sort()->values()->all()) {
                DB::table('aggregator_sources')->delete();
                DB::table('aggregator_sources')->insert(array_map(fn($name) => ['name' => $name], $data['sources']));
            }

            // The aggregator takes one run at a time, so one that is still "running" was cut off.
            AggregatorRequest::query()->where('status', AggregatorRequest::RUNNING)
                ->update(['status' => AggregatorRequest::FAILED, 'message' => 'Запуск прервался. Запустите ещё раз.', 'finished_at' => now()]);

            $next = AggregatorRequest::query()->where('status', AggregatorRequest::WAITING)->oldest('id')->lockForUpdate()->first();
            $next?->update(['status' => AggregatorRequest::RUNNING, 'started_at' => now()]);

            return $next;
        });

        return response()->json(['data' => ['request' => $taken]]);
    }

    /**
     * Called by the aggregator at the end of the run.
     */
    public function update(Request $request, AggregatorRequest $aggregatorRequest)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([AggregatorRequest::DONE, AggregatorRequest::FAILED])],
            'message' => 'nullable|string|max:2000',
        ]);
        $aggregatorRequest->update([...$data, 'finished_at' => now()]);

        return response()->json(['data' => $aggregatorRequest]);
    }
}
