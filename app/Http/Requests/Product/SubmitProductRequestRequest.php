<?php

declare(strict_types=1);

namespace App\Http\Requests\Product;

use App\Models\Product;
use App\Models\ProductRequest;
use App\Models\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A request for a new product. It checks the same identity and barcode rules
 * against the catalog as the Add Product form, but it does not take IMEI units
 * (stock arrives later through a purchase) and is authorized by the request
 * permission rather than the product-creation permission.
 */
class SubmitProductRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ProductRequest::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'photo' => ['nullable', 'image:allow_svg', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'model' => [
                'nullable',
                'string',
                'max:100',
                Product::uniqueIdentityRule(
                    $this->filled('brand_id') ? $this->integer('brand_id') : null,
                    $this->input('storage'),
                    $this->input('color'),
                ),
            ],
            'barcode' => ['nullable', 'string', 'max:100', Rule::unique('products', 'barcode')->whereNull('deleted_at')],
            'storage' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:100'],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'sale_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
            'quantity' => ['nullable', 'integer', 'min:0'],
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
            'category_id' => 'Category',
            'location_id' => 'Assigned Branch',
            'barcode' => 'Barcode / IMEI',
            'purchase_price' => 'Purchase Price',
            'sale_price' => 'Sale Price',
            'quantity' => 'Quantity',
            'unit' => 'Unit',
        ];
    }
}
