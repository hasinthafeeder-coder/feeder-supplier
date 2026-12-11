<?php

namespace App\Http\Requests\Employee;

use App\Services\Employee\EmployeeService;
use Feeder\Core\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'phone' => trim((string) $this->input('phone')),
            'nic' => ($nic = trim((string) $this->input('nic', ''))) === '' ? null : $nic,
        ]);
    }

    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => [
                'required',
                'string',
                'max:20',
                Rule::unique('users', 'phone')->whereNull('deleted_at'),
            ],
            'nic' => ['nullable', 'string', 'max:12', Rule::unique('user_profiles', 'nic')],
            'password' => ['required', 'confirmed', Password::defaults()],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'max:191'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $phone = (string) $this->input('phone', '');
            if (
                $phone !== ''
                && ! $validator->errors()->has('phone')
                && User::query()->where('email', sprintf('%s@supplier.local', $phone))->exists()
            ) {
                $validator->errors()->add('phone', 'This phone number is already registered.');
            }

            foreach ((array) $this->input('permissions', []) as $permission) {
                $slug = (string) $permission;
                if (
                    str_starts_with($slug, 'employees.')
                    || in_array($slug, EmployeeService::MANAGEMENT_PERMISSION_SLUGS, true)
                ) {
                    $validator->errors()->add(
                        'permissions',
                        'Employee management permissions cannot be assigned to employees.'
                    );

                    return;
                }
            }
        });
    }

    /**
     * @return array{
     *     first_name: string,
     *     last_name: string,
     *     phone: string,
     *     password: string,
     *     nic: string|null,
     *     permissions: list<string>
     * }
     */
    public function employeePayload(): array
    {
        $validated = $this->validated();

        return [
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'phone' => $validated['phone'],
            'password' => $validated['password'],
            'nic' => $validated['nic'] ?? null,
            'permissions' => array_values($validated['permissions'] ?? []),
        ];
    }
}
