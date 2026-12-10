<?php

namespace App\Http\Requests\Admin;

class RejectCancellationRequest extends ApproveCancellationRequest
{
    public function rules(): array
    {
        return [
            'decision_note' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['decision_note.required' => 'Write a note for the cashier when you reject a request.'];
    }
}
