<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Enums\Store\StoreContactMessageStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateStoreContactMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::any(['governorates.update', 'coupons.update']);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(StoreContactMessageStatus::values())],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
