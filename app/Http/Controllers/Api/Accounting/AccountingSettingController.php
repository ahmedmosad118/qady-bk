<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Accounting\UpdateAccountingSettingRequest;
use App\Models\Setting;
use App\Services\Accounting\AccountingSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;

class AccountingSettingController extends Controller implements HasMiddleware
{
    public function __construct(
        protected AccountingSettingService $accountingSettingService,
    ) {}

    /**
     * @return array<int, Middleware>
     */
    public static function middleware(): array
    {
        return [
            new Middleware('can:accounting.settings.update', only: ['update']),
        ];
    }

    /**
     * Display current accounting settings, key definitions, and compatible accounts per key.
     */
    public function show(): JsonResponse
    {
        Gate::authorize('accounting.settings.view');

        $setting = $this->accountingSettingService->getSettings();

        return response()->json([
            'success' => true,
            'data' => $this->formatSettingsPayload($setting),
        ]);
    }

    /**
     * Update accounting settings.
     */
    public function update(UpdateAccountingSettingRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $setting = $this->accountingSettingService->updateSettings($validated['settings']);

        return response()->json([
            'success' => true,
            'message' => __('accounting.messages.settings_updated'),
            'data' => $this->formatSettingsPayload($setting),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatSettingsPayload(Setting $setting): array
    {
        return [
            'id' => $setting->id,
            'type' => $setting->type,
            'data' => $setting->data,
            'expenses_treatment' => $this->accountingSettingService->resolveExpensesTreatment()->value,
            'default_purchase_journal_id' => $this->accountingSettingService->resolveDefaultPurchaseJournalId(),
            'purchase_journals' => $this->accountingSettingService->getPurchaseJournals(),
            'pos_sales_journal_id' => $this->accountingSettingService->resolvePosSalesJournalId(),
            'sales_journals' => $this->accountingSettingService->getSalesJournals(),
            'store_sales_journal_id' => $this->accountingSettingService->resolveStoreSalesJournalId(),
            'shipping_collection_journal_id' => $this->accountingSettingService->resolveShippingCollectionJournalId(),
            'misc_journals' => $this->accountingSettingService->getMiscellaneousJournals(),
            'items' => $this->accountingSettingService->getStructuredSettings(),
            'pos_items' => $this->accountingSettingService->getPosStructuredSettings(),
            'shipping_items' => $this->accountingSettingService->getShippingStructuredSettings(),
            'compatible_accounts' => $this->accountingSettingService->getCompatibleAccountsByKey(),
        ];
    }
}
