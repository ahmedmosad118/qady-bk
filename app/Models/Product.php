<?php

namespace App\Models;

use App\Enums\Store\StoreOrderStatus;
use App\Models\Concerns\LogsModelActivity;
use App\Services\Store\StoreCatalogFacetsService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Fillable([
    'category_id', 'name', 'barcode', 'author', 'publisher',
    'edition', 'publication_year', 'cover_image',
    'pages_count', 'language', 'volumes_count', 'paper_type', 'binding_type', 'size',
    'table_of_contents', 'description',
    'purchase_price', 'selling_price', 'discount_price', 'is_active', 'show_in_shop',
])]
#[Hidden(['media'])]
class Product extends Model implements HasMedia
{
    use HasFactory, InteractsWithMedia, LogsModelActivity, SoftDeletes;

    /**
     * Media collection holding the product's cover image.
     */
    public const string COVER_IMAGE_COLLECTION = 'cover_image';

    /**
     * Media collection holding the product's table of contents (PDF or image).
     */
    public const string TABLE_OF_CONTENTS_COLLECTION = 'table_of_contents';

    /**
     * WebP conversion served to the admin panel and the storefront.
     */
    public const string WEBP_CONVERSION = 'webp';

    /**
     * Mime types accepted for the cover image.
     *
     * @var list<string>
     */
    public const array IMAGE_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    /**
     * Mime types accepted for the table of contents file (PDF or image).
     *
     * @var list<string>
     */
    public const array TABLE_OF_CONTENTS_MIME_TYPES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/gif',
    ];

    /**
     * Media accessor attributes appended when serializing product details or listings.
     *
     * @var list<string>
     */
    public const array MEDIA_APPENDS = [
        'cover_image_url',
        'table_of_contents_url',
        'table_of_contents_mime',
        'table_of_contents_name',
    ];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COVER_IMAGE_COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(self::IMAGE_MIME_TYPES);

        $this->addMediaCollection(self::TABLE_OF_CONTENTS_COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(self::TABLE_OF_CONTENTS_MIME_TYPES);
    }

    /**
     * Generate synchronous WebP conversions for uploaded images (skipping PDFs).
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        if ($media !== null && ! str_starts_with($media->mime_type, 'image/')) {
            return;
        }

        $this->addMediaConversion(self::WEBP_CONVERSION)
            ->format('webp')
            ->quality(80)
            ->fit(Fit::Max, 1200, 1200)
            ->performOnCollections(self::COVER_IMAGE_COLLECTION, self::TABLE_OF_CONTENTS_COLLECTION)
            ->nonQueued();
    }

    /**
     * Public URL of the cover image in WebP (falls back to the original if the conversion is missing).
     */
    protected function coverImageUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            $media = $this->getFirstMedia(self::COVER_IMAGE_COLLECTION);

            if ($media === null) {
                return null;
            }

            return $media->hasGeneratedConversion(self::WEBP_CONVERSION)
                ? $media->getUrl(self::WEBP_CONVERSION)
                : $media->getUrl();
        });
    }

    /**
     * Public URL of the table of contents file (WebP for images, original URL for PDFs).
     */
    protected function tableOfContentsUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            $media = $this->getFirstMedia(self::TABLE_OF_CONTENTS_COLLECTION);

            if ($media === null) {
                return null;
            }

            if ($media->mime_type !== 'application/pdf' && $media->hasGeneratedConversion(self::WEBP_CONVERSION)) {
                return $media->getUrl(self::WEBP_CONVERSION);
            }

            return $media->getUrl();
        });
    }

    /**
     * MIME type of the uploaded table of contents file, if any.
     */
    protected function tableOfContentsMime(): Attribute
    {
        return Attribute::get(
            fn (): ?string => $this->getFirstMedia(self::TABLE_OF_CONTENTS_COLLECTION)?->mime_type
        );
    }

    /**
     * Original filename of the uploaded table of contents file, if any.
     */
    protected function tableOfContentsName(): Attribute
    {
        return Attribute::get(
            fn (): ?string => $this->getFirstMedia(self::TABLE_OF_CONTENTS_COLLECTION)?->file_name
        );
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('product');
    }

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'show_in_shop' => 'boolean',
            'pages_count' => 'integer',
            'volumes_count' => 'integer',
        ];
    }

    /**
     * The book category this edition belongs to (may be uncategorized).
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /**
     * Scope to the active products only.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to products visible in the online shop.
     */
    public function scopeVisibleInShop(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('show_in_shop', true);
    }

    /**
     * Add the `available_qty` aggregate: stock summed over active warehouses (storefront availability).
     */
    public function scopeWithStoreAvailableQuantity(Builder $query): Builder
    {
        return $query->withSum(
            ['warehouseStocks as available_qty' => fn ($q) => $q->whereHas('warehouse', fn ($wq) => $wq->active())],
            'quantity'
        );
    }

    /**
     * Order products by total demand (valid storefront order quantities + net POS sold quantities),
     * falling back to newest product ID on ties.
     */
    public function scopeOrderByDemand(Builder $query): Builder
    {
        $storeDemandSub = StoreOrderItem::query()
            ->join('store_orders', 'store_orders.id', '=', 'store_order_items.store_order_id')
            ->whereNull('store_orders.deleted_at')
            ->whereNotIn('store_orders.status', [
                StoreOrderStatus::Cancelled->value,
                StoreOrderStatus::Returned->value,
            ])
            ->whereNotNull('store_order_items.product_id')
            ->groupBy('store_order_items.product_id')
            ->selectRaw('store_order_items.product_id, COALESCE(SUM(store_order_items.qty), 0) as store_qty');

        $posSalesSub = PosSaleItem::query()
            ->groupBy('product_id')
            ->selectRaw('product_id, COALESCE(SUM(quantity), 0) as pos_qty');

        $posReturnsSub = PosReturnItem::query()
            ->groupBy('product_id')
            ->selectRaw('product_id, COALESCE(SUM(quantity), 0) as return_qty');

        return $query
            ->leftJoinSub($storeDemandSub, 'store_demand', 'store_demand.product_id', '=', 'products.id')
            ->leftJoinSub($posSalesSub, 'pos_demand', 'pos_demand.product_id', '=', 'products.id')
            ->leftJoinSub($posReturnsSub, 'pos_returns', 'pos_returns.product_id', '=', 'products.id')
            ->orderByRaw(
                '(COALESCE(store_demand.store_qty, 0) + CASE WHEN COALESCE(pos_demand.pos_qty, 0) - COALESCE(pos_returns.return_qty, 0) > 0 THEN COALESCE(pos_demand.pos_qty, 0) - COALESCE(pos_returns.return_qty, 0) ELSE 0 END) desc'
            )
            ->orderByDesc('products.id');
    }

    /**
     * Books manually chosen to show as "you may also like" for this book, in their chosen order.
     */
    public function relatedProducts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'product_related_products', 'product_id', 'related_product_id')
            ->withPivot('sort_order')
            ->withTimestamps()
            ->orderBy('product_related_products.sort_order');
    }

    /**
     * Historical stock movements for this product.
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'product_id');
    }

    /**
     * Stock balances across warehouses for this product.
     */
    public function warehouseStocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class, 'product_id');
    }

    /**
     * Stocktake items associated with this product.
     */
    public function stocktakeItems(): HasMany
    {
        return $this->hasMany(StocktakeItem::class, 'product_id');
    }

    /**
     * POS sale items associated with this product.
     */
    public function posSaleItems(): HasMany
    {
        return $this->hasMany(PosSaleItem::class, 'product_id');
    }

    /**
     * POS return items associated with this product.
     */
    public function posReturnItems(): HasMany
    {
        return $this->hasMany(PosReturnItem::class, 'product_id');
    }

    /**
     * Purchase order items associated with this product.
     */
    public function purchaseOrderItems(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class, 'product_id');
    }

    /**
     * Purchase invoice items associated with this product.
     */
    public function purchaseInvoiceItems(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceItem::class, 'product_id');
    }

    /**
     * Storefront order items associated with this product.
     */
    public function storeOrderItems(): HasMany
    {
        return $this->hasMany(StoreOrderItem::class, 'product_id');
    }

    protected static function booted(): void
    {
        static::deleting(function (Product $product): void {
            if ($product->stockMovements()->exists()) {
                throw new \LogicException('Cannot delete product that has historical stock movements.');
            }
            if ($product->stocktakeItems()->exists()) {
                throw new \LogicException('Cannot delete product that has associated stocktake records.');
            }
            if ($product->posSaleItems()->exists()) {
                throw new \LogicException('Cannot delete product that has associated POS sales.');
            }
            if ($product->posReturnItems()->exists()) {
                throw new \LogicException('Cannot delete product that has associated POS returns.');
            }
            if ($product->purchaseOrderItems()->exists()) {
                throw new \LogicException('Cannot delete product that has associated purchase order items.');
            }
            if ($product->purchaseInvoiceItems()->exists()) {
                throw new \LogicException('Cannot delete product that has associated purchase invoice items.');
            }
        });

        static::saved(function (): void {
            app(StoreCatalogFacetsService::class)->clearCache();
        });

        static::deleted(function (): void {
            app(StoreCatalogFacetsService::class)->clearCache();
        });

        static::restored(function (): void {
            app(StoreCatalogFacetsService::class)->clearCache();
        });
    }
}
