<?php

namespace App\Http\Requests\Admin;

use App\Models\Transaction;
use App\Services\TransactionService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $transaction = $this->route('transaction');
        abort_unless($transaction instanceof Transaction && $transaction->transaction_type === Transaction::TYPE_ONLINE, 404);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(TransactionService $service): array
    {
        /** @var Transaction $transaction */
        $transaction = $this->route('transaction');

        return [
            'status' => ['required', Rule::in($service->allowedNextStatuses($transaction))],
        ];
    }
}
