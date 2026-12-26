<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEventRequest;
use App\Http\Requests\UpdateEventRequest;
use App\Http\Resources\EventBriefResource;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Service\EventService;
use Illuminate\Http\Request;

class EventController extends Controller
{
    function __construct(private EventService $eventService)
    {
    }

    /**
     * Display a listing of the event.
     * @param Request $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function index(Request $request)
    {
        // This route is public, so the default guard does not read the token.
        $user = auth('sanctum')->user();
        $userId = $user?->id;
        $profileId = $user?->profile?->id;

        $filters = $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
            'category' => 'nullable|string',
            'region_id' => 'nullable|integer',
            'city' => 'nullable|string',
            'source' => 'nullable|string',
            'status' => 'nullable|in:hidden,published',
        ]);
        if (!$user?->isAdmin()) {
            unset($filters['source'], $filters['status']);
        }
        // An admin who asks for a source or for what is on review means the hidden events too.
        $withHidden = $request->boolean('with_hidden') || isset($filters['source']) || ($filters['status'] ?? null) === 'hidden';

        $query = Event::query()->with(['owner', 'media'])
            ->visibleTo($user, $withHidden)
            ->withCount([
                'favorites as is_favorite' => fn($q) => $q->where('user_id', $userId),
            ]);

        $query->when($request->get('type') === 'my', function ($q) use ($profileId) {
            $q->where('owner_id', $profileId);
        });

        $query->when($request->filled('search'), function ($q) use ($request) {
            $search = strtolower($request->get('search'));
            $q->whereRaw('LOWER(title) LIKE ?', ['%' . $search . '%']);
        });

        if ($request->has('favorite') && $request->input('favorite') === 'true' ) {
            $query->whereHas('favorites', function ($q) use ($userId) {
                $q->where('user_id', $userId);
            });
        }

        $query->when($request->filled('format'), function ($q) use ($request) {
            $q->where('format', $request->input('format'));
        });

        $query->when($request->filled('date'), function ($q) use ($request) {
            $date = $request->input('date');
            [$month, $year] = explode('-', $date);

            $q->whereYear('date', $year)
                ->whereMonth('date', $month);
        });

        if ($request->has('filter')) {
            if ($request->has('filter.location')) {
                $query = $query->where('region_ids', 'like', '%'.$request->input('filter.location').'%');
            }
        }

        $query->when($filters['date_from'] ?? null, fn($q, $date) => $q->whereDate('date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn($q, $date) => $q->whereDate('date', '<=', $date))
            ->when($filters['category'] ?? null, fn($q, $category) => $q->whereJsonContains('category', $category))
            ->when($filters['region_id'] ?? null, fn($q, $id) => $this->inRegion($q, $id))
            ->when($filters['city'] ?? null, fn($q, $city) => $q->where('location', $city))
            ->when($filters['source'] ?? null, fn($q, $source) => $q->where('source', $source))
            ->when($filters['status'] ?? null, fn($q, $status) => $q->where('is_hidden', $status === 'hidden'))
            // A period is read from its beginning.
            ->when(isset($filters['date_from']) || isset($filters['date_to']), fn($q) => $q->orderBy('date'));

        $resources = $query->orderBy('created_at', 'DESC')->orderBy('id', 'DESC')
            ->paginate($request->input('pageSize', 10));
        return EventBriefResource::collection($resources);
    }

    /**
     * Values to choose from in the filters: only those that some visible event has.
     */
    public function filters(Request $request)
    {
        $request->validate(['region_id' => 'nullable|integer']);
        $viewer = auth('sanctum')->user();
        $visible = fn() => Event::query()->visibleTo($viewer, $request->boolean('with_hidden'));

        return response()->json(['data' => [
            'categories' => $visible()->pluck('category')->flatten()->filter()->unique()->sort()->values(),
            'cities' => $visible()->whereNotNull('location')->where('location', '<>', '')
                // Without a city the aggregator puts the region here.
                ->whereRaw("location !~* '(область|край|республика|округ|россия)'")
                ->when($request->input('region_id'), fn($q, $id) => $this->inRegion($q, $id))
                ->distinct()->orderBy('location')->pluck('location'),
            'sources' => $viewer?->isAdmin() ? Event::query()->whereNotNull('source')->distinct()->orderBy('source')->pluck('source') : [],
        ]]);
    }

    /**
     * The ids are stored as numbers or as strings, depending on the form.
     */
    private function inRegion($query, int|string $id)
    {
        return $query->where(fn($q) => $q->whereJsonContains('region_ids', (int) $id)->orWhereJsonContains('region_ids', (string) $id));
    }

    /**
     * Store a newly created event in storage.
     *
     * @param  StoreEventRequest  $request
     * @return EventResource
     */
    public function store(StoreEventRequest $request)
    {
        $event = $this->eventService->store($request);
        return new EventResource($event);
    }

    /**
     * Display the specified event.
     *
     * @param  \App\Models\Event  $event
     * @return EventResource
     */
    public function show(Event $event)
    {
        return new EventResource($event);
    }

    /**
     * Update the specified event in storage.
     *
     * @param  UpdateEventRequest  $request
     * @param  \App\Models\Event  $event
     * @return EventResource
     */
    public function update(UpdateEventRequest $request, Event $event)
    {
        $this->authorize('update', $event);
        $event = $this->eventService->update($event, $request);
        return new EventResource($event);
    }

    /**
     * Remove the specified event from storage.
     *
     * @param  \App\Models\Event  $event
     * @return \Illuminate\Http\Response
     */
    public function destroy(Event $event)
    {
        $this->authorize('delete', $event);
        $this->eventService->delete($event);
        return response()->json(['success' => true]);
    }

    /**
     * Shows the hidden events to everybody, once the aggregator's work is approved.
     */
    public function showHidden()
    {
        $user = auth()->user();
        $shown = Event::query()->where('is_hidden', true)
            ->when(!$user->isAdmin(), fn($q) => $q->where('owner_id', $user->profile?->id))
            ->update(['is_hidden' => false]);

        return response()->json(['data' => ['shown' => $shown]]);
    }

    public function action(Event $event, string $action)
    {
        $result = match ($action) {
            'favorite' => $this->eventService->favorite($event),
            'archive' => $this->eventService->archive($event),
            'unarchive' => $this->eventService->unarchive($event),
            default => ['error' => 'Invalid action']
        };

        if (isset($result['error'])) {
            return response()->json(['message' => 'Invalid action'], 400);
        }

        return response()->json($result);
    }
}
