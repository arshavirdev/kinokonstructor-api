<?php

namespace App\Models;

use App\Traits\Contactable;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class RegionalBranch extends Model implements HasMedia
{
    use InteractsWithMedia;
    use Contactable;

    const DOCS_FILES = 'docs_files';

    /** A site is given by its domain: a page of a newspaper is not the site of a branch. */
    const DOMAIN = '~^(https?://)?([\pL\pN-]+\.)+[\pL\pN-]{2,}/?$~iu';

    protected $fillable = [
        'title',
        'owner_id',
        'description',
        'year',
        'region_ids',
        'city',
        'manager',
        'address',
        'privacy_hide',
        // Where the aggregator takes the news of the branch from. Not shown to visitors.
        'news_url',
    ];

    protected $casts = [
        'manager' => 'array',
        'region_ids' => 'array',
        'privacy_hide' => 'array'
    ];

    protected static function booted()
    {
        static::deleting(function ($branch) {
            $branch->clearMediaCollection(RegionalBranch::DOCS_FILES);
            $branch->members()->each(fn ($m) => $m->clearMediaCollection());
            $branch->news()->each(fn ($n) => $n->clearMediaCollection());
        });
    }

    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Profile::class, 'owner_id');
    }

    public function region(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function members()
    {
        return $this->hasMany(BranchMember::class, 'branch_id');
    }

    public function news()
    {
        // News written by hand have no date of their own.
        return $this->hasMany(BranchNews::class, 'branch_id')
            ->orderByRaw('coalesce(published_at, created_at) DESC')->orderByDesc('id');
    }
}
