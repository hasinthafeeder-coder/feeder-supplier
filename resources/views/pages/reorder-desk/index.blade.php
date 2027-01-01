@extends('layout_main.app')

@section('content')
    <div class="main-content-container overflow-hidden supplier-overview-notifications">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
            <div>
                <h3 class="mb-1">Manufacturer Reorder Desk</h3>
                <p class="fs-15 text-body mb-0">Search previous orders for assigned products, then reorder or create a new order.</p>
            </div>
            <a href="{{ route('reorder-desk.create') }}" class="btn btn-primary text-white">Create new order</a>
        </div>

        @if (session('status'))
            <div class="alert alert-success">{{ session('status') }}</div>
        @endif

        <div class="card bg-white border border-white rounded-10 p-20 mb-4">
            <form method="GET" action="{{ route('reorder-desk.search') }}" class="row g-3">
                <div class="col-md-4">
                    <label class="label fs-14 mb-2" for="searchPhone">Customer phone</label>
                    <input class="form-control" id="searchPhone" name="phone" value="{{ $filters['phone'] }}" placeholder="Primary or secondary phone">
                </div>
                <div class="col-md-4">
                    <label class="label fs-14 mb-2" for="searchWaybill">Waybill / tracking number</label>
                    <input class="form-control" id="searchWaybill" name="waybill" value="{{ $filters['waybill'] }}">
                </div>
                <div class="col-12">
                    <label class="label fs-14 mb-2">Assigned products</label>
                    <div class="row g-2">
                        @forelse ($assignedProducts as $product)
                            <div class="col-md-4">
                                <label class="d-flex align-items-center gap-2">
                                    <input type="checkbox" name="product_uuids[]" value="{{ $product->uuid }}"
                                        @checked(in_array($product->uuid, $filters['product_uuids'] ?? [], true))>
                                    <span>{{ $product->name }}</span>
                                </label>
                            </div>
                        @empty
                            <p class="text-body mb-0">No products are assigned to this account.</p>
                        @endforelse
                    </div>
                </div>
                <div class="col-12 d-flex gap-2">
                    <button type="submit" class="btn btn-primary text-white">Search</button>
                    <a href="{{ route('reorder-desk.index') }}" class="btn btn-light border">Clear</a>
                </div>
            </form>
        </div>

        @if ($searched)
            <div class="card bg-white border border-white rounded-10 mb-4">
                @if ($results === null || $results->total() === 0)
                    <div class="p-20">
                        <h4 class="fs-18 mb-2">No matching authorized orders</h4>
                        <p class="fs-15 text-body mb-3">Create a new order if the caller is a new customer or no matching order was found.</p>
                        <a href="{{ route('reorder-desk.create') }}" class="btn btn-primary text-white">Create new order</a>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Order</th>
                                    <th>Customer</th>
                                    <th>Phones</th>
                                    <th>Address</th>
                                    <th>Authorized products</th>
                                    <th>Status</th>
                                    <th>Waybill</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($results as $row)
                                    <tr>
                                        <td>
                                            <div>{{ $row['order_number'] }}</div>
                                            <div class="text-body fs-13">{{ $row['created_at'] }}</div>
                                        </td>
                                        <td>{{ $row['customer_name'] }}</td>
                                        <td>
                                            <div>{{ $row['primary_phone'] }}</div>
                                            @if ($row['secondary_phone'])
                                                <div class="text-body fs-13">{{ $row['secondary_phone'] }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            <div>{{ $row['address_line1'] }}</div>
                                            <div class="text-body fs-13">{{ $row['city_name'] }}</div>
                                        </td>
                                        <td>
                                            @foreach ($row['items'] as $item)
                                                <div>{{ $item['product_name'] }} @if($item['variant_name']) ({{ $item['variant_name'] }}) @endif × {{ $item['quantity'] }}</div>
                                            @endforeach
                                        </td>
                                        <td>{{ $row['status_label'] }}</td>
                                        <td>{{ $row['waybill'] ?: '—' }}</td>
                                        <td class="text-end">
                                            <a href="{{ route('reorder-desk.reorder', $row['uuid']) }}" class="btn btn-sm btn-primary text-white">Reorder</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="p-20">{{ $results->links() }}</div>
                @endif
            </div>
        @endif
    </div>
@endsection
