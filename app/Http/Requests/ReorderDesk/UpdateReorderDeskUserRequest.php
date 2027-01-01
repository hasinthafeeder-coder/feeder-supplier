<?php

namespace App\Http\Requests\ReorderDesk;

use Feeder\Core\Models\ReorderDeskAccount;
use Feeder\Core\Models\User;
use Feeder\Core\Services\ReorderDesk\ReorderDeskAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UpdateReorderDeskUserRequest extends FormRequest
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
            'password' => $this->filled('password') ? (string) $this->input('password') : null,
        ]);
    }

    public function rules(): array
    {
        $userId = $this->managedUserId();

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'phone' => [
                'required',
                'string',
                'max:20',
                Rule::unique('users', 'phone')->whereNull('deleted_at')->ignore($userId),
            ],
            'password' => ['nullable', 'confirmed', Password::defaults()],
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
            $query = User::query()->where('email', $email);
            $userId = $this->managedUserId();
            if ($userId !== null) {
                $query->where('id', '!=', $userId);
            }

            if ($query->exists()) {
                $validator->errors()->add('phone', 'This phone number is already registered.');
            }
        });
    }

    /**
     * @return array{first_name: string, last_name: string, phone: string, password: string|null, product_uuids: list<string>}
     */
    public function payload(): array
    {
        $validated = $this->validated();

        return [
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'phone' => $validated['phone'],
            'password' => $validated['password'] ?? null,
            'product_uuids' => array_values($validated['product_uuids']),
        ];
    }

    private function managedUserId(): ?int
    {
        $uuid = (string) $this->route('user');
        $account = ReorderDeskAccount::query()
            ->whereHas('user', fn ($query) => $query->where('uuid', $uuid))
            ->first();

        return $account?->user_id !== null ? (int) $account->user_id : null;
    }
}
