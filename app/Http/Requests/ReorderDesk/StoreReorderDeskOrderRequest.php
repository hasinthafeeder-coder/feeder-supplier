<?php

namespace App\Http\Requests\ReorderDesk;

use Illuminate\Foundation\Http\FormRequest;

class StoreReorderDeskOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'customer_name' => trim((string) $this->input('customer_name')),
            'primary_phone' => trim((string) $this->input('primary_phone')),
            'secondary_phone' => ($secondary = trim((string) $this->input('secondary_phone', ''))) === '' ? null : $secondary,
            'address_line1' => trim((string) $this->input('address_line1')),
            'city_name' => trim((string) $this->input('city_name')),
            'district_name' => trim((string) $this->input('district_name')),
            'product_uuid' => trim((string) $this->input('product_uuid')),
            'variant_uuid' => trim((string) $this->input('variant_uuid')),
            'idempotency_key' => trim((string) $this->input('idempotency_key')),
        ]);
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:191'],
            'primary_phone' => ['required', 'string', 'max:32'],
            'secondary_phone' => ['nullable', 'string', 'max:32'],
            'address_line1' => ['required', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city_name' => ['required', 'string', 'max:120'],
            'district_name' => ['required', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'product_uuid' => ['required', 'string', 'max:36'],
            'variant_uuid' => ['required', 'string', 'max:36'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'selected_selling_price' => ['nullable', 'numeric', 'min:0'],
            'duplicate_warning_overridden' => ['nullable', 'boolean'],
            'idempotency_key' => ['required', 'string', 'max:80'],
            'reseller_id' => ['prohibited'],
            'supplier_id' => ['prohibited'],
            'reseller_company_id' => ['prohibited'],
            'courier_id' => ['prohibited'],
            'courier_service_id' => ['prohibited'],
            'courier_city_id' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $validated = $this->validated();
        $validated['duplicate_warning_overridden'] = (bool) ($validated['duplicate_warning_overridden'] ?? false);

        return $validated;
    }
}
