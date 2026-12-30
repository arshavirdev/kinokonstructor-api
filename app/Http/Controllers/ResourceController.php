<?php

namespace App\Http\Controllers;

use App\Http\Requests\ResourceRequest;
use App\Http\Resources\ResourceResource;
use App\Models\Resource;
use App\Service\ResourceService;
use Symfony\Component\HttpFoundation\Request;

class ResourceController extends Controller
{
    function __construct(private ResourceService $resourceService)
    {
    }

    /**
     * Display a listing of the resource.
     * @param Request $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $userId = $user?->id;
        $profileId = $user?->profile?->id;

        $query = Resource::query()->with(['owner', 'request'])
            ->withCount([
                'favorites as is_favorite' => fn($q) => $q->where('user_id', $userId),
            ]);

        $query->when($request->get('type') === 'my', function ($q) use ($profileId) {
            $q->where('owner_id', $profileId);
        });

        $query->when($request->filled('search'), function ($q) use ($request) {
            $q->where('title', 'ilike', '%' . $request->get('search') . '%');
        });

        $query->when(filter_var($request->input('favorite'), FILTER_VALIDATE_BOOLEAN), function ($q) use ($profileId) {
            $q->whereHas('favorites', fn($subQ) => $subQ->where('owner_id', $profileId));
        });

        if ($request->has('filter.requests')) {
            $filterRequests = $request->input('filter.requests');
            $query = $query->whereHas('request', function ($q) use ($filterRequests) {
                $q->whereIn('requests.type', $filterRequests);
            });
        }

        if ($request->has('filter.region_ids')) {
            $regionIds = collect(request('filter.region_ids'))->flatten()
            ->filter()
            ->map(fn($id) => (int)$id)
            ->toArray();

            $query->where(function ($query) use ($regionIds) {
                collect($regionIds)->map(fn($locationId) =>
                    $query->orWhereJsonContains('region_ids', $locationId)
                );
             });
        }

        $categories = array_filter((array) $request->input('filter.categories', []), 'is_string');
        if ($categories) {
            $query->where(function ($query) use ($categories) {
                foreach ($categories as $category) {
                    $query->orWhereJsonContains('category', $category);
                }
            });
        }

        // Cards added by people go first, the newest on top; those collected from other sites follow by title.
        $resources = $query->orderByRaw('source_key IS NOT NULL')
            ->orderByRaw('CASE WHEN source_key IS NULL THEN created_at END DESC')
            ->orderBy('title')
            ->orderBy('id')
            ->paginate($request->input('pageSize', 10));
        return ResourceResource::collection($resources);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  ResourceRequest  $request
     * @return ResourceResource
     */
    public function store(ResourceRequest $request)
    {
        $resource = $this->resourceService->store($request);
        return new ResourceResource($resource, true);
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\Models\Resource  $resource
     * @return ResourceResource
     */
    public function show(Resource $resource)
    {
        $resource->load(['media', 'contacts']);
        return new ResourceResource($resource, true);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  ResourceRequest  $request
     * @param  \App\Models\Resource  $resource
     * @return ResourceResource
     */
    public function update(ResourceRequest $request, Resource $resource)
    {
        $this->authorize('update', $resource);

        $resource = $this->resourceService->update($resource, $request);
        return new ResourceResource($resource, true);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  \App\Models\Resource  $resource
     * @return \Illuminate\Http\Response
     */
    public function destroy(Resource $resource)
    {
        $this->authorize('delete', $resource);

        $this->resourceService->delete($resource);
        
        return response()->noContent();
    }

    public function action(Resource $resource, string $action)
    {
        $result = match ($action) {
            'favorite' => $this->resourceService->favorite($resource),
            'archive' => $this->resourceService->archive($resource),
            'unarchive' => $this->resourceService->unarchive($resource),
            default => ['error' => 'Invalid action']
        };

        if (isset($result['error'])) {
            return response()->json(['message' => 'Invalid action'], 400);
        }

        return response()->json($result);
    }
}
