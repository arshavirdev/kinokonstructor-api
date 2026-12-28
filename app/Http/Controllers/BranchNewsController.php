<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegionalBranch\BranchNewsRequest;
use App\Http\Requests\RegionalBranch\ImportBranchNewsRequest;
use App\Http\Resources\RegionalBranch\BranchNewsResource;
use App\Models\BranchNews;
use App\Models\RegionalBranch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BranchNewsController extends Controller
{
    public function show(int $id)
    {
        $branchNews = BranchNews::findOrFail($id);
        return new BranchNewsResource($branchNews);
    }

    /**
     * Adds one news item from another site and leaves the others alone. An item sent before is not touched:
     * people may have edited it since.
     */
    public function import(RegionalBranch $regionalBranch, ImportBranchNewsRequest $request)
    {
        $data = $request->safe()->except(['image_file', 'replace_image']);

        $news = DB::transaction(function () use ($regionalBranch, $request, $data) {
            $news = $regionalBranch->news()->firstOrCreate(['source_url' => $data['source_url']], $data);
            $replace = $request->boolean('replace_image');
            if ($replace) {
                $news->clearMediaCollection(BranchNews::IMAGE);
            }
            if (($replace || $news->wasRecentlyCreated) && $request->hasFile('image_file')) {
                $news->addMediaFromRequest('image_file')->toMediaCollection(BranchNews::IMAGE);
            }
            return $news;
        });

        return response()->json(['data' => ['id' => $news->id, 'created' => $news->wasRecentlyCreated]]);
    }

    /**
     * Takes back an item imported by mistake.
     */
    public function withdraw(RegionalBranch $regionalBranch, Request $request)
    {
        $data = $request->validate(['source_url' => 'required|string']);
        $news = $regionalBranch->news()->where('source_url', $data['source_url'])->first();
        // Through the model, so that its picture goes too.
        $news?->delete();

        return response()->json(['data' => ['deleted' => (bool) $news]]);
    }

    /**
     * Sync branch news: items with id are updated, items without id are created,
     * and existing news missing from the payload are deleted (empty array deletes all).
     */
    public function store(RegionalBranch $regionalBranch, BranchNewsRequest $request)
    {
        $newsList = $request->validated()['news'] ?? [];

        DB::beginTransaction();

        try {
            $keepIds = collect($newsList)->pluck('id')->filter()->all();

            // Delete news removed on the client (model delete also clears media)
            $regionalBranch->news()
                ->whereNotIn('id', $keepIds)
                ->get()
                ->each(fn (BranchNews $news) => $news->delete());

            foreach ($newsList as $newsData) {
                $image = $newsData['image_file'] ?? null;
                unset($newsData['image_file']);

                // Update if ID is present, otherwise create
                if (!empty($newsData['id'])) {
                    $branchNewsItem = $regionalBranch->news()->findOrFail($newsData['id']);
                    $branchNewsItem->update($newsData);
                } else {
                    $branchNewsItem = $regionalBranch->news()->create($newsData);
                }

                // If image is provided, replace existing media
                if ($image) {
                    $branchNewsItem->clearMediaCollection(BranchNews::IMAGE);
                    $branchNewsItem
                        ->addMedia($image)
                        ->toMediaCollection(BranchNews::IMAGE);
                }
            }

            DB::commit();

            return BranchNewsResource::collection($regionalBranch->news()->with('media')->get());
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'error' => 'Failed to process news',
                'details' => $e->getMessage(),
            ], 500);
        }
    }
}
