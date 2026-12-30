<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\SupplierDashboardOrdersOverviewService;
use App\Services\Dashboard\SupplierDashboardSalesService;
use App\Services\Dashboard\SupplierDashboardSummaryService;
use App\Services\Dashboard\SupplierDashboardTablesService;
use Feeder\Core\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const SALES_PERIODS = [
        'today' => 'today',
        'this_month' => 'month',
        'this_year' => 'year',
        'all_time' => 'all',
    ];

    public function __construct(
        private readonly SupplierDashboardOrdersOverviewService $ordersOverview,
        private readonly SupplierDashboardSalesService $sales,
        private readonly SupplierDashboardSummaryService $summary,
        private readonly SupplierDashboardTablesService $tables,
    ) {}

    public function __invoke(Request $request): View
    {
        $actor = Auth::user();
        $supplierId = $actor instanceof User
            ? $this->ordersOverview->supplierPrincipalIdFor($actor)
            : 0;
        $selection = $this->salesPeriod($request);
        $legacy = $request->query('sales_period');
        if (is_string($legacy) && in_array($legacy, ['month', 'year', 'all'], true)) {
            $selection = array_search($legacy, self::SALES_PERIODS, true);
        }
        $productFilters = $this->productFilters($request);

        return view('pages.main.dashboard', [
            'ordersOverview' => $actor instanceof User
                ? $this->ordersOverview->countsFor($actor)
                : $this->ordersOverview->emptyCounts(),
            'salesChart' => $this->sales->forSupplier($supplierId, self::SALES_PERIODS[$selection]),
            'dashboardSummary' => $actor instanceof User && $supplierId > 0
                ? $this->summary->forSupplier($supplierId, (int) $actor->company_id)
                : $this->summary->emptySummary(),
            'topProducts' => $this->tables->topSellingProducts(
                $supplierId,
                $productFilters['date_from'],
                $productFilters['date_to'],
                $productFilters['search'],
                $productFilters['page'],
            ),
            'topProductFilters' => $productFilters,
            'couriers' => $this->tables->couriersForSupplier($supplierId),
            'salesPeriod' => $selection,
        ]);
    }

    public function salesData(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $supplierId = $this->ordersOverview->supplierPrincipalIdFor($actor);
        abort_unless($supplierId > 0, 403);

        $chart = $this->sales->forSupplier($supplierId, self::SALES_PERIODS[$this->salesPeriod($request)]);

        return response()->json([
            'labels' => $chart['labels'],
            'orders' => $chart['orders'],
            'sales' => $chart['sales'],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function topProductsData(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        $supplierId = $this->ordersOverview->supplierPrincipalIdFor($actor);
        abort_unless($supplierId > 0, 403);

        $filters = $this->productFilters($request);
        $topProducts = $this->tables->topSellingProducts(
            $supplierId,
            $filters['date_from'],
            $filters['date_to'],
            $filters['search'],
            $filters['page'],
        );

        return response()->json([
            'html' => view('pages.main.partials.top-selling-products-results', [
                'topProducts' => $topProducts,
            ])->render(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function salesPeriod(Request $request): string
    {
        $period = $request->query('sales_period', 'this_year');

        return is_string($period) && isset(self::SALES_PERIODS[$period]) ? $period : 'this_year';
    }

    /**
     * @return array{date_from: string|null, date_to: string|null, search: string|null, page: int}
     */
    private function productFilters(Request $request): array
    {
        $filters = Validator::make($request->query(), [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ])->validate();

        return [
            'date_from' => $filters['date_from'] ?? null,
            'date_to' => $filters['date_to'] ?? null,
            'search' => isset($filters['search']) ? trim($filters['search']) : null,
            'page' => (int) ($filters['page'] ?? 1),
        ];
    }
}
