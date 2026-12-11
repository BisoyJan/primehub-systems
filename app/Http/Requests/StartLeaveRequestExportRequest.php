<?php

namespace App\Http\Requests;

use App\Models\LeaveRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartLeaveRequestExportRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('viewAll', LeaveRequest::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in(['pending', 'upcoming', 'approved', 'denied', 'cancelled', 'has_absence'])],
            'type' => ['nullable', 'string', 'max:255'],
            'period' => ['nullable', 'string', Rule::in(['upcoming', 'past', 'this_month', 'this_week'])],
            'user_id' => ['nullable', 'string', 'max:5000'],
            'employee_name' => ['nullable', 'string', 'max:255'],
            'campaign_department' => ['nullable', 'string', 'max:5000'],
            'cross_year' => ['nullable', 'boolean'],
            'date' => ['nullable', 'date'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.in' => 'The selected status filter is not valid.',
            'period.in' => 'The selected period filter is not valid.',
            'date.date' => 'The date filter must be a valid date.',
        ];
    }
}
