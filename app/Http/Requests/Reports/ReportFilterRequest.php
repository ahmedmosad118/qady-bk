<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Http\Requests\Dashboard\DashboardRequest;
use App\Services\Reports\SalesReportService;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'preset' => ['nullable', 'string', Rule::in(DashboardRequest::PRESETS)],
            'date_from' => ['nullable', 'required_if:preset,custom', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'required_if:preset,custom', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'group_by' => ['nullable', 'string', Rule::in(SalesReportService::GROUP_BY_OPTIONS)],
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'stock_status' => ['nullable', 'string', Rule::in(['all', 'in_stock', 'low_stock', 'out_of_stock'])],
            'cashier_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', 'string', Rule::in(['all', 'open', 'closed'])],
            'account_id' => ['nullable', 'integer', 'min:1'],
            'hide_zero' => ['nullable', 'boolean'],
            'search' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'locale' => ['nullable', 'string', Rule::in(['ar', 'en'])],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->input('preset', 'this_month') === 'custom') {
                $from = Carbon::createFromFormat('Y-m-d', (string) $this->input('date_from'));
                $to = Carbon::createFromFormat('Y-m-d', (string) $this->input('date_to'));

                if ($from && $to && $from->diffInDays($to) > 731) {
                    $validator->errors()->add('date_to', (string) __('validation.max.numeric', ['attribute' => 'date_to', 'max' => 731]));
                }
            }
        });
    }
}
