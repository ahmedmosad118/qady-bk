<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Store\StoreHomeSectionCollectionSource;
use App\Enums\Store\StoreHomeSectionLinkSource;
use App\Enums\Store\StoreHomeSectionMediaType;
use App\Enums\Store\StoreHomeSectionType;
use App\Models\StoreHomeSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoreHomeSection>
 */
class StoreHomeSectionFactory extends Factory
{
    protected $model = StoreHomeSection::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'section_type' => StoreHomeSectionType::ProductCollection,
            'title' => fake()->words(3, true),
            'subtitle' => null,
            'headline' => null,
            'cta_label' => null,
            'media_type' => StoreHomeSectionMediaType::Image,
            'link_source' => null,
            'link_category_id' => null,
            'link_url' => null,
            'collection_source' => StoreHomeSectionCollectionSource::Manual,
            'items_limit' => 8,
            'enable_category_filter' => false,
            'is_enabled' => true,
            'sort_order' => 0,
        ];
    }

    public function promoBanner(): static
    {
        return $this->state(fn (array $attributes) => [
            'section_type' => StoreHomeSectionType::PromoBanner,
            'headline' => 'موسوعات القانون المصري ٢٠٢٦',
            'cta_label' => 'تسوق الآن',
            'media_type' => StoreHomeSectionMediaType::Image,
            'link_source' => StoreHomeSectionLinkSource::Catalog,
        ]);
    }

    public function productCollection(
        StoreHomeSectionCollectionSource $source = StoreHomeSectionCollectionSource::Manual,
        bool $withCategoryFilter = false,
    ): static {
        return $this->state(fn (array $attributes) => [
            'section_type' => StoreHomeSectionType::ProductCollection,
            'collection_source' => $source,
            'enable_category_filter' => $withCategoryFilter,
        ]);
    }
}
