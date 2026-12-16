<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Store\StoreHomeSectionCollectionSource;
use App\Enums\Store\StoreHomeSectionLinkSource;
use App\Enums\Store\StoreHomeSectionMediaType;
use App\Enums\Store\StoreHomeSectionType;
use App\Models\Concerns\LogsModelActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'section_type',
    'title',
    'subtitle',
    'body',
    'headline',
    'cta_label',
    'media_type',
    'link_source',
    'link_category_id',
    'link_url',
    'collection_source',
    'items_limit',
    'enable_category_filter',
    'is_enabled',
    'sort_order',
])]
#[Hidden(['media'])]
class StoreHomeSection extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia, LogsModelActivity;

    public const string BANNER_IMAGE_COLLECTION = 'banner_image';

    public const string BANNER_VIDEO_COLLECTION = 'banner_video';

    public const string WEBP_CONVERSION = 'webp';

    /**
     * @var list<string>
     */
    public const array IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    /**
     * @var list<string>
     */
    public const array VIDEO_MIME_TYPES = ['video/mp4', 'video/webm'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'section_type' => StoreHomeSectionType::class,
            'media_type' => StoreHomeSectionMediaType::class,
            'link_source' => StoreHomeSectionLinkSource::class,
            'collection_source' => StoreHomeSectionCollectionSource::class,
            'link_category_id' => 'integer',
            'items_limit' => 'integer',
            'enable_category_filter' => 'boolean',
            'is_enabled' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('store_home_section');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::BANNER_IMAGE_COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(self::IMAGE_MIME_TYPES);

        $this->addMediaCollection(self::BANNER_VIDEO_COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(self::VIDEO_MIME_TYPES);
    }

    /**
     * Generate synchronous WebP conversion for uploaded banner images (skipping videos).
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        if ($media !== null && ! str_starts_with($media->mime_type, 'image/')) {
            return;
        }

        $this->addMediaConversion(self::WEBP_CONVERSION)
            ->format('webp')
            ->quality(82)
            ->fit(Fit::Max, 1920, 1080)
            ->performOnCollections(self::BANNER_IMAGE_COLLECTION)
            ->nonQueued();
    }

    /**
     * Public URL of the banner image in WebP (falls back to the original if the conversion is missing).
     */
    protected function bannerImageUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            $media = $this->getFirstMedia(self::BANNER_IMAGE_COLLECTION);

            if ($media === null) {
                return null;
            }

            return $media->hasGeneratedConversion(self::WEBP_CONVERSION)
                ? $media->getUrl(self::WEBP_CONVERSION)
                : $media->getUrl();
        });
    }

    /**
     * Public URL of the uploaded banner video, if any.
     */
    protected function bannerVideoUrl(): Attribute
    {
        return Attribute::get(
            fn (): ?string => $this->getFirstMedia(self::BANNER_VIDEO_COLLECTION)?->getUrl()
        );
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(
            ProductCategory::class,
            'store_home_section_category',
            'store_home_section_id',
            'product_category_id'
        )
            ->withPivot('sort_order')
            ->orderBy('store_home_section_category.sort_order');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(
            Product::class,
            'store_home_section_product',
            'store_home_section_id',
            'product_id'
        )
            ->withPivot('sort_order')
            ->orderBy('store_home_section_product.sort_order');
    }

    public function linkCategory(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'link_category_id');
    }

    public function scopeEnabledSorted(Builder $query): Builder
    {
        return $query
            ->where('is_enabled', true)
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
