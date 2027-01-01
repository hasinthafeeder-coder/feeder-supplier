@extends('layout_main.app')

@section('content')
    <div class="main-content-container overflow-hidden supplier-overview-notifications">
        <h3 class="mb-1">Create new order</h3>
        <p class="fs-15 text-body mb-4">Use this form when no matching previous order is found. The order is assigned to the referral-chain master reseller, booked with an eligible courier, and left Pending.</p>

        <form method="POST" action="{{ route('reorder-desk.store') }}">
            @csrf
            @include('pages.reorder-desk.partials.order-form', [
                'products' => $products,
                'order' => null,
                'idempotencyKey' => $idempotencyKey,
                'duplicateWarning' => $duplicateWarning,
            ])
        </form>
    </div>
@endsection
