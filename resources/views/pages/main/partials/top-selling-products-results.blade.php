<div class="table-responsive">
    <table class="table align-middle">
        <thead>
            <tr>
                <th scope="col" class="fw-medium text-nowrap"></th>
                <th scope="col" class="fw-medium text-nowrap">Name</th>
                <th scope="col" class="fw-medium text-nowrap">Delivered</th>
                <th scope="col" class="fw-medium text-nowrap">Returned</th>
                <th scope="col" class="fw-medium text-nowrap">Revenue</th>
                <th scope="col" class="fw-medium text-nowrap">Success Rate</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($topProducts as $product)
                @php
                    $deliveredQuantity = (int) $product->delivered_quantity;
                    $returnedQuantity = (int) $product->returned_quantity;
                    $outcomeQuantity = $deliveredQuantity + $returnedQuantity;
                    $successRate = $outcomeQuantity > 0 ? round(($deliveredQuantity / $outcomeQuantity) * 100) : 0;
                    $imageUuid = $product->primaryImage()?->file_uuid;
                @endphp
                <tr>
                    <td class="text-body fw-medium text-nowrap"
                        style="padding-right: 0.35rem; width: 40px;">
                        {{ str_pad((string) (($topProducts->firstItem() ?? 1) + $loop->index), 2, '0', STR_PAD_LEFT) }}.
                    </td>
                    <td class="text-start" style="padding-left: 0.35rem;">
                        <a href="{{ route('products.show', $product) }}"
                            class="d-flex align-items-center text-decoration-none">
                            <div class="flex-shrink-0">
                                <img src="{{ $imageUuid ? route('files.thumbnail', [$imageUuid, 'md']) : asset('assets/images/product1.png') }}"
                                    class="rounded-circle" style="width: 50px; height: 50px"
                                    alt="{{ $product->name }}" />
                            </div>
                            <div class="flex-grow-1 ms-12">
                                <h3 class="fw-normal hover-text">
                                    {{ $product->name }}
                                </h3>
                                <span class="fs-14 text-body fw-normal">{{ number_format($deliveredQuantity) }} Items
                                    Sold</span>
                            </div>
                        </a>
                    </td>
                    <td class="text-body">{{ number_format($deliveredQuantity) }}</td>
                    <td class="text-body">{{ number_format($returnedQuantity) }}</td>
                    <td class="text-body">LKR {{ number_format((float) $product->revenue, 2) }}</td>
                    <td class="text-body">{{ $successRate }}%</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center text-body py-4">No qualifying product sales found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@php
    $currentPage = $topProducts->currentPage();
    $lastPage = $topProducts->lastPage();
    $firstPage = $topProducts->firstItem() ?? 0;
    $lastItem = $topProducts->lastItem() ?? 0;
    $firstLink = max(1, $currentPage - 1);
    $lastLink = min($lastPage, $currentPage + 1);
@endphp
<div
    class="d-flex justify-content-center justify-content-sm-between align-items-center text-center flex-wrap gap-2 showing-wrap pt-15">
    <span class="fs-15">Showing {{ $firstPage }} to {{ $lastItem }} of {{ $topProducts->total() }} entries</span>

    @if ($lastPage > 1)
        <nav class="custom-pagination" aria-label="Top selling products pagination">
            <ul class="pagination mb-0 justify-content-center">
                <li class="page-item {{ $topProducts->onFirstPage() ? 'disabled' : '' }}">
                    <button class="page-link icon" type="button" aria-label="Previous"
                        data-top-products-page="{{ max(1, $currentPage - 1) }}"
                        @disabled($topProducts->onFirstPage())>
                        <i class="material-symbols-outlined">west</i>
                    </button>
                </li>
                @for ($page = $firstLink; $page <= $lastLink; $page++)
                    <li class="page-item">
                        <button class="page-link {{ $page === $currentPage ? 'active' : '' }}" type="button"
                            @if ($page !== $currentPage) data-top-products-page="{{ $page }}" @endif
                            @if ($page === $currentPage) aria-current="page" @endif>
                            {{ $page }}
                        </button>
                    </li>
                @endfor
                <li class="page-item {{ $topProducts->hasMorePages() ? '' : 'disabled' }}">
                    <button class="page-link icon" type="button" aria-label="Next"
                        data-top-products-page="{{ min($lastPage, $currentPage + 1) }}"
                        @disabled(! $topProducts->hasMorePages())>
                        <i class="material-symbols-outlined">east</i>
                    </button>
                </li>
            </ul>
        </nav>
    @endif
</div>
