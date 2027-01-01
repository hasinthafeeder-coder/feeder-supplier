<?php

namespace App\Http\Controllers\ReorderDesk;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderDesk\SearchReorderDeskRequest;
use App\Http\Requests\ReorderDesk\StoreReorderDeskOrderRequest;
use Feeder\Core\Exceptions\DuplicateOrderWarningException;
use Feeder\Core\Models\Order;
use Feeder\Core\Services\ReorderDesk\ReorderDeskAccess;
use Feeder\Core\Services\ReorderDesk\ReorderDeskOrderService;
use Feeder\Core\Services\ReorderDesk\ReorderDeskSearchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ReorderDeskController extends Controller
{
    public function __construct(
        private readonly ReorderDeskSearchService $searchService,
        private readonly ReorderDeskOrderService $orderService,
        private readonly ReorderDeskAccess $access,
    ) {}

    public function index(): View
    {
        return $this->renderDesk(request: null);
    }

    public function search(SearchReorderDeskRequest $request): View
    {
        return $this->renderDesk($request);
    }

    public function create(): View
    {
        $actor = Auth::user();
        $this->access->assertActiveDeskUser($actor);
        $products = $this->searchService->assignedProducts(
            $this->access->accountFor($actor)->products()->with('variants')->get()
        );

        return view('pages.reorder-desk.create', [
            'products' => $products,
            'idempotencyKey' => (string) Str::uuid(),
            'duplicateWarning' => false,
        ]);
    }

    public function store(StoreReorderDeskOrderRequest $request): RedirectResponse
    {
        try {
            $result = $this->orderService->createNew(Auth::user(), $request->payload());
        } catch (DuplicateOrderWarningException $exception) {
            return redirect()
                ->route('reorder-desk.create')
                ->withInput()
                ->with('duplicate_warning', $exception->getMessage());
        }

        $result['order']->loadMissing('shipment');

        return redirect()
            ->route('reorder-desk.index')
            ->with('status', $this->bookedStatusMessage($result['order'], 'Order'));
    }

    public function reorder(string $order): View
    {
        $actor = Auth::user();
        $form = $this->orderService->reorderForm($actor, $order);
        $products = $this->searchService->assignedProducts(
            $this->access->accountFor($actor)->products()->with('variants')->get()
        );

        return view('pages.reorder-desk.reorder', [
            'order' => $form,
            'products' => $products,
            'idempotencyKey' => (string) Str::uuid(),
            'duplicateWarning' => false,
        ]);
    }

    public function storeReorder(StoreReorderDeskOrderRequest $request, string $order): RedirectResponse
    {
        try {
            $result = $this->orderService->createReorder(Auth::user(), $order, $request->payload());
        } catch (DuplicateOrderWarningException $exception) {
            return redirect()
                ->route('reorder-desk.reorder', $order)
                ->withInput()
                ->with('duplicate_warning', $exception->getMessage());
        } catch (ValidationException $exception) {
            throw $exception;
        }

        $result['order']->loadMissing('shipment');

        return redirect()
            ->route('reorder-desk.index')
            ->with('status', $this->bookedStatusMessage($result['order'], 'Reorder'));
    }

    private function bookedStatusMessage(Order $order, string $label): string
    {
        $waybill = trim((string) ($order->shipment?->tracking_number ?? ''));

        if ($waybill === '') {
            return $label.' '.$order->order_number.' was saved as Pending, but courier booking did not return a waybill.';
        }

        return $label.' '.$order->order_number.' booked with waybill '.$waybill
            .' and assigned for reseller processing. Status remains Pending.';
    }

    private function renderDesk(?SearchReorderDeskRequest $request): View
    {
        $actor = Auth::user();
        $payload = $request?->payload() ?? [
            'phone' => null,
            'waybill' => null,
            'product_uuids' => [],
        ];

        $search = $this->searchService->search(
            $actor,
            $payload['phone'],
            $payload['waybill'],
            $payload['product_uuids'],
        );

        return view('pages.reorder-desk.index', [
            'assignedProducts' => $search['assigned_products'],
            'results' => $search['results'],
            'searched' => $search['searched'],
            'filters' => $payload,
        ]);
    }
}
