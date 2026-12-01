<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],
            // Only asked when the email really changes, so a stolen session cannot swap the email silently.
            'current_password' => $this->emailIsChanging()
                ? ['required', 'string', 'current_password']
                : ['nullable'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9]{9,15}$/'],
            'address' => ['nullable', 'string', 'max:500'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'destination_id' => ['nullable', 'integer', 'required_with:destination_label'],
            'destination_label' => ['nullable', 'string', 'max:255', 'required_with:destination_id'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Please enter a valid phone number (9 to 15 digits, optional leading +).',
            'current_password.required' => 'Enter your current password to change your email address.',
            'current_password.current_password' => 'The password you entered is incorrect.',
        ];
    }

    private function emailIsChanging(): bool
    {
        $submitted = mb_strtolower(trim((string) $this->input('email')));
        $current = mb_strtolower((string) $this->user()->email);

        return $submitted !== $current;
    }
}
