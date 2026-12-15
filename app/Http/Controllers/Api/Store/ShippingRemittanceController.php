<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Enums\Store\ShippingDeductionReason;
use App\Enums\Store\ShippingRemittanceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Store\ReverseShippingRemittanceRequest;
use App\Http\Requests\Store\StoreShippingRemittanceRequest;
use App\Models\ShippingRemittance;
use App\Models\ShippingRemittanceDeduction;
use App\Models\ShippingRemittanceItem;
use App\Models\User;
use App\Services\Store\ShippingRemittanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShippingRemittanceController extends Controller
{
    public function __construct(
        private readonly ShippingRemittanceService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->service->paginate(
            filters: $request->only(['search', 'shipping_company_id', 'status', 'date_from', 'date_to']),
            perPage: $request->integer('per_page', 15),
        );

        return response()->json([
            'success' => true,
            'data' => collect($paginator->items())->map(fn (ShippingRemittance $r): array => $this->presentRemittance($r))->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function eligibleOrders(Request $request): JsonResponse
    {
        $companyId = $request->integer('shipping_company_id');
        if ($companyId <= 0) {
            return response()->json([
                'success' => true,
                'data' => [],
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $this->service->eligibleOrders($companyId, (string) $request->query('search', '')),
        ]);
    }

    public function store(StoreShippingRemittanceRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $remittance = $this->service->create($request->validated(), $user);

        return response()->json([
            'success' => true,
            'message' => __('store.remittance_created'),
            'data' => $this->presentRemittance($remittance),
        ], 201);
    }

    public function show(ShippingRemittance $shippingRemittance): JsonResponse
    {
        $details = $this->service->getDetails($shippingRemittance);

        return response()->json([
            'success' => true,
            'data' => $this->presentRemittance($details),
        ]);
    }

    public function reverse(ReverseShippingRemittanceRequest $request, ShippingRemittance $shippingRemittance): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reversed = $this->service->reverse($shippingRemittance, $request->validated('reason'), $user);

        return response()->json([
            'success' => true,
            'message' => __('store.remittance_reversed'),
            'data' => $this->presentRemittance($reversed),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRemittance(ShippingRemittance $remittance): array
    {
        return [
            'id' => $remittance->id,
            'remittance_number' => $remittance->remittance_number,
            'shipping_company_id' => $remittance->shipping_company_id,
            'shipping_company' => $remittance->shippingCompany ? [
                'id' => $remittance->shippingCompany->id,
                'name' => $remittance->shippingCompany->name,
                'code' => $remittance->shippingCompany->code,
            ] : null,
            'payment_method_id' => $remittance->payment_method_id,
            'payment_method' => $remittance->paymentMethod ? [
                'id' => $remittance->paymentMethod->id,
                'name' => $remittance->paymentMethod->name,
                'type' => $remittance->paymentMethod->type?->value,
            ] : null,
            'remittance_date' => $remittance->remittance_date?->toDateString(),
            'reference_number' => $remittance->reference_number,
            'gross_settled_amount' => (float) $remittance->gross_settled_amount,
            'net_received_amount' => (float) $remittance->net_received_amount,
            'total_deductions_amount' => (float) $remittance->total_deductions_amount,
            'status' => $remittance->status instanceof ShippingRemittanceStatus ? $remittance->status->value : $remittance->status,
            'notes' => $remittance->notes,
            'items_count' => $remittance->items_count ?? ($remittance->relationLoaded('items') ? $remittance->items->count() : 0),
            'created_by_name' => $remittance->createdBy?->name,
            'reversed_by_name' => $remittance->reversedBy?->name,
            'reversed_at' => $remittance->reversed_at?->toIso8601String(),
            'reversal_reason' => $remittance->reversal_reason,
            'created_at' => $remittance->created_at?->toIso8601String(),
            'items' => $remittance->relationLoaded('items')
                ? $remittance->items->map(static fn (ShippingRemittanceItem $item): array => [
                    'id' => $item->id,
                    'store_order_id' => $item->store_order_id,
                    'order_number' => $item->order?->order_number,
                    'customer_name' => $item->order?->customer_name,
                    'order_total' => $item->order ? (float) $item->order->total : null,
                    'received_amount' => (float) $item->received_amount,
                    'deducted_amount' => (float) $item->deducted_amount,
                    'settled_amount' => (float) $item->settled_amount,
                    'flag_reconciliation' => (bool) $item->flag_reconciliation,
                    'notes' => $item->notes,
                ])->values()
                : [],
            'deductions' => $remittance->relationLoaded('deductions')
                ? $remittance->deductions->map(static fn (ShippingRemittanceDeduction $d): array => [
                    'id' => $d->id,
                    'store_order_id' => $d->store_order_id,
                    'order_number' => $d->order?->order_number,
                    'reason' => $d->reason instanceof ShippingDeductionReason ? $d->reason->value : $d->reason,
                    'amount' => (float) $d->amount,
                    'expense_account_id' => $d->expense_account_id,
                    'expense_account_name' => $d->expenseAccount?->name,
                    'description' => $d->description,
                    'is_approved' => (bool) $d->is_approved,
                ])->values()
                : [],
            'journal_entries' => $remittance->relationLoaded('journalEntries')
                ? $remittance->journalEntries->map(static fn ($je): array => [
                    'id' => $je->id,
                    'entry_number' => $je->entry_number,
                    'entry_date' => $je->entry_date?->toDateString(),
                    'source_sub_type' => $je->source_sub_type,
                    'status' => is_object($je->status) ? $je->status->value : $je->status,
                ])->values()
                : [],
        ];
    }
}
