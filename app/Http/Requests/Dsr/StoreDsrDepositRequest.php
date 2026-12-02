<?php

namespace App\Http\Requests\Dsr;

use App\Models\AccountTransfer;
use App\Models\CustomerCollection;
use App\Models\DsrCashDeposit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreDsrDepositRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('dsr-deposits.submit')
            || $this->user()?->can('dsr-settlements.manage')
            || false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'account_id' => ['required', 'integer', 'exists:accounts,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'deposit_date' => ['required', 'date'],
            'reference_no' => ['required', 'string', 'max:100', 'unique:dsr_cash_deposits,reference_no', 'unique:customer_collections,reference_no'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $dsr = $this->route('dsr');
            $reference = trim((string) $this->input('reference_no'));
            if ($reference !== '' && DsrCashDeposit::query()->where('reference_no', $reference)->exists()) {
                $validator->errors()->add('reference_no', 'This deposit reference has already been used.');
            }
            if ($reference !== '' && CustomerCollection::query()->where('reference_no', $reference)->exists()) {
                $validator->errors()->add('reference_no', 'This reference is already used by a collection.');
            }
            if ($reference !== '' && AccountTransfer::query()->where('reference_no', $reference)->exists()) {
                $validator->errors()->add('reference_no', 'This reference is already used by an account transfer.');
            }
        }];
    }
}
