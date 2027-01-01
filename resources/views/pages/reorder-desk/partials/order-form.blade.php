@php
    $products = $products ?? [];
    $order = $order ?? null;
    $line = $order['lines'][0] ?? null;
    $selectedProduct = old('product_uuid', $line['product_uuid'] ?? '');
    $selectedVariant = old('variant_uuid', $line['variant_uuid'] ?? '');
@endphp

@if (session('duplicate_warning') || ($duplicateWarning ?? false))
    <div class="alert alert-warning">
        {{ session('duplicate_warning') }}
        <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" value="1" id="duplicateOverride" name="duplicate_warning_overridden" @checked(old('duplicate_warning_overridden'))>
            <label class="form-check-label" for="duplicateOverride">Create this order anyway</label>
        </div>
    </div>
@endif

@if ($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">

<div class="card bg-white border border-white rounded-10 p-20 mb-4">
    <h3 class="mb-3">Customer</h3>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="customerName">Customer name</label>
            <input class="form-control" id="customerName" name="customer_name" value="{{ old('customer_name', $order['customer_name'] ?? '') }}" required>
        </div>
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="primaryPhone">Primary phone</label>
            <input class="form-control" id="primaryPhone" name="primary_phone" value="{{ old('primary_phone', $order['primary_phone'] ?? '') }}" required>
        </div>
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="secondaryPhone">Secondary phone</label>
            <input class="form-control" id="secondaryPhone" name="secondary_phone" value="{{ old('secondary_phone', $order['secondary_phone'] ?? '') }}">
        </div>
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="cityName">City</label>
            <input class="form-control" id="cityName" name="city_name" value="{{ old('city_name', $order['city_name'] ?? '') }}" required>
        </div>
        <div class="col-12">
            <label class="label fs-16 mb-2" for="addressLine1">Delivery address</label>
            <input class="form-control" id="addressLine1" name="address_line1" value="{{ old('address_line1', $order['address_line1'] ?? '') }}" required>
        </div>
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="districtName">District</label>
            <input class="form-control" id="districtName" name="district_name" value="{{ old('district_name', $order['district_name'] ?? '') }}" required>
            <div class="form-text">District and city must match an eligible courier city. Courier booking runs on submit.</div>
        </div>
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="postalCode">Postal code</label>
            <input class="form-control" id="postalCode" name="postal_code" value="{{ old('postal_code', $order['postal_code'] ?? '') }}">
        </div>
    </div>
</div>

<div class="card bg-white border border-white rounded-10 p-20 mb-4">
    <h3 class="mb-3">Product</h3>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="productUuid">Assigned product</label>
            <select class="form-select form-control" id="productUuid" name="product_uuid" required>
                <option value="">Select product</option>
                @foreach ($products as $product)
                    <option value="{{ $product->uuid }}" @selected($selectedProduct === $product->uuid)>{{ $product->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="variantUuid">Variant</label>
            <select class="form-select form-control" id="variantUuid" name="variant_uuid" required>
                <option value="">Select variant</option>
                @foreach ($products as $product)
                    @foreach ($product->variants as $variant)
                        <option value="{{ $variant->uuid }}" data-product="{{ $product->uuid }}" @selected($selectedVariant === $variant->uuid)>
                            {{ $product->name }} — {{ $variant->name }}
                        </option>
                    @endforeach
                @endforeach
            </select>
        </div>
        <div class="col-md-4">
            <label class="label fs-16 mb-2" for="quantity">Quantity</label>
            <input type="number" min="1" class="form-control" id="quantity" name="quantity" value="{{ old('quantity', $line['quantity'] ?? 1) }}" required>
        </div>
        <div class="col-md-4">
            <label class="label fs-16 mb-2" for="selectedPrice">Selling price</label>
            <input type="number" step="0.01" class="form-control" id="selectedPrice" name="selected_selling_price"
                value="{{ old('selected_selling_price', $line['unit_selling_price'] ?? '') }}">
            <div class="form-text">Required when the product price is not locked. Recalculated on the server.</div>
        </div>
    </div>
</div>

<button type="submit" class="btn btn-primary text-white">Create and book order</button>
<a href="{{ route('reorder-desk.index') }}" class="btn btn-light border">Cancel</a>
