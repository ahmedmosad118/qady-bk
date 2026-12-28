<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Enums\Store\StoreContactMessageStatus;
use App\Models\StoreContactMessage;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class StoreContactMessageService
{
    /**
     * Store a new public contact inquiry from the storefront.
     *
     * @param  array<string, mixed>  $data
     */
    public function submitPublicMessage(array $data, ?string $ipAddress = null): StoreContactMessage
    {
        return StoreContactMessage::query()->create([
            'name' => trim((string) $data['name']),
            'email' => isset($data['email']) && trim((string) $data['email']) !== '' ? trim((string) $data['email']) : null,
            'phone' => isset($data['phone']) && trim((string) $data['phone']) !== '' ? trim((string) $data['phone']) : null,
            'subject' => isset($data['subject']) && trim((string) $data['subject']) !== '' ? trim((string) $data['subject']) : null,
            'message' => trim((string) $data['message']),
            'status' => StoreContactMessageStatus::New,
            'ip_address' => $ipAddress,
        ]);
    }

    /**
     * Paginated listing of contact messages for ERP administration.
     *
     * @param  array<string, mixed>  $filters
     */
    public function paginateForAdmin(array $filters): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 15), 1), 100);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));

        $query = StoreContactMessage::query()
            ->with('handler:id,name')
            ->latest('id');

        if ($status !== '' && StoreContactMessageStatus::tryFrom($status) !== null) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($builder) use ($like): void {
                $builder
                    ->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('subject', 'like', $like)
                    ->orWhere('message', 'like', $like);
            });
        }

        return $query->paginate($perPage);
    }

    public function countNew(): int
    {
        return StoreContactMessage::query()
            ->where('status', StoreContactMessageStatus::New)
            ->count();
    }

    /**
     * Update status and/or admin notes for a contact message.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateStatus(StoreContactMessage $message, array $data, ?User $actor = null): StoreContactMessage
    {
        return DB::transaction(function () use ($message, $data, $actor): StoreContactMessage {
            $status = StoreContactMessageStatus::from((string) $data['status']);
            $updates = [
                'status' => $status,
                'handled_by' => $actor?->id ?? $message->handled_by,
            ];

            if (array_key_exists('admin_notes', $data)) {
                $notes = trim((string) ($data['admin_notes'] ?? ''));
                $updates['admin_notes'] = $notes !== '' ? $notes : null;
            }

            if ($status !== StoreContactMessageStatus::New && $message->read_at === null) {
                $updates['read_at'] = now();
            }

            $message->update($updates);

            return $message->fresh(['handler:id,name']);
        });
    }

    public function delete(StoreContactMessage $message): void
    {
        $message->delete();
    }
}
