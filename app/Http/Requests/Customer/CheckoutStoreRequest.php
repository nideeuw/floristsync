<?php

namespace App\Http\Requests\Customer;

use App\Services\DeliveryScheduleService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CheckoutStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(DeliveryScheduleService $schedule): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9]{9,15}$/'],
            'email' => ['nullable', 'email', 'max:150'],
            'fulfillment' => ['required', 'in:pickup,delivery'],
            'address' => ['required_if:fulfillment,delivery', 'nullable', 'string', 'max:500'],
            'destination_id' => ['required_if:fulfillment,delivery', 'nullable', 'integer', 'min:1'],
            'courier' => ['required_if:fulfillment,delivery', 'nullable', 'in:jne,tiki,pos,sicepat,jnt'],
            'service' => ['required_if:fulfillment,delivery', 'nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:500'],
            'selected' => ['nullable', 'array'],
            'selected.*' => ['integer', 'distinct', 'exists:products,id'],
            ...$schedule->rules($this->string('delivery_slot')->toString()),
        ];
    }

    /**
     * Clear English messages for the checkout form (shown next to each field and in the top summary).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Please enter your full name.',
            'name.max' => 'The name cannot be longer than 100 characters.',
            'phone.required' => 'Please enter your phone number.',
            'phone.regex' => 'Please enter a valid phone number (9 to 15 digits, optional leading +).',
            'email.email' => 'Please enter a valid email address.',
            'email.max' => 'The email cannot be longer than 150 characters.',
            'fulfillment.required' => 'Please choose pickup or delivery.',
            'fulfillment.in' => 'Please choose pickup or delivery.',
            'address.required_if' => 'Please enter your full delivery address.',
            'address.max' => 'The address cannot be longer than 500 characters.',
            'destination_id.required_if' => 'Please pick your city or district from the list.',
            'destination_id.integer' => 'Please pick your city or district from the list.',
            'destination_id.min' => 'Please pick your city or district from the list.',
            'courier.required_if' => 'Please choose a courier and a service.',
            'courier.in' => 'Please choose a valid courier.',
            'service.required_if' => 'Please choose a courier and a service.',
            'service.max' => 'Please choose a courier and a service.',
            'notes.max' => 'The note cannot be longer than 500 characters.',
            'selected.array' => 'Invalid product selection.',
            'selected.*.integer' => 'Invalid product selection.',
            'selected.*.distinct' => 'Duplicate products are not allowed in selection.',
            'selected.*.exists' => 'One or more selected products do not exist.',
        ];
    }
}
