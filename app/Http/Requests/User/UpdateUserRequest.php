<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Enums\UserStatus;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UpdateUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        /** @var User|null $target */
        $target = $this->route('user');

        return $target instanceof User && ($this->user()?->can('update', $target) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'status' => ['required', new Enum(UserStatus::class)],
            'branch_id' => ['nullable', 'integer', Rule::exists('locations', 'id')],
            'roles' => ['nullable', 'array'],
            'roles.*' => [
                'string',
                'distinct',
                Rule::exists('roles', 'name'),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === 'Super Admin' && ! ($this->user()?->isSuperAdmin() ?? false)) {
                        $fail('Only a Super Admin may assign the Super Admin role.');
                    }
                },
            ],
            'is_dsr' => ['nullable', 'boolean'],
            'settlement_frequency' => ['nullable', 'required_if:is_dsr,1', Rule::in(['daily', 'weekly', 'custom'])],
            'custom_settlement_frequency' => ['nullable', 'required_if:settlement_frequency,custom', 'string', 'max:100'],
            'territory' => ['nullable', 'string', 'max:150'],
            'joined_at' => ['nullable', 'date'],
            'representative_address' => ['nullable', 'string', 'max:1000'],
            'profile_note' => ['nullable', 'string', 'max:2000'],
            'retailer_ids' => ['nullable', 'array'],
            'retailer_ids.*' => ['integer', 'distinct', Rule::exists('retailers', 'id')->where(fn ($query) => $query->where('status', 'active'))],
            'brand_ids' => ['nullable', 'array'],
            'brand_ids.*' => ['integer', 'distinct', Rule::exists('brands', 'id')->whereNull('deleted_at')],
        ];
    }

    public function messages(): array
    {
        return [
            'settlement_frequency.required_if' => 'Choose a settlement frequency when DSR user is enabled.',
            'settlement_frequency.in' => 'Settlement frequency must be daily, weekly, or custom.',
            'custom_settlement_frequency.required_if' => 'Describe the custom settlement schedule, for example: Every 10 days or Month-end.',
            'custom_settlement_frequency.max' => 'The custom settlement schedule cannot exceed 100 characters.',
            'retailer_ids.array' => 'Assigned retailers must be selected from the retailer list.',
            'retailer_ids.*.distinct' => 'A retailer cannot be selected more than once.',
            'retailer_ids.*.exists' => 'One of the selected retailers no longer exists or is inactive.',
            'status.dsr' => 'A DSR user must have an active account status.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var User $user */
            $user = $this->route('user');
            $actor = $this->user();

            if ($actor === null || $actor->isSuperAdmin() || ! $actor->is($user) || ! $this->has('roles')) {
                return;
            }

            $currentRoles = $user->roles->pluck('name')->sort()->values()->all();
            $requestedRoles = collect((array) $this->input('roles', []))
                ->map(fn ($role): string => (string) $role)
                ->sort()
                ->values()
                ->all();

            if ($currentRoles !== $requestedRoles) {
                $validator->errors()->add('roles', 'You cannot modify your own roles.');
            }
        });

        $validator->after(function (Validator $validator): void {
            $roles = collect($this->input('roles', []));
            $isFieldRepresentative = $roles->intersect(['DSR', 'SR'])->isNotEmpty();

            if (! $isFieldRepresentative) {
                return;
            }

            if ($this->input('status') !== UserStatus::Active->value) {
                $validator->errors()->add('status', 'An SR or DSR user must have an active account status.');
            }

            if (blank($this->input('branch_id'))) {
                $validator->errors()->add('branch_id', 'Assign an operating branch or warehouse to every SR or DSR user.');
            }

            // A DSR defaults to weekly settlement; an SR defaults to daily.
        });
    }

    protected function prepareForValidation(): void
    {
        $roles = collect($this->input('roles', []));
        $this->merge(['is_dsr' => $roles->contains('DSR')]);
    }
}
