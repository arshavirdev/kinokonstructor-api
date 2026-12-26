<?php

namespace App\Models;

use App\Traits\Contactable;
use App\Traits\Favoritable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Class Event
 * 
 * @property int $id
 * @property string $title
 * @property string $short_description
 * @property string $description
 * @property array $category
 * @property array $format
 * @property array $parameters
 * @property string|null $location
 * @property int $owner_id
 * @property \Illuminate\Support\Carbon|string $date
 * @property array $company
 * @property bool $is_archived
 * @property-read \Illuminate\Support\Carbon $created_at
 * @property-read \Illuminate\Support\Carbon $updated_at
 * @property array $region_ids
 * @property bool $is_hidden
 * @property string|null $source
 */
class Event extends Model implements HasMedia
{
    use HasFactory;
    use Contactable;
    use Favoritable;
    use InteractsWithMedia;

    const IMAGES_FILES = "images_files";
    const FILES = "files_section";
    /** A small picture for the cards, made by the aggregator. */
    const PREVIEW = "preview_file";


    protected $fillable = [
        'title',
        'short_description',
        'description',
        'category',
        'format',
        'parameters',
        'location',
        'owner_id',
        'date',
        'company',
        'is_archived',
        'is_recorded',
        'external_link',
        'region_ids',
        'privacy_hide',
        'is_hidden',
        'source'
    ];

    protected $casts = [
        'category' => 'array',
        'format' => 'array',
        'parameters' => 'array',
        'company' => 'array',
        'is_archived' => 'boolean',
        'is_recorded' => 'boolean',
        'region_ids' => 'array',
        'privacy_hide' => 'array',
        'is_hidden' => 'boolean'
    ];

    /**
     * Hidden events are left out, except for admins and the owner when they ask for them.
     */
    public function scopeVisibleTo(Builder $query, ?User $user, bool $withHidden): Builder
    {
        if ($withHidden && $user?->isAdmin()) {
            return $query;
        }

        $profileId = $withHidden ? $user?->profile?->id : null;

        return $query->where(fn($q) => $q->where('is_hidden', false)
            ->when($profileId, fn($q) => $q->orWhere('owner_id', $profileId)));
    }

    /**
     * For everybody else a hidden event does not exist, whatever the route.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        return $this->newQuery()->visibleTo(auth('sanctum')->user(), true)->where($field ?? $this->getRouteKeyName(), $value)->first();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::IMAGES_FILES);
        $this->addMediaCollection(self::FILES);
        $this->addMediaCollection(self::PREVIEW)->singleFile();
    }

    public function owner()
    {
        return $this->belongsTo(Profile::class, 'owner_id');
    }

    public function feedbacks()
    {
        return $this->morphMany(Feedback::class, 'feedbackable');
    }

    public function contact()
    {
        return $this->morphOne(Contact::class, 'contactable');
    }
}
