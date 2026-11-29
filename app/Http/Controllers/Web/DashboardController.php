<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Ai\MorningBriefingService;
use App\Services\DashboardWidgetService;
use App\Services\Reports\ReportChartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class DashboardController extends Controller
{
    public function __construct(
        protected DashboardWidgetService $widgetService,
        protected MorningBriefingService $briefingService,
        protected ReportChartService $chartService
    ) {}

    /**
     * Redirect authenticated user to their role-specific landing dashboard.
     */
    public function index(Request $request): RedirectResponse|View
    {
        $user = $request->user();

        if ($user && $user->role) {
            $map = config('permissions.role_redirect_map', []);
            $roleName = $user->role->name;

            if (isset($map[$roleName])) {
                return redirect()->to($map[$roleName]);
            }
        }

        return view('dashboard', [
            'user' => $user,
            'roleConfig' => null,
            'widgets' => [],
        ]);
    }

    /**
     * Display the role-specific workspace dashboard.
     */
    public function show(Request $request, string $role): View
    {
        $user = $request->user();
        $normalizedSlug = Str::kebab(str_replace('_', '-', $role));
        $dashboards = config('permissions.role_dashboards', []);

        if (!isset($dashboards[$normalizedSlug])) {
            abort(Response::HTTP_NOT_FOUND, 'Dashboard not found.');
        }

        $roleConfig = $dashboards[$normalizedSlug];

        if (!$user->isAdmin() && !$user->hasRole($roleConfig['role_name']) && !$user->hasRole($normalizedSlug)) {
            abort(Response::HTTP_FORBIDDEN, 'Access denied. You do not have permission to access this dashboard.');
        }

        $widgetCacheKey = sprintf('dashboard_widgets_v1:%d:%s', $user->id, $normalizedSlug);
        $widgets = app()->runningUnitTests()
            ? $this->widgetService->getWidgetsForRole($user, $normalizedSlug)
            : Cache::remember($widgetCacheKey, 60, fn () => $this->widgetService->getWidgetsForRole($user, $normalizedSlug));
        $briefing = $this->briefingService->getBriefing(
            $user,
            $normalizedSlug,
            $request->boolean('refresh_briefing')
        );

        $chartCacheKey = sprintf('dashboard_charts_v1:%d:%s', $user->id, $normalizedSlug);
        $buildCharts = function () use ($user): array {
            $filters = [
                'date_from' => now()->subDays(30)->toDateString(),
                'date_to' => now()->toDateString(),
            ];

            return [
                'sales_trend' => $this->chartService->buildCharts($filters, $user, 'sales_trend'),
                'stock_risk' => $this->chartService->buildCharts($filters, $user, 'stock_risk'),
            ];
        };

        $dashboardCharts = app()->runningUnitTests()
            ? $buildCharts()
            : Cache::remember($chartCacheKey, 60, $buildCharts);

        return view('dashboard', [
            'user' => $user,
            'roleConfig' => $roleConfig,
            'roleSlug' => $normalizedSlug,
            'permissions' => $user->getPermissions(),
            'widgets' => $widgets,
            'briefing' => $briefing,
            'dashboardCharts' => $dashboardCharts,
        ]);
    }
}
