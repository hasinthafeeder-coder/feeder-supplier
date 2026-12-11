<?php

namespace App\Http\Requests\Employee;

use Feeder\Core\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UpdateEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $password = $this->input('password');
        if ($password === null || (is_string($password) && trim($password) === '')) {
            $this->merge([
                'password' => null,
                'password_confirmation' => null,
            ]);
        }

        $this->merge([
            'first_name' => trim((string) $this->input('first_name')),
            'last_name' => trim((string) $this->input('last_name')),
            'phone' => trim((string) $this->input('phone')),
            'nic' => ($nic = trim((string) $this->input('nic', ''))) === '' ? null : $nic,
        ]);
    }

    public function rules(): array
    {
        $employeeUserId = $this->routeEmployee()?->id;
        $employeeProfileId = $this->routeEmployee()?->profile?->id;

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => [
                'required',
                'string',
                'max:20',
                Rule::unique('users', 'phone')->whereNull('deleted_at')->ignore($employeeUserId),
            ],
            'nic' => [
                'nullable',
                'string',
                'max:12',
                Rule::unique('user_profiles', 'nic')->ignore($employeeProfileId),
            ],
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $phone = (string) $this->input('phone', '');
            $employeeUserId = $this->routeEmployee()?->id;

            if (
                $phone !== ''
                && ! $validator->errors()->has('phone')
                && User::query()
                    ->where('email', sprintf('%s@supplier.local', $phone))
                    ->when($employeeUserId !== null, fn ($query) => $query->where('id', '!=', $employeeUserId))
                    ->exists()
            ) {
                $validator->errors()->add('phone', 'This phone number is already registered.');
            }
        });
    }

    /**
     * @return array{
     *     first_name: string,
     *     last_name: string,
     *     phone: string,
     *     nic: string|null,
     *     password?: string
     * }
     */
    public function employeePayload(): array
    {
        $validated = $this->validated();
        $payload = [
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'phone' => $validated['phone'],
            'nic' => $validated['nic'] ?? null,
        ];

        if (! empty($validated['password'])) {
            $payload['password'] = $validated['password'];
        }

        return $payload;
    }

    private function routeEmployee(): ?User
    {
        $uuid = (string) $this->route('employee');
        if ($uuid === '') {
            return null;
        }

        return User::query()->where('uuid', $uuid)->with('profile')->first();
    }
}
