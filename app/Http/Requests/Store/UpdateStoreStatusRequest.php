<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Enums\StoreStatusMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateStoreStatusRequest extends FormRequest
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
            'mode' => ['required', 'string', Rule::in(StoreStatusMode::values())],
            'coming_soon_message' => ['nullable', 'string', 'max:1000'],
            'maintenance_message' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
