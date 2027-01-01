@extends('layout_main.app')

@section('content')
    <div class="main-content-container overflow-hidden supplier-overview-notifications">
        <h3 class="mb-1">Reorder {{ $order['order_number'] }}</h3>
        <p class="fs-15 text-body mb-4">Customer and product details are prefilled from the original order. Quantity and address can be changed before submitting. A new courier booking and waybill are created; the historical waybill is not reused.</p>

        <form method="POST" action="{{ route('reorder-desk.reorder.store', $order['uuid']) }}">
            @csrf
            @include('pages.reorder-desk.partials.order-form', [
                'products' => $products,
                'order' => $order,
                'idempotencyKey' => $idempotencyKey,
                'duplicateWarning' => $duplicateWarning,
            ])
        </form>
    </div>
@endsection
