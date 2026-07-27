<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    private const SALES_EXPRESSION = 'od.UnitPrice * od.Quantity * (1 - od.Discount)';

    private const LOW_STOCK_THRESHOLD = 10;

    public function index()
    {
        $range = DB::table('ORDERS')
            ->selectRaw('MIN(DATE(OrderDate)) as min_date, MAX(DATE(OrderDate)) as max_date')
            ->first();

        $startDate = $range->min_date ?? now()->toDateString();
        $endDate = $range->max_date ?? now()->toDateString();
        $dashboardData = $this->buildDashboardData(
            Carbon::parse($startDate)->startOfDay(),
            Carbon::parse($endDate)->endOfDay(),
            'month',
        );

        $recentOrders = DB::table('ORDERS as o')
            ->leftJoin('CUSTOMERS as c', 'c.CustomerID', '=', 'o.CustomerID')
            ->join('ORDER_DETAILS as od', 'od.OrderID', '=', 'o.OrderID')
            ->select('o.OrderID', 'o.OrderDate', 'o.ShipCity', 'c.CompanyName')
            ->selectRaw('SUM('.self::SALES_EXPRESSION.') as TotalPrice')
            ->groupBy('o.OrderID', 'o.OrderDate', 'o.ShipCity', 'c.CompanyName')
            ->orderByDesc('o.OrderDate')
            ->orderByDesc('o.OrderID')
            ->limit(6)
            ->get();

        return view('dashboard', compact(
            'dashboardData',
            'endDate',
            'recentOrders',
            'startDate',
        ));
    }

    public function data(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'grouping' => ['required', Rule::in(['day', 'month', 'year'])],
        ]);

        return response()->json($this->buildDashboardData(
            Carbon::parse($validated['start_date'])->startOfDay(),
            Carbon::parse($validated['end_date'])->endOfDay(),
            $validated['grouping'],
        ));
    }

    /**
     * Build every dashboard visualization from live Northwind records.
     *
     * Customer and product totals describe the complete catalog. Sales, orders,
     * trend, category, product, and customer rankings respect the selected dates.
     * Inventory remains an all-time snapshot to match the inventory report.
     */
    private function buildDashboardData(Carbon $start, Carbon $end, string $grouping): array
    {
        $orderTotals = DB::table('ORDERS as o')
            ->join('ORDER_DETAILS as od', 'od.OrderID', '=', 'o.OrderID')
            ->leftJoin('CUSTOMERS as c', 'c.CustomerID', '=', 'o.CustomerID')
            ->whereBetween('o.OrderDate', [$start, $end])
            ->select('o.OrderID', 'o.OrderDate', 'o.CustomerID', 'c.CompanyName')
            ->selectRaw('SUM('.self::SALES_EXPRESSION.') as order_total')
            ->groupBy('o.OrderID', 'o.OrderDate', 'o.CustomerID', 'c.CompanyName')
            ->get()
            ->map(function ($order) {
                $order->order_total = round((float) $order->order_total, 2);

                return $order;
            });

        $orderedAllTime = DB::table('ORDER_DETAILS')
            ->select('ProductID')
            ->selectRaw('SUM(Quantity) as TotalOrdered')
            ->groupBy('ProductID');

        $lowStockCount = DB::table('PRODUCTS as p')
            ->leftJoinSub(clone $orderedAllTime, 'ordered', 'ordered.ProductID', '=', 'p.ProductID')
            ->whereRaw(
                '(p.UnitsInStock - COALESCE(ordered.TotalOrdered, 0)) <= ?',
                [self::LOW_STOCK_THRESHOLD],
            )
            ->count();

        $periodFormat = match ($grouping) {
            'day' => 'Y-m-d',
            'year' => 'Y',
            default => 'Y-m',
        };

        $salesTrend = $orderTotals
            ->groupBy(fn ($order) => Carbon::parse($order->OrderDate)->format($periodFormat))
            ->map(fn ($orders, $period) => [
                'period' => $period,
                'revenue' => round($orders->sum('order_total'), 2),
                'order_count' => $orders->count(),
            ])
            ->sortBy('period')
            ->values();

        $categorySales = DB::table('ORDERS as o')
            ->join('ORDER_DETAILS as od', 'od.OrderID', '=', 'o.OrderID')
            ->join('PRODUCTS as p', 'p.ProductID', '=', 'od.ProductID')
            ->leftJoin('CATEGORIES as c', 'c.CategoryID', '=', 'p.CategoryID')
            ->whereBetween('o.OrderDate', [$start, $end])
            ->selectRaw("COALESCE(c.CategoryName, 'Uncategorized') as category")
            ->selectRaw('SUM('.self::SALES_EXPRESSION.') as revenue')
            ->groupBy('c.CategoryID', 'c.CategoryName')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => [
                'category' => $row->category,
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->values();

        $topProducts = DB::table('ORDERS as o')
            ->join('ORDER_DETAILS as od', 'od.OrderID', '=', 'o.OrderID')
            ->join('PRODUCTS as p', 'p.ProductID', '=', 'od.ProductID')
            ->whereBetween('o.OrderDate', [$start, $end])
            ->select('p.ProductID', 'p.ProductName')
            ->selectRaw('SUM(od.Quantity) as units_sold')
            ->selectRaw('SUM('.self::SALES_EXPRESSION.') as revenue')
            ->groupBy('p.ProductID', 'p.ProductName')
            ->orderByDesc('units_sold')
            ->orderBy('p.ProductName')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'product' => $row->ProductName,
                'units_sold' => (int) $row->units_sold,
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->values();

        $inventory = DB::table('PRODUCTS as p')
            ->leftJoinSub(clone $orderedAllTime, 'ordered', 'ordered.ProductID', '=', 'p.ProductID')
            ->select('p.ProductID', 'p.ProductName', 'p.UnitsInStock')
            ->selectRaw('COALESCE(ordered.TotalOrdered, 0) as TotalOrdered')
            ->selectRaw('(p.UnitsInStock - COALESCE(ordered.TotalOrdered, 0)) as AvailableQuantity')
            ->orderBy('AvailableQuantity')
            ->orderBy('p.ProductName')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'product' => $row->ProductName,
                'units_in_stock' => (int) $row->UnitsInStock,
                'total_ordered' => (int) $row->TotalOrdered,
                'available_quantity' => (int) $row->AvailableQuantity,
            ])
            ->values();

        $topCustomers = $orderTotals
            ->groupBy(fn ($order) => $order->CustomerID ?? 'guest')
            ->map(function ($orders) {
                $customer = $orders->first();

                return [
                    'customer' => $customer->CompanyName ?? $customer->CustomerID ?? 'Guest customer',
                    'order_count' => $orders->count(),
                    'revenue' => round($orders->sum('order_total'), 2),
                ];
            })
            ->sortByDesc('revenue')
            ->take(10)
            ->values();

        $orderCount = $orderTotals->count();
        $totalSales = round($orderTotals->sum('order_total'), 2);

        return [
            'summary' => [
                'total_sales' => $totalSales,
                'orders' => $orderCount,
                'customers' => DB::table('CUSTOMERS')->count(),
                'products' => DB::table('PRODUCTS')->count(),
                'low_stock' => $lowStockCount,
                'average_order' => $orderCount > 0 ? round($totalSales / $orderCount, 2) : 0,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'low_stock_threshold' => self::LOW_STOCK_THRESHOLD,
            ],
            'charts' => [
                'sales_trend' => $salesTrend,
                'category_sales' => $categorySales,
                'top_products' => $topProducts,
                'inventory' => $inventory,
                'top_customers' => $topCustomers,
            ],
        ];
    }
}
