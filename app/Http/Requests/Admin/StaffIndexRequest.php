<?php

namespace App\Http\Requests\Admin;

use App\Services\StaffService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StaffIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(StaffService $staffService): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'role_id' => ['nullable', Rule::in($staffService->roles()->pluck('id')->all())],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ];
    }
}
