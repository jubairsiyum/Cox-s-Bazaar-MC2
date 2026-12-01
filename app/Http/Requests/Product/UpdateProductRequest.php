<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use App\Models\Product;
use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('product')) ?? false;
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
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'model' => [
                'required',
                'string',
                'max:100',
                Product::uniqueIdentityRule(
                    $this->filled('brand_id') ? $this->integer('brand_id') : null,
                    $this->input('storage'),
                    $this->input('color'),
                    $this->route('product')?->id,
                ),
            ],
            'name' => ['nullable', 'string', 'max:255'],
            'photo' => ['nullable', 'image:allow_svg', 'mimes:jpg,jpeg,png,webp,svg', 'max:5120'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['file', 'image:allow_svg', 'mimes:jpg,jpeg,png,webp,svg', 'max:5120'],
            'photo_urls' => ['nullable', 'array'],
            'photo_urls.*' => ['nullable', 'url:http,https', 'max:2048'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'barcode' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('products', 'barcode')->whereNull('deleted_at')->ignore($this->route('product')?->id),
            ],
            'storage' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:100'],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'unit' => ['nullable', 'string', 'max:50', Rule::in(Unit::UNITS)],
            'status' => ['nullable', 'in:active,inactive'],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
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
        ];
    }
}
