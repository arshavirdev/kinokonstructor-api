<?php

namespace App\Models;

use App\Traits\Contactable;
use App\Traits\Favoritable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Resource Model
 * @property string $title
 * @property string $short_description
 * @property string $description
 * @property array $region_ids
 * @property int $owner_id
 * @property array $category
 * @property array $parameters
 * @property array $company
 * @property bool $is_archived
 * @property string|null $external_link
 * @property string|null $website
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $source_url List of another site the card was collected from
 * @property string|null $source_key
 * @property array|null $source_data Values last read from the source
 * @property-read \Date $created_at
 * @property-read \Date $updated_at
 */
class Resource extends Model implements HasMedia
{
    use InteractsWithMedia;
    use Contactable;
    use Favoritable;

    const IMAGES_FILES = "images_files";
    const FILES = "files_section";

    protected $fillable = [
        "title",
        "description",
        "short_description",
        "category",
        "region_ids",
        "owner_id",
        "parameters",
        "company",
        "is_archived",
        "request_id",
        'external_link',
        'website',
        'address',
        'phone',
    ];

    protected $casts = [
        "parameters" => "array",
        "company" => "array",
        "category" => "array",
        "region_ids" => "array",
        'is_archived' => 'bool',
        'source_data' => 'array',
    ];

    protected static function booted(): void
    {
        static::deleted(function (Resource $resource) {
            if ($resource->source_key) {
                DB::table('deleted_resource_sources')->insertOrIgnore(['source_key' => $resource->source_key]);
            }
        });
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::IMAGES_FILES);
        $this->addMediaCollection(self::FILES);
    }

    public function owner()
    {
        return $this->belongsTo(Profile::class, 'owner_id');
    }

    public function request()
    {
        return $this->belongsTo(Request::class);
    }
}
