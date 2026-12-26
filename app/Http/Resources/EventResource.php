<?php

namespace App\Http\Resources;

use App\Models\Event;
use Illuminate\Http\Resources\Json\JsonResource;

class EventResource extends JsonResource
{
    public function __construct($resource, private bool $withDetails = false)
    {
        parent::__construct($resource);
    }

    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        // Also on public routes, where the default guard does not read the token.
        $user = auth('sanctum')->user();
        $is_owner = (string) $this->owner_id === (string) $user?->profile?->id;
        $privacy = $this->privacy_hide ?? [];

        $contactsArray = new ContactsResource($this->contacts[0] ?? []);
        $contactsData = $contactsArray->toArray($request);
        $contactsData['telVisible'] = !in_array('phone', $privacy);
        $contactsData['emailVisible'] = !in_array('email', $privacy);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'short_description' => $this->short_description,
            'description' => $this->description,
            'category' => $this->category,
            'location' => $this->location,
            'format' => $this->format,
            'parameters' => $this->parameters,
            'company' => $this->company,
            'is_owner' => $is_owner,
            'is_favorite' => (bool) $this->is_favorite,
            'is_archived' => $this->is_archived,
            'is_recorded' => $this->is_recorded,
            'created_at' => $this->created_at,
            'date' => $this->date,
            'region_ids' => $this->region_ids,
            'is_hidden' => (bool) $this->is_hidden,
            'contacts' => $contactsData,
            'privacy_hide' => $privacy,
            'external_link' => $this->external_link,
            // Who took the event from where is for admins only.
            'source' => $this->when((bool) $user?->isAdmin(), $this->source),
            Event::IMAGES_FILES => MediaResource::collection($this->getMedia(Event::IMAGES_FILES)),
            Event::FILES => MediaResource::collection($this->getMedia(Event::FILES))
        ];
    }
}
