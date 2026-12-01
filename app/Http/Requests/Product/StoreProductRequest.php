<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use App\Models\Product;
use App\Models\Unit;
use App\Services\ProductUnitService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Product::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('photo_urls'))) {
            $this->merge(['photo_urls' => array_values(array_filter(
                array_map(fn (mixed $url): string => trim((string) $url), $this->input('photo_urls')),
                fn (string $url): bool => $url !== '',
            ))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255'],
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'model' => ['required', 'string', 'max:100'],
            'photo' => ['nullable', 'image:allow_svg', 'mimes:jpg,jpeg,png,webp,svg', 'max:5120'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['file', 'image:allow_svg', 'mimes:jpg,jpeg,png,webp,svg', 'max:5120'],
            'photo_urls' => ['nullable', 'array'],
            'photo_urls.*' => ['nullable', 'url:http,https', 'max:2048'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('products', 'barcode')->whereNull('deleted_at')],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'unit' => ['nullable', 'string', 'max:50', Rule::in(Unit::UNITS)],
            'status' => ['required', 'in:active,inactive'],
            'note' => ['nullable', 'string', 'max:1000'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*' => ['array'],
            'variants.*.storage' => ['nullable', 'string', 'max:100'],
            'variants.*.color' => ['nullable', 'string', 'max:100'],
            'variants.*.imei_1' => ['nullable', 'string', 'max:30'],
            'variants.*.imei_2' => ['nullable', 'string', 'max:30'],
        ];
    }

    /**
     * Each variant card needs at least one well-formed IMEI, and no IMEI may
     * appear twice anywhere in the submission.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $rows = ProductUnitService::normalizeRows($this->input('variants', []));
            $seenImeis = [];

            foreach ($rows as $index => $row) {
                if ($row['imei_1'] === null && $row['imei_2'] === null) {
                    $validator->errors()->add("variants.{$index}.imei_1", 'Enter IMEI 1 or IMEI 2 for this unit.');

                    continue;
                }

                foreach (['imei_1', 'imei_2'] as $field) {
                    $imei = $row[$field];

                    if ($imei === null) {
                        continue;
                    }

                    if (preg_match('/^\d{8,20}$/', $imei) !== 1) {
                        $validator->errors()->add("variants.{$index}.{$field}", 'An IMEI must be 8 to 20 digits.');
                    } elseif (isset($seenImeis[$imei])) {
                        $validator->errors()->add("variants.{$index}.{$field}", 'This IMEI is already listed.');
                    } else {
                        $seenImeis[$imei] = true;
                    }
                }
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'Product Name',
            'photo' => 'Photo',
            'brand_id' => 'Brand',
            'model' => 'Model',
            'category_id' => 'Category',
            'location_id' => 'Assigned Branch',
            'barcode' => 'Barcode / IMEI',
            'purchase_price' => 'Purchase Price',
            'sale_price' => 'Sale Price',
            'unit' => 'Unit',
            'status' => 'Status',
            'note' => 'Note',
            'variants' => 'Variants',
            'variants.*.storage' => 'Storage',
            'variants.*.color' => 'Color',
            'variants.*.imei_1' => 'IMEI 1',
            'variants.*.imei_2' => 'IMEI 2',
        ];
    }
}
