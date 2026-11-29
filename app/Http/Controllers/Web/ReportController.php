<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Sale;
use App\Services\Reports\InventoryReportQuery;
use App\Services\Reports\ReportChartService;
use App\Services\Reports\SalesReportQuery;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(
        protected SalesReportQuery $salesReportQuery,
        protected InventoryReportQuery $inventoryReportQuery,
        protected ReportChartService $reportChartService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $branches = Branch::query()->where('status', 'active')->orderBy('name')->get();
        $categories = Category::query()->orderBy('name')->get();

        $filters = $request->only([
            'branch_id',
            'start_date',
            'end_date',
            'category_id',
            'product_id',
            'payment_method',
            'low_stock_only',
        ]);

        // Default to the most recent 30-day window unless the user specifies dates or requests 'all'
        if (empty($filters['start_date']) && empty($filters['end_date']) && $request->query('range') !== 'all') {
            $latestSaleDate = app()->runningUnitTests()
                ? Sale::query()->where('status', 'completed')->max('sale_date')
                : Cache::remember('reports_latest_sale_date', 120, fn () => Sale::query()->where('status', 'completed')->max('sale_date'));

            $anchor = $latestSaleDate ? Carbon::parse((string) $latestSaleDate) : now();
            $filters['end_date'] = $anchor->toDateString();
            $filters['start_date'] = $anchor->copy()->subDays(29)->toDateString();
        }

        $salesReport = $this->salesReportQuery->execute($filters, $user);
        $inventoryReport = $this->inventoryReportQuery->execute($filters, $user);
        $charts = $this->reportChartService->buildCharts($filters, $user, null, $salesReport, $inventoryReport);

        return view('reports.index', [
            'user' => $user,
            'branches' => $branches,
            'categories' => $categories,
            'filters' => $salesReport['filters'],
            'salesReport' => $salesReport,
            'inventoryReport' => $inventoryReport,
            'charts' => $charts['charts'] ?? [],
        ]);
    }
}
