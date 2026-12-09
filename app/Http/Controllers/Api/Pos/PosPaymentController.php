<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Pos;

use App\Http\Controllers\Controller;
use App\Models\PosSale;
use App\Services\Pos\PosPaymentQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PosPaymentController extends Controller
{
    public function __construct(
        protected PosPaymentQueryService $paymentQueryService,
    ) {}

    /**
     * Paginated list of POS payment lines from payment_sales_payment.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PosSale::class);

        $paginated = $this->paymentQueryService->paginatePayments(
            $request->only([
                'search',
                'payment_id',
                'invoice_number',
                'customer_id',
                'payment_method_id',
                'date_from',
                'date_to',
            ]),
            $request->integer('per_page', 15)
        );

        return response()->json([
            'success' => true,
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'from' => $paginated->firstItem() ?? 0,
                'to' => $paginated->lastItem() ?? 0,
            ],
        ]);
    }
}
