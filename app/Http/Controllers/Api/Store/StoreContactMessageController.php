<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\StoreContactMessageRequest;
use App\Http\Requests\Store\UpdateStoreContactMessageRequest;
use App\Models\StoreContactMessage;
use App\Services\Store\StoreContactMessageService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StoreContactMessageController extends Controller
{
    public function __construct(
        protected StoreContactMessageService $contactMessageService,
    ) {}

    /**
     * Public endpoint allowing storefront visitors to submit a contact request.
     */
    public function store(StoreContactMessageRequest $request): JsonResponse
    {
        $message = $this->contactMessageService->submitPublicMessage(
            $request->validated(),
            $request->ip()
        );

        return response()->json([
            'success' => true,
            'message' => __('store.contact_message_sent'),
            'data' => [
                'id' => $message->id,
                'name' => $message->name,
                'created_at' => $message->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * Admin endpoint listing contact messages with pagination and filters.
     */
    public function index(Request $request): JsonResponse
    {
        if (! Gate::any(['governorates.view', 'coupons.view'])) {
            throw new AuthorizationException;
        }

        $paginator = $this->contactMessageService->paginateForAdmin($request->query());

        return response()->json([
            'success' => true,
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'new_count' => $this->contactMessageService->countNew(),
            ],
        ]);
    }

    /**
     * Admin endpoint updating message status and internal notes.
     */
    public function update(UpdateStoreContactMessageRequest $request, StoreContactMessage $contactMessage): JsonResponse
    {
        $updated = $this->contactMessageService->updateStatus(
            $contactMessage,
            $request->validated(),
            $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => __('store.contact_message_updated'),
            'data' => $updated,
        ]);
    }

    /**
     * Admin endpoint deleting a contact message.
     */
    public function destroy(StoreContactMessage $contactMessage): JsonResponse
    {
        if (! Gate::any(['governorates.update', 'coupons.update'])) {
            throw new AuthorizationException;
        }

        $this->contactMessageService->delete($contactMessage);

        return response()->json([
            'success' => true,
            'message' => __('store.contact_message_deleted'),
        ]);
    }
}
