@extends('layout_main.app')

@section('content')
    <div class="main-content-container overflow-hidden supplier-overview-notifications">
        <h3 class="mb-1">Edit Reorder Desk User</h3>
        <p class="fs-15 text-body mb-4">Update login details, password, and assigned products.</p>

        <form action="{{ route('reorder-desk-users.update', $account->user->uuid) }}" method="POST" novalidate>
            @csrf
            @method('PUT')
            @include('pages.reorder-desk-users.partials.form-fields', ['account' => $account, 'products' => $products])
        </form>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/password-confirmation-feedback.js') }}"></script>
@endpush
