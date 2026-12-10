<?php

declare(strict_types=1);

namespace App\Http\Requests\Governorate;

use App\Models\Governorate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateGovernorateRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Governorate|null $governorate */
        $governorate = $this->route('governorate');

        return $governorate !== null && Gate::allows('update', $governorate);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Governorate|null $governorate */
        $governorate = $this->route('governorate');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('governorates', 'name')->ignore($governorate?->id)->whereNull('deleted_at')],
            'name_en' => ['nullable', 'string', 'max:100'],
            'shipping_fee' => ['sometimes', 'required', 'numeric', 'min:0', 'max:999999.99'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
