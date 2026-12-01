<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use App\Services\ProductUnitService;
use Illuminate\Foundation\Http\FormRequest;

class StoreProductImeisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('product')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['imeis' => ProductUnitService::normalizeRows($this->input('imeis'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'imeis' => ['required', 'array', 'min:1'],
            'imeis.*.imei_1' => ['nullable', 'string', 'digits_between:8,20'],
            'imeis.*.imei_2' => ['nullable', 'string', 'digits_between:8,20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'location_id' => 'Branch',
            'imeis' => 'IMEI units',
            'imeis.*.imei_1' => 'IMEI 1',
            'imeis.*.imei_2' => 'IMEI 2',
        ];
    }
}
