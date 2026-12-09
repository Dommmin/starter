<?php

namespace App\Http\Requests\Admin;

use App\Enums\DashboardWidget;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDashboardLayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'layout' => ['required', 'array', 'max:'.count(DashboardWidget::cases())],
            'layout.*.id' => ['required', 'string', Rule::enum(DashboardWidget::class)],
            'layout.*.visible' => ['required', 'boolean'],
            'layout.*.range' => ['nullable', 'integer', Rule::in(DashboardWidget::RANGES)],
        ];
    }
}
