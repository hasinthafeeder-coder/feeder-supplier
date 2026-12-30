@extends('layout_main.app')

@section('content')
    @php
        $topProducts = $topProducts ?? new \Illuminate\Pagination\LengthAwarePaginator([], 0, 5);
        $topProductFilters = $topProductFilters ?? ['date_from' => null, 'date_to' => null, 'search' => null, 'page' => 1];
        $couriers = $couriers ?? collect();
    @endphp

    {{-- Orders Overview --}}
    <div class="main-content-container overflow-hidden">
        <div class="row">
            {{-- Start Orders Overview --}}
            <div class="col-xxl-12 col-xxxxxl-12">
                <div class="card bg-white p-40 rounded-10 border-0 mb-4 position-relative z-1 quick-view-bg"
                    style="padding-top: 29px;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-20">
                        <h3 class="text-white fs-26">Orders Overview</h3>
                    </div>
                    <div class="card bg-white rounded-10 border-0"
                        style="box-shadow: 0px 0px 10px 3px rgba(195, 195, 195, 0.5);">
                        <div class="row g-0">
                            <div class="col-sm-4 col-xxl-4 col-xxxl-4 border-bottom border-end border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Pending</h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ (int) ($ordersOverview['pending'] ?? 0) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-time-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div
                                class="col-sm-4 col-xxl-4 col-xxxl-4 border-bottom border-start border-end border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Out Orders</h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ (int) ($ordersOverview['out_orders'] ?? 0) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-shopping-cart-2-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-4 col-xxl-4 col-xxxl-4 border-bottom border-start border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Printing
                                            </h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ (int) ($ordersOverview['printing'] ?? 0) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-printer-fill d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-4 col-xxl-4 col-xxxl-4 border-top border-end border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Packaging</h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ (int) ($ordersOverview['packaging'] ?? 0) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-archive-stack-fill d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div
                                class="col-sm-4 col-xxl-4 col-xxxl-4 border-top border-end border-start border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Dispatch
                                            </h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ (int) ($ordersOverview['dispatch'] ?? 0) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-truck-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #EF4923; background-color: rgba(239, 73, 35, 0.14);"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-4 col-xxl-4 col-xxxl-4 border-top border-start border-border-color-90">
                                <div class="card bg-white p-40 rounded-10 border border-white mb-0 position-relative z-1">
                                    <div class="d-flex">
                                        <div class="flex-grow-1">
                                            <h3 class="mb-10 lh-1 fs-14 text-body fw-medium">Out of Stock</h3>
                                            <h2 class="fs-26 fw-bold mb-10 lh-1">{{ (int) ($ordersOverview['out_of_stock'] ?? 0) }}</h2>
                                        </div>
                                        <div class="flex-shrink-0 ms-3 position-relative" style="width: 64px;">
                                            <div class="w-100 position-absolute top-50 translate-middle-y">
                                                <i class="ri-close-circle-line d-flex justify-content-center align-items-center fs-36 rounded-1"
                                                    style="width: 70px; height: 70px; color: #FDE5E0; background-color: #EF4923;"></i>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            {{-- End Orders Overview --}}

            <div class="col-lg-6">
                <div class="card bg-white p-20 rounded-10 border border-white mb-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                        <h3>Total Sales</h3>

                        <form id="sales-period-form" method="get" action="{{ route('dashboard') }}">
                            <label class="visually-hidden" for="sales-period">Sales period</label>
                            <select id="sales-period" name="sales_period" class="form-select border-0 text-secondary">
                                @foreach (['today' => 'Today', 'this_month' => 'This Month', 'this_year' => 'This Year', 'all_time' => 'All Time'] as $value => $label)
                                    <option value="{{ $value }}" @selected(($salesPeriod ?? 'this_year') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <noscript><button type="submit" class="btn btn-sm btn-outline-secondary">Apply</button></noscript>
                        </form>
                    </div>

                    <div id="supplier_total_sales_chart"
                        data-chart="{{ json_encode($salesChart ?? ['labels' => [], 'orders' => [], 'sales' => []]) }}"
                        data-url="{{ route('dashboard.sales') }}"
                        style="margin-bottom: -16px; margin-top: -1.5px"></div>
                    <div class="text-body fs-14" aria-live="polite">
                        <span id="sales-chart-status"></span>
                        <button id="sales-chart-retry" type="button" class="btn btn-sm btn-outline-secondary" hidden>Retry</button>
                    </div>
                </div>
            </div>

            @php
                $dashboardSummary = $dashboardSummary ?? [];
                $codChangePercent = $dashboardSummary['cod_change_percent'] ?? null;
                $formatDashboardLkr = static fn ($amount) => 'LKR ' . (\App\Support\StoredMoneyDisplay::format((string) ($amount ?? '0')) ?? '0.00');
                $codChangeLabel = $codChangePercent === null
                    ? '—'
                    : number_format((float) $codChangePercent, 2, '.', ',') . '%';
                $codChangeDescription = $codChangePercent === null
                    ? 'No previous-day COD sales'
                    : ($codChangePercent > 0
                        ? 'COD sales increased vs yesterday'
                        : ($codChangePercent < 0 ? 'COD sales decreased vs yesterday' : 'COD sales unchanged vs yesterday'));
            @endphp
            <div class="col-lg-6 col-xxl-3 col-xxxl-6">
                <div class="row">

                    <div class="col-md-6 col-lg-12">
                        <div class="card bg-white p-20 rounded-10 border border-white mb-4">
                            <div class="d-flex">
                                <div class="flex-grow-1">
                                    <h3 class="mb-10">Today Total Sale</h3>
                                    <h2 class="fs-26 fw-medium mb-0 lh-1">{{ $formatDashboardLkr($dashboardSummary['today_cod'] ?? 0) }}</h2>
                                </div>
                                <div class="flex-shrink-0 ms-3">
                                    <div class="text-center rounded-circle d-block"
                                        style="width: 75px; height: 75px; line-height: 105px; background-color: #EF4923;">
                                        <i class="material-symbols-outlined fs-40"
                                            style="color: #FFFFFF;">point_of_sale</i>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center" style="margin-top: 21px">
                                <p class="mb-0 fs-14">
                                    Supplier cost: {{ $formatDashboardLkr($dashboardSummary['today_supplier_cost'] ?? 0) }}
                                </p>
                                @if ($codChangePercent === null)
                                    <span class="d-flex align-content-center gap-1 bg-secondary bg-opacity-10 border border-secondary" aria-label="{{ $codChangeDescription }}" title="{{ $codChangeDescription }}" style="padding: 3px 5px">
                                        <span class="lh-1 fs-14 text-secondary">{{ $codChangeLabel }}</span>
                                    </span>
                                @elseif ($codChangePercent > 0)
                                    <span class="d-flex align-content-center gap-1 bg-primary bg-opacity-10 border border-primary" aria-label="{{ $codChangeDescription }}" title="{{ $codChangeDescription }}" style="padding: 3px 5px">
                                        <i class="material-symbols-outlined fs-14 text-primary">trending_up</i>
                                        <span class="lh-1 fs-14 text-primary">{{ $codChangeLabel }}</span>
                                    </span>
                                @elseif ($codChangePercent < 0)
                                    <span class="d-flex align-content-center gap-1 bg-danger bg-opacity-10 border border-danger" aria-label="{{ $codChangeDescription }}" title="{{ $codChangeDescription }}" style="padding: 3px 5px">
                                        <i class="material-symbols-outlined fs-14 text-danger">trending_down</i>
                                        <span class="lh-1 fs-14 text-danger">{{ $codChangeLabel }}</span>
                                    </span>
                                @else
                                    <span class="d-flex align-content-center gap-1 bg-secondary bg-opacity-10 border border-secondary" aria-label="{{ $codChangeDescription }}" title="{{ $codChangeDescription }}" style="padding: 3px 5px">
                                        <span class="lh-1 fs-14 text-secondary">{{ $codChangeLabel }}</span>
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 col-lg-12">
                        <div class="card bg-white p-20 rounded-10 border border-white mb-4">
                            <div class="d-flex">
                                <div class="flex-grow-1">
                                    <h3 class="mb-10">Money Received</h3>
                                    <h2 class="fs-26 fw-medium mb-0 lh-1">{{ $formatDashboardLkr($dashboardSummary['latest_settlement_amount'] ?? 0) }}</h2>
                                </div>
                                <div class="flex-shrink-0 ms-3">
                                    <div class="text-center rounded-circle d-block"
                                        style="width: 75px; height: 75px; line-height: 105px; background-color: #EF4923;">
                                        <i class="material-symbols-outlined fs-40" style="color: #FFFFFF;">payments</i>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center" style="margin-top: 21px">
                                <p class="mb-0 fs-15">Cumulative settled</p>
                                <span class="d-flex align-content-center gap-1 bg-secondary bg-opacity-10 border border-secondary" style="padding: 3px 5px">
                                    <span class="lh-1 fs-14 text-secondary">{{ $formatDashboardLkr($dashboardSummary['cumulative_settled_amount'] ?? 0) }}</span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-12 col-xxl-3 col-xxxl-12">
                <div class="row">
                    <div class="col-md-6 col-xxxl-6 col-xxl-12">
                        <div class="card bg-white p-20 rounded-10 border border-white mb-4">
                            <div class="d-flex">
                                <div class="flex-grow-1">
                                    <h3 class="mb-10">Paid Orders Count</h3>
                                    <h2 class="fs-26 fw-medium mb-0 lh-1">{{ number_format((int) ($dashboardSummary['latest_paid_order_count'] ?? 0)) }}</h2>
                                </div>
                                <div class="flex-shrink-0 ms-3">
                                    <div class="text-center rounded-circle d-block"
                                        style="width: 75px; height: 75px; line-height: 116px; background-color: #EF4923;">
                                        <i class="material-symbols-outlined fs-50" style="color: #FFFFFF;">paid</i>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center" style="margin-top: 23px">
                                <p class="mb-0 fs-14">All-time distinct paid orders</p>
                                <span class="d-flex align-content-center gap-1 bg-secondary bg-opacity-10 border border-secondary" style="padding: 3px 5px">
                                    <span class="lh-1 fs-14 text-secondary">{{ number_format((int) ($dashboardSummary['all_time_paid_order_count'] ?? 0)) }}</span>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6 col-xxxl-6 col-xxl-12">
                        <div class="card bg-white p-20 rounded-10 border border-white mb-4">
                            <div class="d-flex">
                                <div class="flex-grow-1">
                                    <h3 class="mb-10">Paid Orders this month</h3>
                                    <h2 class="fs-26 fw-medium mb-0 lh-1">{{ number_format((int) ($dashboardSummary['current_month_paid_order_count'] ?? 0)) }}</h2>
                                </div>
                                <div class="flex-shrink-0 ms-3">
                                    <div class="text-center rounded-circle d-block"
                                        style="width: 75px; height: 75px; line-height: 116px; background-color: #EF4923;">
                                        <i class="material-symbols-outlined fs-50" style="color: #FFFFFF;">price_check</i>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center" style="margin-top: 23px">
                                <p class="mb-0 fs-14">Settled by payment date</p>
                                <span class="d-flex align-content-center gap-1 bg-secondary bg-opacity-10 border border-secondary" style="padding: 3px 5px">
                                    <span class="lh-1 fs-14 text-secondary">Current month</span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-xxl-12 col-xxxl-12">
                <div class="card bg-white p-20 rounded-10 border border-white mb-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap flex-md-nowrap gap-3 mb-20">
                        <h3 class="text-nowrap">Top Selling Products</h3>

                        <div class="d-flex flex-column flex-md-row align-items-stretch align-items-md-center gap-2 justify-content-start justify-content-md-end top-products-filter-controls"
                            style="width: 100%; flex: 1 1 auto;">
                            <style>
                                @media (max-width: 767px) {
                                    input[type="date"].form-control {
                                        width: 100% !important;
                                    }
                                }

                                @media (min-width: 768px) {
                                    input[type="date"].form-control {
                                        width: 160px;
                                    }

                                    input[type="text"].form-control {
                                        width: 220px;
                                    }
                                }
                            </style>
                            <input type="text" class="form-control form-control-sm"
                                id="top-products-search" placeholder="Search products..."
                                value="{{ $topProductFilters['search'] }}" />
                            <input type="date" class="form-control form-control-sm"
                                id="top-products-date-from" aria-label="Top selling products start date"
                                value="{{ $topProductFilters['date_from'] }}" style="min-width: 140px;" />
                            <input type="date" class="form-control form-control-sm"
                                id="top-products-date-to" aria-label="Top selling products end date"
                                value="{{ $topProductFilters['date_to'] }}" style="min-width: 140px;" />
                            <button type="button" class="btn btn-primary text-white btn-sm top-products-filter-btn"
                                style="min-width: 88px;">Filter</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm top-products-reset-btn"
                                style="min-width: 88px;">Reset</button>
                        </div>
                    </div>

                    <div class="default-table-area without-header table-top-selling-products"
                        id="top-products-results" data-url="{{ route('dashboard.top-products') }}">
                        @include('pages.main.partials.top-selling-products-results', [
                            'topProducts' => $topProducts,
                        ])
                    </div>
                    <p id="top-products-status" class="text-danger fs-14 mt-2 mb-0" role="alert" hidden></p>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-xxl-12 col-xxxxl-12">
                <div class="card bg-white rounded-10 border border-white mb-4">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 p-20">
                        <h3>Couriers</h3>

                        <div class="d-flex align-items-center">

                            <form class="table-src-form position-relative">
                                <input type="text" class="form-control" id="couriers-search"
                                    placeholder="Search here..." />
                                <div
                                    class="src-btn position-absolute top-50 start-0 translate-middle-y bg-transparent p-0 border-0">
                                    <span class="material-symbols-outlined">search</span>
                                </div>
                            </form>
                        </div>
                    </div>

                    @php
                        $courierTotal = $couriers->count();
                        $courierLastPage = max(1, (int) ceil($courierTotal / 5));
                    @endphp
                    <div class="default-table-area mx-minus-1 table-recent-orders">
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th scope="col" class="fw-medium text-nowrap">Name</th>
                                        <th scope="col" class="fw-medium text-nowrap" title="Dispatched in the last 180 days">Dispatch</th>
                                        <th scope="col" class="fw-medium text-nowrap" title="Success rate in the last 180 days">Delivery</th>
                                        <th scope="col" class="fw-medium text-nowrap" title="Returns in the last 180 days">Returns</th>
                                    </tr>
                                </thead>
                                <tbody id="courier-table-body">
                                    @forelse ($couriers as $courier)
                                        <tr data-courier-row>
                                            <td>
                                                <a href="javascript:void(0);"
                                                    class="d-flex align-items-center text-decoration-none">
                                                    <div class="flex-shrink-0 rounded-circle d-flex align-items-center justify-content-center bg-primary bg-opacity-10 text-primary"
                                                        style="width: 50px; height: 50px" aria-hidden="true">
                                                        <i class="material-symbols-outlined">local_shipping</i>
                                                    </div>
                                                    <div class="flex-grow-1 ms-12">
                                                        <h3 class="fw-medium hover-text mb-0 fs-16">{{ $courier['name'] }}</h3>
                                                    </div>
                                                </a>
                                            </td>
                                            <td class="text-body">{{ number_format($courier['dispatch_count']) }}</td>
                                            <td class="text-body">
                                                {{ $courier['success_rate'] === null ? '—' : number_format($courier['success_rate'], 1) . '%' }}
                                            </td>
                                            <td class="text-body">{{ number_format($courier['returned_count']) }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="text-center text-body py-4 courier-empty-state">
                                                No active courier services are configured.
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div
                            class="d-flex justify-content-center justify-content-sm-between align-items-center text-center flex-wrap gap-2 showing-wrap pt-15 p-20">
                            <span class="fs-15" id="courier-showing">
                                Showing {{ $courierTotal > 0 ? 1 : 0 }} to {{ min(5, $courierTotal) }} of {{ $courierTotal }} entries
                            </span>

                            <nav class="custom-pagination" id="courier-pagination"
                                aria-label="Courier table pagination" data-last-page="{{ $courierLastPage }}"
                                @if ($courierLastPage <= 1) hidden @endif>
                                <ul class="pagination mb-0 justify-content-center">
                                    <li class="page-item {{ $courierLastPage <= 1 ? 'disabled' : '' }}">
                                        <button class="page-link icon" type="button" aria-label="Previous"
                                            data-courier-page="1" disabled>
                                            <i class="material-symbols-outlined">west</i>
                                        </button>
                                    </li>
                                    @for ($page = 1; $page <= min(3, $courierLastPage); $page++)
                                        <li class="page-item">
                                            <button class="page-link {{ $page === 1 ? 'active' : '' }}" type="button"
                                                @if ($page > 1) data-courier-page="{{ $page }}" @else aria-current="page" @endif>
                                                {{ $page }}
                                            </button>
                                        </li>
                                    @endfor
                                    <li class="page-item {{ $courierLastPage <= 1 ? 'disabled' : '' }}">
                                        <button class="page-link icon" type="button" aria-label="Next"
                                            data-courier-page="{{ min(2, $courierLastPage) }}"
                                            @if ($courierLastPage <= 1) disabled @endif>
                                            <i class="material-symbols-outlined">east</i>
                                        </button>
                                    </li>
                                </ul>
                            </nav>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('assets/js/custom/supplier-dashboard-sales.js') }}"></script>
    <script src="{{ asset('assets/js/custom/supplier-dashboard-products.js') }}"></script>
@endpush
