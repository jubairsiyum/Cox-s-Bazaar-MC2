<?php

namespace App\Http\Requests\Retailer;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use App\Models\Retailer;
use Illuminate\Validation\Rule;

class UpdateRetailerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['mobile' => preg_replace('/[\s-]+/', '', (string) $this->input('mobile'))]);
    }

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $retailer = $this->route('retailer');
        return $retailer instanceof Retailer && ($this->user()?->can('update', $retailer) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:255'], 'mobile' => ['required', 'regex:/^(?:0|\+?880)1[3-9]\d{8}$/'], 'email' => ['nullable', 'email', 'max:255'], 'address' => ['nullable', 'string', 'max:1000'], 'city' => ['nullable', 'string', 'max:100'], 'postcode' => ['nullable', 'string', 'max:20'], 'note' => ['nullable', 'string', 'max:2000'], 'route_note' => ['nullable', 'string', 'max:1000'], 'is_provisional' => ['required', 'boolean'], 'status' => ['required', Rule::in(['active', 'inactive'])]];
    }

    public function messages(): array
    {
        return ['mobile.regex' => 'Enter a valid Bangladesh mobile number, for example 017XXXXXXXX or +8801XXXXXXXXX.'];
    }
}
