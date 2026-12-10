<?php

declare(strict_types=1);

namespace App\Http\Requests\Coupon;

use App\Enums\DiscountType;
use App\Models\Coupon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateCouponRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Coupon|null $coupon */
        $coupon = $this->route('coupon');

        return $coupon !== null && Gate::allows('update', $coupon);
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
        /** @var Coupon|null $coupon */
        $coupon = $this->route('coupon');
        $effectiveType = $this->input('discount_type', $coupon?->discount_type?->value);
        $maxValue = $effectiveType === DiscountType::PERCENTAGE->value ? 100 : 999999.99;

        return [
            'code' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('coupons', 'code')->ignore($coupon?->id)->whereNull('deleted_at')],
            'name' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'discount_type' => ['sometimes', 'required', Rule::in(DiscountType::values())],
            'discount_value' => ['sometimes', 'required', 'numeric', 'gt:0', "max:{$maxValue}"],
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
