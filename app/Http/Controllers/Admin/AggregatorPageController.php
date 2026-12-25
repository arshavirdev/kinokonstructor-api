<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AggregatorPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AggregatorPageController extends Controller
{
    /**
     * Pages to look at, the latest additions first.
     */
    public function index(Request $request)
    {
        $filters = $request->validate(['pageSize' => 'nullable|integer|min:1|max:100']);
        $pages = AggregatorPage::query()->orderByDesc('review_since')->orderByDesc('id')->paginate($filters['pageSize'] ?? 25);

        return response()->json([
            'data' => $pages->items(),
            'meta' => ['total' => $pages->total(), 'page' => $pages->currentPage(), 'pageSize' => $pages->perPage()],
        ]);
    }

    /**
     * Called by the aggregator after each run. The new list replaces the old one.
     */
    public function replace(Request $request)
    {
        $data = $request->validate([
            'pages' => 'present|array|max:500',
            'pages.*.source' => 'required|string|max:255',
            'pages.*.url' => 'required|url:http,https',
            'pages.*.title' => 'nullable|string',
            'pages.*.reason' => 'required|string',
            'pages.*.review_since' => 'required|date',
        ]);

        DB::transaction(function () use ($data) {
            AggregatorPage::query()->delete();
            foreach ($data['pages'] as $page) {
                AggregatorPage::create($page);
            }
        });

        return response()->json(['data' => ['pages' => count($data['pages'])]]);
    }
}
