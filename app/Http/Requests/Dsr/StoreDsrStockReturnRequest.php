<?php

namespace App\Http\Requests\Dsr;

use App\Models\DsrProfile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreDsrStockReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        $profile = $this->route('dsr');
        $user = $this->user();
        if (! $profile instanceof DsrProfile || $user === null) {
            return false;
        }

        return ($user->can('dsr-sales.manage') && $user->id === $profile->user_id)
            || $user->can('dsr.manage')
            || $user->can('dsr-stock.manage');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'submission_key' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.unit_id' => ['required', 'integer', 'distinct', 'exists:units,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
