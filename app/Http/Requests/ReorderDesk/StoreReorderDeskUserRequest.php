<?php

namespace App\Http\Requests\ReorderDesk;

use Feeder\Core\Models\User;
use Feeder\Core\Services\ReorderDesk\ReorderDeskAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class StoreReorderDeskUserRequest extends FormRequest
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
            'password' => ['required', 'confirmed', Password::defaults()],
            'product_uuids' => ['required', 'array', 'min:1'],
            'product_uuids.*' => ['required', 'string', 'max:36'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $phone = (string) $this->input('phone', '');
            if ($phone === '' || $validator->errors()->has('phone')) {
                return;
            }

            $email = app(ReorderDeskAccess::class)->generatedEmail($phone);
            if (User::query()->where('email', $email)->exists()) {
                $validator->errors()->add('phone', 'This phone number is already registered.');
            }
        });
    }

    /**
     * @return array{first_name: string, last_name: string, phone: string, password: string, product_uuids: list<string>}
     */
    public function payload(): array
    {
        $validated = $this->validated();

        return [
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'phone' => $validated['phone'],
            'password' => $validated['password'],
            'product_uuids' => array_values($validated['product_uuids']),
        ];
    }
}
