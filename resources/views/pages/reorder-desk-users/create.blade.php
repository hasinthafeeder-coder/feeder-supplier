@extends('layout_main.app')

@section('content')
    <div class="main-content-container overflow-hidden supplier-overview-notifications">
        <h3 class="mb-1">Add Reorder Desk User</h3>
        <p class="fs-15 text-body mb-4">This account can access only the Manufacturer Reorder Desk.</p>

        <form action="{{ route('reorder-desk-users.store') }}" method="POST" novalidate>
            @csrf
            @include('pages.reorder-desk-users.partials.form-fields', ['account' => null, 'products' => $products])
        </form>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/password-confirmation-feedback.js') }}"></script>
@endpush
