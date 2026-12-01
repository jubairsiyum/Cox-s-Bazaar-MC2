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
    }
}
