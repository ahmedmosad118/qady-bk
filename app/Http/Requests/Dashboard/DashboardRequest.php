<?php

declare(strict_types=1);

namespace App\Http\Requests\Dashboard;

use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DashboardRequest extends FormRequest
{
    public const PRESETS = [
        'today',
        'yesterday',
        'this_week',
        'this_month',
        'previous_month',
        'custom',
    ];

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isSuperAdmin() || $user->can('dashboard.view'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'preset' => ['nullable', 'string', Rule::in(self::PRESETS)],
            'date_from' => ['nullable', 'required_if:preset,custom', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'required_if:preset,custom', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $preset = $this->input('preset', 'this_month');
            if ($preset === 'custom') {
                $from = Carbon::createFromFormat('Y-m-d', (string) $this->input('date_from'));
                $to = Carbon::createFromFormat('Y-m-d', (string) $this->input('date_to'));

                if ($from && $to && $from->diffInDays($to) > 366) {
                    $validator->errors()->add('date_to', (string) __('validation.max.numeric', ['attribute' => 'date_to', 'max' => 366]));
                }
            }
        });
    }
}
