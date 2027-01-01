<?php

namespace App\Http\Requests\ReorderDesk;

use Illuminate\Foundation\Http\FormRequest;

class SearchReorderDeskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => trim((string) $this->input('phone', '')),
            'waybill' => trim((string) $this->input('waybill', '')),
        ]);
    }

    public function rules(): array
    {
        return [
            'phone' => ['nullable', 'string', 'max:32'],
            'waybill' => ['nullable', 'string', 'max:120'],
            'product_uuids' => ['nullable', 'array'],
            'product_uuids.*' => ['string', 'max:36'],
        ];
    }

    /**
     * @return array{phone: string|null, waybill: string|null, product_uuids: list<string>}
     */
    public function payload(): array
    {
        $validated = $this->validated();
        $phone = trim((string) ($validated['phone'] ?? ''));
        $waybill = trim((string) ($validated['waybill'] ?? ''));

        return [
            'phone' => $phone !== '' ? $phone : null,
            'waybill' => $waybill !== '' ? $waybill : null,
            'product_uuids' => array_values($validated['product_uuids'] ?? []),
        ];
    }
}
