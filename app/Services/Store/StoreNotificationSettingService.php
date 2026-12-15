<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Setting;

class StoreNotificationSettingService
{
    public const SETTING_TYPE = 'store_notifications';

    public function getSettings(): array
    {
        $setting = Setting::query()
            ->where('type', self::SETTING_TYPE)
            ->first();

        $data = is_array($setting?->data) ? $setting->data : [];

        return [
            'order_notification_email' => ! empty($data['order_notification_email'])
                ? strtolower(trim((string) $data['order_notification_email']))
                : null,
        ];
    }

    public function updateSettings(?string $orderNotificationEmail): array
    {
        $normalized = $orderNotificationEmail !== null && trim($orderNotificationEmail) !== ''
            ? strtolower(trim($orderNotificationEmail))
            : null;

        $setting = Setting::query()
            ->where('type', self::SETTING_TYPE)
            ->first();

        $data = is_array($setting?->data) ? $setting->data : [];
        $data['order_notification_email'] = $normalized;

        if ($setting) {
            $setting->update(['data' => $data]);
        } else {
            Setting::query()->create([
                'type' => self::SETTING_TYPE,
                'data' => $data,
            ]);
        }

        return $this->getSettings();
    }

    public function resolveOrderNotificationEmail(): ?string
    {
        return $this->getSettings()['order_notification_email'];
    }
}
