<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\StoreStatusMode;
use App\Services\SettingService;

class StoreStatusService
{
    public const SETTING_TYPE = 'store_status';

    public function __construct(
        protected SettingService $settingService,
    ) {}

    /**
     * Retrieve full store status settings for administration.
     *
     * @return array{mode: string, coming_soon_message: string, maintenance_message: string}
     */
    public function getSettings(): array
    {
        $setting = $this->settingService->getByType(self::SETTING_TYPE, $this->defaults());

        return $this->normalize(is_array($setting->data) ? $setting->data : []);
    }

    /**
     * Retrieve public store status and active message for the storefront.
     *
     * @return array{mode: string, message: string}
     */
    public function getPublicStatus(): array
    {
        $settings = $this->getSettings();
        $mode = StoreStatusMode::tryFrom($settings['mode']) ?? StoreStatusMode::Live;

        $message = match ($mode) {
            StoreStatusMode::ComingSoon => $settings['coming_soon_message'],
            StoreStatusMode::Maintenance => $settings['maintenance_message'],
            StoreStatusMode::Live => '',
        };

        return [
            'mode' => $mode->value,
            'message' => $message,
        ];
    }

    /**
     * Update store status settings.
     *
     * @param  array{mode: string, coming_soon_message?: string|null, maintenance_message?: string|null}  $data
     * @return array{mode: string, coming_soon_message: string, maintenance_message: string}
     */
    public function updateSettings(array $data): array
    {
        $payload = [
            'mode' => $data['mode'],
            'coming_soon_message' => trim((string) ($data['coming_soon_message'] ?? '')),
            'maintenance_message' => trim((string) ($data['maintenance_message'] ?? '')),
        ];

        $setting = $this->settingService->updateByType(self::SETTING_TYPE, $payload);

        return $this->normalize(is_array($setting->data) ? $setting->data : []);
    }

    /**
     * @return array{mode: string, coming_soon_message: string, maintenance_message: string}
     */
    private function defaults(): array
    {
        return [
            'mode' => StoreStatusMode::Live->value,
            'coming_soon_message' => '',
            'maintenance_message' => '',
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{mode: string, coming_soon_message: string, maintenance_message: string}
     */
    private function normalize(array $data): array
    {
        $mode = StoreStatusMode::tryFrom((string) ($data['mode'] ?? '')) ?? StoreStatusMode::Live;

        return [
            'mode' => $mode->value,
            'coming_soon_message' => (string) ($data['coming_soon_message'] ?? ''),
            'maintenance_message' => (string) ($data['maintenance_message'] ?? ''),
        ];
    }
}
