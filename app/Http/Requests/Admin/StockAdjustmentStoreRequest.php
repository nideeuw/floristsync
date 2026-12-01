<?php

namespace App\Http\Requests\Admin;

use App\Models\Stock;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockAdjustmentStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', Rule::exists('products', 'id')->where('is_active', true)],
            'change' => ['required', 'integer', 'between:-100000,100000', 'not_in:0'],
            'reason' => [
                Rule::requiredIf(fn () => (int) $this->input('change') < 0),
                'nullable',
                Rule::in(array_keys(Stock::REASONS)),
            ],
            'notes' => ['required', 'string', 'max:200'],
        ];
    }
}
