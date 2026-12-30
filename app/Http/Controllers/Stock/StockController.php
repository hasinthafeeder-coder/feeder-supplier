<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Services\Inventory\SupplierInventoryAccess;
use Feeder\Core\Models\User;
use Feeder\Core\Services\StockListService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class StockController extends Controller
{
    public function __construct(
        private readonly StockListService $stockListService,
        private readonly SupplierInventoryAccess $inventoryAccess,
    ) {}

    public function index(Request $request): View
    {
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);
        $supplierIds = $this->inventoryAccess->visibleSupplierIds($actor);
        $search = trim((string) $request->input('search', ''));
        $stockStatus = (string) $request->input('stock_status', '');

        return view('pages.stock.list', [
            'variants' => $this->stockListService->paginateForSupplier($supplierIds, $search, $stockStatus),
            'counts' => $this->stockListService->supplierCounts($supplierIds),
            'filters' => [
                'search' => $search,
                'stock_status' => in_array($stockStatus, ['in_stock', 'out_of_stock'], true) ? $stockStatus : '',
            ],
        ]);
    }
}
