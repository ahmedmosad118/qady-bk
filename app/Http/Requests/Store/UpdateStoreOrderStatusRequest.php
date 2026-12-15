<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Enums\Store\StoreOrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateStoreOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(StoreOrderStatus::values())],
            'notes' => ['nullable', 'string', 'max:1000'],
            'shipping_company_id' => ['sometimes', 'nullable', 'integer', Rule::exists('shipping_companies', 'id')],
            'tracking_number' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }
}
