@php
    $account = $account ?? null;
    $products = $products ?? [];
    $selected = old('product_uuids', $account?->products?->pluck('uuid')->all() ?? []);
@endphp

<div class="card bg-white border border-white rounded-10 p-20 mb-4">
    <h3 class="mb-2">Account</h3>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="deskFirstName">First Name <span class="text-danger">*</span></label>
            <input type="text" class="form-control @error('first_name') is-invalid @enderror" id="deskFirstName"
                name="first_name" value="{{ old('first_name', $account?->user?->profile?->first_name) }}" required>
            @error('first_name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="deskLastName">Last Name <span class="text-danger">*</span></label>
            <input type="text" class="form-control @error('last_name') is-invalid @enderror" id="deskLastName"
                name="last_name" value="{{ old('last_name', $account?->user?->profile?->last_name) }}" required>
            @error('last_name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="deskPhone">Phone Number <span class="text-danger">*</span></label>
            <input type="text" class="form-control @error('phone') is-invalid @enderror" id="deskPhone"
                name="phone" value="{{ old('phone', $account?->user?->phone) }}" required>
            <div class="form-text">Used as the Supplier Portal login identifier.</div>
            @error('phone')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
    </div>
</div>

<div class="card bg-white border border-white rounded-10 p-20 mb-4">
    <h3 class="mb-2">Password</h3>
    <p class="fs-14 text-body mb-3">
        {{ $account ? 'Leave blank to keep the current password. Only the parent supplier can reset this password.' : 'The parent supplier sets the password. This account cannot use self-service password reset.' }}
    </p>
    <div class="row g-3">
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="deskPassword">Password @if (! $account)<span class="text-danger">*</span>@endif</label>
            <input type="password" class="form-control @error('password') is-invalid @enderror" id="deskPassword"
                name="password" autocomplete="new-password" @if (! $account) required @endif
                data-password-match-password="deskPasswordMatchFeedback">
            @error('password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
            <label class="label fs-16 mb-2" for="deskPasswordConfirmation">Confirm Password</label>
            <input type="password" class="form-control" id="deskPasswordConfirmation"
                name="password_confirmation" autocomplete="new-password" @if (! $account) required @endif
                data-password-match-confirmation="deskPasswordMatchFeedback">
            <div id="deskPasswordMatchFeedback" class="password-match-feedback"
                data-password-match-feedback="deskPasswordMatchFeedback"
                hidden aria-live="polite"></div>
        </div>
    </div>
</div>

<div class="card bg-white border border-white rounded-10 p-20 mb-4">
    <h3 class="mb-2">Assigned products</h3>
    <p class="fs-14 text-body mb-3">This user can search and order only the products selected here.</p>
    @error('product_uuids')<div class="text-danger fs-13 mb-2">{{ $message }}</div>@enderror
    <div class="row g-2">
        @forelse ($products as $product)
            <div class="col-md-6">
                <label class="d-flex align-items-center gap-2">
                    <input type="checkbox" name="product_uuids[]" value="{{ $product->uuid }}"
                        @checked(in_array($product->uuid, $selected, true))>
                    <span>{{ $product->name }}</span>
                </label>
            </div>
        @empty
            <p class="text-body mb-0">No supplier products are available to assign.</p>
        @endforelse
    </div>
</div>

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary text-white">Save</button>
    <a href="{{ route('reorder-desk-users.index') }}" class="btn btn-light border">Cancel</a>
</div>
