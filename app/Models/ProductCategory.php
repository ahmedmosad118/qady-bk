<?php

namespace App\Models;

use App\Models\Concerns\LogsModelActivity;
use App\Services\Store\StoreCatalogFacetsService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable(['name', 'parent_id', 'stock_input_account_id', 'income_account_id', 'is_active', 'show_in_shop'])]
#[Hidden(['media'])]
class ProductCategory extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia, LogsModelActivity;

    /**
     * Media collection holding the category's single image.
     */
    public const string IMAGE_COLLECTION = 'image';

    /**
     * WebP conversion served to the admin panel and the storefront.
     */
    public const string WEBP_CONVERSION = 'webp';

    /**
     * Mime types accepted for the category image.
     *
     * @var list<string>
     */
    public const array IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'stock_input_account_id' => 'integer',
            'income_account_id' => 'integer',
            'is_active' => 'boolean',
            'show_in_shop' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('product_category');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::IMAGE_COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(self::IMAGE_MIME_TYPES);
    }

    /**
     * The WebP version is generated synchronously so its URL is valid as soon as the upload returns,
     * without depending on a running queue worker.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion(self::WEBP_CONVERSION)
            ->format('webp')
            ->quality(80)
            ->fit(Fit::Max, 1200, 1200)
            ->performOnCollections(self::IMAGE_COLLECTION)
            ->nonQueued();
    }

    /**
     * Public URL of the category image in WebP (falls back to the original if the conversion is missing).
     * Eager load `media` before appending this to a list to avoid N+1 queries.
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            $media = $this->getFirstMedia(self::IMAGE_COLLECTION);

            if ($media === null) {
                return null;
            }

            return $media->hasGeneratedConversion(self::WEBP_CONVERSION)
                ? $media->getUrl(self::WEBP_CONVERSION)
                : $media->getUrl();
        });
    }

    /**
     * The category's parent (a top-level category when this one is a subcategory).
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'parent_id');
    }

    /**
     * The direct subcategories of this category.
     */
    public function children(): HasMany
    {
        return $this->hasMany(ProductCategory::class, 'parent_id');
    }

    /**
     * The stock input interim account linked to this category.
     */
    public function stockInputAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'stock_input_account_id');
    }

    /**
     * The sales income account linked to this category.
     */
    public function incomeAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'income_account_id');
    }

    /**
     * The products filed under this exact category.
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'category_id');
    }

    /**
     * Scope to the active categories only.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to categories visible in the online shop.
     */
    public function scopeVisibleInShop(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('show_in_shop', true);
    }

    protected static function booted(): void
    {
        static::saved(function (): void {
            app(StoreCatalogFacetsService::class)->clearCache();
        });

        static::deleted(function (): void {
            app(StoreCatalogFacetsService::class)->clearCache();
        });
    }
}
