<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Enums\Store\StoreHomeSectionCollectionSource;
use App\Enums\Store\StoreHomeSectionLinkSource;
use App\Enums\Store\StoreHomeSectionMediaType;
use App\Enums\Store\StoreHomeSectionType;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\StoreHomeSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreHomeSectionRequest extends FormRequest
{
    public const int MAX_IMAGE_KB = 8192;

    public const int MAX_VIDEO_KB = 51200;

    public function authorize(): bool
    {
        return Gate::any(['governorates.update', 'coupons.update']);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'section_type' => ['required', 'string', Rule::in(StoreHomeSectionType::values())],
            'title' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:5000'],
            'headline' => ['nullable', 'string', 'max:255'],
            'cta_label' => ['nullable', 'string', 'max:100'],
            'media_type' => ['sometimes', 'string', Rule::in(StoreHomeSectionMediaType::values())],
            'link_source' => ['nullable', 'string', Rule::in(StoreHomeSectionLinkSource::values())],
            'link_category_id' => [
                'nullable',
                'integer',
                Rule::requiredIf(
                    fn (): bool => in_array(
                        $this->input('section_type'),
                        [StoreHomeSectionType::PromoBanner->value, StoreHomeSectionType::AboutLibrary->value],
                        true
                    ) && $this->input('link_source') === StoreHomeSectionLinkSource::Category->value
                ),
                Rule::exists(ProductCategory::class, 'id'),
            ],
            'link_url' => [
                'nullable',
                'string',
                'max:500',
                Rule::requiredIf(
                    fn (): bool => in_array(
                        $this->input('section_type'),
                        [StoreHomeSectionType::PromoBanner->value, StoreHomeSectionType::AboutLibrary->value],
                        true
                    ) && $this->input('link_source') === StoreHomeSectionLinkSource::CustomUrl->value
                ),
            ],
            'collection_source' => ['sometimes', 'string', Rule::in(StoreHomeSectionCollectionSource::values())],
            'items_limit' => ['sometimes', 'integer', 'min:2', 'max:24'],
            'enable_category_filter' => ['sometimes', 'boolean'],
            'is_enabled' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => ['integer', Rule::exists(ProductCategory::class, 'id')],
            'sync_categories' => ['sometimes', 'boolean'],
            'product_ids' => ['sometimes', 'array'],
            'product_ids.*' => ['integer', Rule::exists(Product::class, 'id')],
            'sync_products' => ['sometimes', 'boolean'],
            'banner_image' => [
                'nullable',
                'file',
                'mimetypes:'.implode(',', StoreHomeSection::IMAGE_MIME_TYPES),
                'max:'.self::MAX_IMAGE_KB,
            ],
            'banner_video' => [
                'nullable',
                'file',
                'mimetypes:'.implode(',', StoreHomeSection::VIDEO_MIME_TYPES),
                'max:'.self::MAX_VIDEO_KB,
            ],
            'remove_banner_image' => ['sometimes', 'boolean'],
            'remove_banner_video' => ['sometimes', 'boolean'],
        ];
    }
}
