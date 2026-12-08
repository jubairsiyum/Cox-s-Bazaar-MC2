<?php

declare(strict_types=1);

namespace App\Http\Requests\Location;

use App\Enums\LocationType;
use App\Services\InvoicePdfService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('location')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('locations', 'code')->whereNull('deleted_at')->ignore($this->route('location')?->id)],
            'type' => ['required', Rule::enum(LocationType::class)],
            'status' => ['nullable', 'in:active,inactive'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:1000'],
            'email' => ['nullable', 'email', 'max:255'],
            'vat_no' => ['nullable', 'string', 'max:50'],
            'invoice_prefix' => ['nullable', 'string', 'max:20', Rule::unique('locations', 'invoice_prefix')->ignore($this->route('location')?->id)],
            'invoice_template' => ['nullable', 'string', Rule::in(array_keys(InvoicePdfService::templateOptions()))],
            'invoice_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'remove_invoice_logo' => ['nullable', 'boolean'],
            'primary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'invoice_tagline' => ['nullable', 'string', 'max:120'],
            'invoice_sr_mobiles' => ['nullable', 'string', 'max:160'],
            'footer_note' => ['nullable', 'string', 'max:500'],
            'terms' => ['nullable', 'string', 'max:1000'],
            'bank_info' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'Location Name',
            'code' => 'Location Code',
            'type' => 'Type',
            'status' => 'Status',
            'address' => 'Address',
            'phone' => 'Phone',
            'note' => 'Note',
        ];
    }
}
