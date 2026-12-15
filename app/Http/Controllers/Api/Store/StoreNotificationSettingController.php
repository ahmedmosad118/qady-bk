<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\UpdateStoreNotificationSettingsRequest;
use App\Services\Store\StoreNotificationSettingService;
use Illuminate\Http\JsonResponse;

class StoreNotificationSettingController extends Controller
{
    public function __construct(
        private readonly StoreNotificationSettingService $service,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->service->getSettings(),
        ]);
    }

    public function update(UpdateStoreNotificationSettingsRequest $request): JsonResponse
    {
        $updated = $this->service->updateSettings($request->validated('order_notification_email'));

        return response()->json([
            'success' => true,
            'message' => __('store.notification_settings_updated'),
            'data' => $updated,
        ]);
    }
}
