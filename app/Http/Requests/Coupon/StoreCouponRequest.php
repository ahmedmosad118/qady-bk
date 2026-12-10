<?php

declare(strict_types=1);

namespace App\Http\Requests\Coupon;

use App\Enums\DiscountType;
use App\Models\Coupon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Coupon::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code') && is_string($this->code)) {
            $this->merge(['code' => strtoupper(trim($this->code))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxValue = $this->input('discount_type') === DiscountType::PERCENTAGE->value ? 100 : 999999.99;

        return [
            'code' => ['required', 'string', 'max:50', Rule::unique('coupons', 'code')->whereNull('deleted_at')],
            'name' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'discount_type' => ['required', Rule::in(DiscountType::values())],
            'discount_value' => ['required', 'numeric', 'gt:0', "max:{$maxValue}"],
            'min_order_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999.99'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'usage_limit_per_customer' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
