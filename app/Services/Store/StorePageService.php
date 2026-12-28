<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\Store\StorePageSlug;
use App\Services\SettingService;

class StorePageService
{
    public const string SETTING_TYPE = 'store_pages';

    public function __construct(
        protected SettingService $settingService,
    ) {}

    /**
     * Retrieve full storefront pages & contact settings for ERP administration.
     *
     * @return array<string, mixed>
     */
    public function getAdminSettings(): array
    {
        $setting = $this->settingService->getByType(
            self::SETTING_TYPE,
            StorePageDefaults::settings()
        );

        return $this->normalize(is_array($setting->data) ? $setting->data : []);
    }

    /**
     * Retrieve published pages, contact info, and currency note for the public storefront.
     *
     * @return array<string, mixed>
     */
    public function getPublicSettings(): array
    {
        $settings = $this->getAdminSettings();

        $publishedPages = array_values(array_filter(
            $settings['pages'],
            static fn (array $page): bool => (bool) ($page['is_published'] ?? true)
        ));

        return [
            'pricing_currency_note' => $settings['pricing_currency_note'],
            'contact' => $settings['contact'],
            'pages' => $publishedPages,
        ];
    }

    /**
     * Retrieve a single published page by its slug, or null if invalid/unpublished.
     *
     * @return array<string, mixed>|null
     */
    public function getPublicPage(string $slug): ?array
    {
        $enum = StorePageSlug::tryFrom($slug);
        if ($enum === null) {
            return null;
        }

        $settings = $this->getAdminSettings();
        $page = $settings['pages'][$enum->value] ?? null;

        if (! is_array($page) || ! ($page['is_published'] ?? false)) {
            return null;
        }

        return [
            ...$page,
            'pricing_currency_note' => $settings['pricing_currency_note'],
            'contact' => $settings['contact'],
        ];
    }

    /**
     * Persist updated pages content, contact information, and currency note.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function updateSettings(array $validated): array
    {
        $existing = $this->getAdminSettings();
        $now = now()->toIso8601String();

        $incomingPages = is_array($validated['pages'] ?? null) ? $validated['pages'] : [];
        $indexedIncoming = [];
        foreach ($incomingPages as $key => $page) {
            if (! is_array($page)) {
                continue;
            }
            $slug = (string) ($page['slug'] ?? $key);
            $indexedIncoming[$slug] = $page;
        }

        $mergedPages = [];
        foreach (StorePageSlug::cases() as $slugCase) {
            $slug = $slugCase->value;
            $current = $existing['pages'][$slug];
            $incoming = $indexedIncoming[$slug] ?? null;

            if ($incoming === null) {
                $mergedPages[$slug] = $current;

                continue;
            }

            $mergedPages[$slug] = [
                'slug' => $slug,
                'title' => trim((string) ($incoming['title'] ?? $current['title'])),
                'subtitle' => trim((string) ($incoming['subtitle'] ?? '')),
                'content' => trim((string) ($incoming['content'] ?? '')),
                'is_published' => (bool) ($incoming['is_published'] ?? true),
                'updated_at' => $now,
            ];
        }

        $incomingContact = is_array($validated['contact'] ?? null) ? $validated['contact'] : [];
        $mergedContact = [
            'email' => trim((string) ($incomingContact['email'] ?? $existing['contact']['email'])),
            'phone' => trim((string) ($incomingContact['phone'] ?? $existing['contact']['phone'])),
            'whatsapp' => trim((string) ($incomingContact['whatsapp'] ?? $existing['contact']['whatsapp'])),
            'address' => trim((string) ($incomingContact['address'] ?? $existing['contact']['address'])),
            'working_hours' => trim((string) ($incomingContact['working_hours'] ?? $existing['contact']['working_hours'])),
            'map_url' => trim((string) ($incomingContact['map_url'] ?? $existing['contact']['map_url'])),
        ];

        $pricingNote = array_key_exists('pricing_currency_note', $validated)
            ? trim((string) ($validated['pricing_currency_note'] ?? ''))
            : $existing['pricing_currency_note'];

        $setting = $this->settingService->updateByType(self::SETTING_TYPE, [
            'pricing_currency_note' => $pricingNote,
            'contact' => $mergedContact,
            'pages' => $mergedPages,
        ]);

        return $this->normalize(is_array($setting->data) ? $setting->data : []);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        $defaultContact = StorePageDefaults::contact();
        $rawContact = is_array($data['contact'] ?? null) ? $data['contact'] : [];

        $contact = [
            'email' => (string) ($rawContact['email'] ?? $defaultContact['email']),
            'phone' => (string) ($rawContact['phone'] ?? $defaultContact['phone']),
            'whatsapp' => (string) ($rawContact['whatsapp'] ?? $defaultContact['whatsapp']),
            'address' => (string) ($rawContact['address'] ?? $defaultContact['address']),
            'working_hours' => (string) ($rawContact['working_hours'] ?? $defaultContact['working_hours']),
            'map_url' => (string) ($rawContact['map_url'] ?? $defaultContact['map_url']),
        ];

        $defaultPages = StorePageDefaults::pages();
        $rawPages = is_array($data['pages'] ?? null) ? $data['pages'] : [];

        $pages = [];
        foreach (StorePageSlug::cases() as $slugCase) {
            $slug = $slugCase->value;
            $fallback = $defaultPages[$slug];
            $rawPage = is_array($rawPages[$slug] ?? null) ? $rawPages[$slug] : [];

            $pages[$slug] = [
                'slug' => $slug,
                'title' => (string) ($rawPage['title'] ?? $fallback['title']),
                'subtitle' => (string) ($rawPage['subtitle'] ?? $fallback['subtitle']),
                'content' => (string) ($rawPage['content'] ?? $fallback['content']),
                'is_published' => (bool) ($rawPage['is_published'] ?? $fallback['is_published']),
                'updated_at' => isset($rawPage['updated_at']) && is_string($rawPage['updated_at'])
                    ? $rawPage['updated_at']
                    : $fallback['updated_at'],
            ];
        }

        return [
            'pricing_currency_note' => (string) ($data['pricing_currency_note'] ?? StorePageDefaults::DEFAULT_PRICING_CURRENCY_NOTE),
            'contact' => $contact,
            'pages' => $pages,
        ];
    }
}
