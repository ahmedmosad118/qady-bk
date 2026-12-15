<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mail;

use App\Enums\Mail\EmailLogStatus;
use App\Enums\Mail\EmailType;
use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Services\Mail\EmailDeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailLogController extends Controller
{
    public function __construct(
        private readonly EmailDeliveryService $emailDeliveryService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max($request->integer('per_page', 15), 1), 100);
        $status = trim((string) $request->query('status', ''));
        $type = trim((string) $request->query('email_type', ''));
        $recipient = trim((string) $request->query('recipient_email', ''));

        $paginator = EmailLog::query()
            ->when($status !== '' && in_array($status, EmailLogStatus::values(), true), fn ($q) => $q->where('status', $status))
            ->when($type !== '' && in_array($type, EmailType::values(), true), fn ($q) => $q->where('email_type', $type))
            ->when($recipient !== '', fn ($q) => $q->where('recipient_email', 'like', '%'.addcslashes($recipient, '%_\\').'%'))
            ->latest('id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function retry(EmailLog $emailLog): JsonResponse
    {
        $retried = $this->emailDeliveryService->retry($emailLog);

        return response()->json([
            'success' => true,
            'message' => __('store.email_retry_scheduled'),
            'data' => $retried,
        ]);
    }
}
