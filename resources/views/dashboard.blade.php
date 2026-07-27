@extends('layouts.app')

@section('title', 'Analytics Dashboard')
@section('topbar', 'Operations Analytics')
@section('page', 'dashboard')

@section('content')
    <div class="page-heading dashboard-heading">
        <div>
            <div class="eyebrow">Analytics overview</div>
            <h1 class="page-title">Northwind performance at a glance</h1>
            <p class="page-description">Follow sales movement, product demand, customer value, and inventory pressure using live Northwind records.</p>
        </div>
        <a class="btn btn-outline-primary" href="{{ route('reports.sales') }}">Open detailed sales report</a>
    </div>

    <div class="card surface-card dashboard-filter-card mb-4">
        <div class="card-body">
            <form id="dashboardFilterForm" action="{{ route('dashboard.data') }}" method="get">
                <div class="row g-3 align-items-end">
                    <div class="col-sm-6 col-xl-3">
                        <label class="form-label" for="dashboard_start_date">Start date</label>
                        <input
                            class="form-control"
                            id="dashboard_start_date"
                            name="start_date"
                            type="date"
                            value="{{ $startDate }}"
                            max="{{ $endDate }}"
                            required
                        >
                    </div>
                    <div class="col-sm-6 col-xl-3">
                        <label class="form-label" for="dashboard_end_date">End date</label>
                        <input
                            class="form-control"
                            id="dashboard_end_date"
                            name="end_date"
                            type="date"
                            value="{{ $endDate }}"
                            min="{{ $startDate }}"
                            max="{{ $endDate }}"
                            required
                        >
                    </div>
                    <div class="col-sm-6 col-xl-3">
                        <label class="form-label" for="dashboard_grouping">Sales trend grouping</label>
                        <select class="form-select" id="dashboard_grouping" name="grouping" required>
                            <option value="day">Daily</option>
                            <option value="month" selected>Monthly</option>
                            <option value="year">Yearly</option>
                        </select>
                    </div>
                    <div class="col-sm-6 col-xl-3 d-grid">
                        <button class="btn btn-primary" type="submit">
                            <span class="dashboard-filter-label">Update dashboard</span>
                            <span class="spinner-border spinner-border-sm d-none dashboard-filter-spinner" aria-hidden="true"></span>
                        </button>
                    </div>
                </div>
                <div class="dashboard-filter-status mt-3" id="dashboardFilterStatus" role="status" aria-live="polite">
                    Showing records from
                    <strong>{{ \Carbon\Carbon::parse($startDate)->format('M d, Y') }}</strong>
                    to
                    <strong>{{ \Carbon\Carbon::parse($endDate)->format('M d, Y') }}</strong>.
                    Catalog and inventory metrics remain all-time snapshots.
                </div>
            </form>
        </div>
    </div>

    <div class="dashboard-metric-grid mb-4" aria-label="Northwind summary metrics">
        <article class="surface-card metric-card dashboard-metric">
            <span class="metric-accent metric-accent-sales" aria-hidden="true"></span>
            <div class="metric-label">Total sales</div>
            <div class="metric-value" id="dashboardTotalSales">${{ number_format($dashboardData['summary']['total_sales'], 2) }}</div>
            <div class="metric-note" id="dashboardAverageOrder">
                ${{ number_format($dashboardData['summary']['average_order'], 2) }} average order
            </div>
        </article>
        <article class="surface-card metric-card dashboard-metric">
            <span class="metric-accent metric-accent-orders" aria-hidden="true"></span>
            <div class="metric-label">Orders</div>
            <div class="metric-value" id="dashboardOrderCount">{{ number_format($dashboardData['summary']['orders']) }}</div>
            <div class="metric-note">Within the selected dates</div>
        </article>
        <article class="surface-card metric-card dashboard-metric">
            <span class="metric-accent metric-accent-customers" aria-hidden="true"></span>
            <div class="metric-label">Customers</div>
            <div class="metric-value" id="dashboardCustomerCount">{{ number_format($dashboardData['summary']['customers']) }}</div>
            <div class="metric-note">Complete customer directory</div>
        </article>
        <article class="surface-card metric-card dashboard-metric">
            <span class="metric-accent metric-accent-products" aria-hidden="true"></span>
            <div class="metric-label">Products</div>
            <div class="metric-value" id="dashboardProductCount">{{ number_format($dashboardData['summary']['products']) }}</div>
            <div class="metric-note">Products in the catalog</div>
        </article>
        <article class="surface-card metric-card dashboard-metric">
            <span class="metric-accent metric-accent-stock" aria-hidden="true"></span>
            <div class="metric-label">Low availability</div>
            <div class="metric-value" id="dashboardLowStockCount">{{ number_format($dashboardData['summary']['low_stock']) }}</div>
            <div class="metric-note">
                Available quantity at or below {{ $dashboardData['summary']['low_stock_threshold'] }}
            </div>
        </article>
    </div>

    <section aria-labelledby="dashboardVisualizationsTitle">
        <div class="section-heading">
            <div>
                <div class="eyebrow">Data visualizations</div>
                <h2 class="h4 fw-bold mb-1" id="dashboardVisualizationsTitle">Performance and operational signals</h2>
                <p class="small text-secondary mb-0">Chart totals come from the same recorded unit prices, quantities, and discounts used by the report tables.</p>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-xl-8">
                <article class="card surface-card chart-card h-100" data-chart-card="salesTrend">
                    <div class="card-header chart-card-header">
                        <div>
                            <h3 class="h6 mb-1 fw-bold">Sales trend</h3>
                            <p class="small text-secondary mb-0">Discounted revenue over the selected period</p>
                        </div>
                        <span class="chart-key"><span class="chart-key-dot chart-key-green"></span>Revenue</span>
                    </div>
                    <div class="card-body">
                        <div class="chart-shell chart-shell-wide">
                            <div class="chart-loading" aria-hidden="true">
                                <span class="spinner-border spinner-border-sm"></span>
                                Loading chart
                            </div>
                            <div class="chart-message chart-empty d-none">No sales were recorded in this date range.</div>
                            <div class="chart-message chart-error d-none">Sales trend could not be loaded.</div>
                            <canvas id="salesTrendChart" role="img" aria-label="Line chart of discounted sales revenue over time"></canvas>
                        </div>
                    </div>
                </article>
            </div>

            <div class="col-xl-4">
                <article class="card surface-card chart-card h-100" data-chart-card="categorySales">
                    <div class="card-header chart-card-header">
                        <div>
                            <h3 class="h6 mb-1 fw-bold">Sales by category</h3>
                            <p class="small text-secondary mb-0">Share of discounted revenue</p>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="chart-shell chart-shell-doughnut">
                            <div class="chart-loading" aria-hidden="true">
                                <span class="spinner-border spinner-border-sm"></span>
                                Loading chart
                            </div>
                            <div class="chart-message chart-empty d-none">No category sales were recorded in this date range.</div>
                            <div class="chart-message chart-error d-none">Category sales could not be loaded.</div>
                            <canvas id="categorySalesChart" role="img" aria-label="Doughnut chart showing sales revenue by product category"></canvas>
                        </div>
                    </div>
                </article>
            </div>

            <div class="col-xl-6">
                <article class="card surface-card chart-card h-100" data-chart-card="topProducts">
                    <div class="card-header chart-card-header">
                        <div>
                            <h3 class="h6 mb-1 fw-bold">Top-selling products</h3>
                            <p class="small text-secondary mb-0">Top 10 products ranked by units sold</p>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="chart-shell chart-shell-tall">
                            <div class="chart-loading" aria-hidden="true">
                                <span class="spinner-border spinner-border-sm"></span>
                                Loading chart
                            </div>
                            <div class="chart-message chart-empty d-none">No products were sold in this date range.</div>
                            <div class="chart-message chart-error d-none">Product performance could not be loaded.</div>
                            <canvas id="topProductsChart" role="img" aria-label="Horizontal bar chart ranking products by units sold"></canvas>
                        </div>
                    </div>
                </article>
            </div>

            <div class="col-xl-6">
                <article class="card surface-card chart-card h-100" data-chart-card="inventory">
                    <div class="card-header chart-card-header">
                        <div>
                            <h3 class="h6 mb-1 fw-bold">Inventory pressure</h3>
                            <p class="small text-secondary mb-0">Ten products with the lowest calculated availability</p>
                        </div>
                        <a class="chart-card-link" href="{{ route('reports.inventory') }}">Full report</a>
                    </div>
                    <div class="card-body">
                        <div class="chart-shell chart-shell-tall">
                            <div class="chart-loading" aria-hidden="true">
                                <span class="spinner-border spinner-border-sm"></span>
                                Loading chart
                            </div>
                            <div class="chart-message chart-empty d-none">No inventory records are available.</div>
                            <div class="chart-message chart-error d-none">Inventory data could not be loaded.</div>
                            <canvas id="inventoryChart" role="img" aria-label="Horizontal bar chart comparing stock, ordered units, and available quantity"></canvas>
                        </div>
                    </div>
                </article>
            </div>

            <div class="col-12">
                <article class="card surface-card chart-card" data-chart-card="topCustomers">
                    <div class="card-header chart-card-header">
                        <div>
                            <h3 class="h6 mb-1 fw-bold">Highest-value customers</h3>
                            <p class="small text-secondary mb-0">Top 10 customers ranked by discounted order revenue</p>
                        </div>
                        <a class="chart-card-link" href="{{ route('customers.index') }}">Customer directory</a>
                    </div>
                    <div class="card-body">
                        <div class="chart-shell chart-shell-customer">
                            <div class="chart-loading" aria-hidden="true">
                                <span class="spinner-border spinner-border-sm"></span>
                                Loading chart
                            </div>
                            <div class="chart-message chart-empty d-none">No customer orders were recorded in this date range.</div>
                            <div class="chart-message chart-error d-none">Customer performance could not be loaded.</div>
                            <canvas id="topCustomersChart" role="img" aria-label="Bar chart ranking customers by discounted order revenue"></canvas>
                        </div>
                    </div>
                </article>
            </div>
        </div>
    </section>

    <div class="row g-4 mt-1">
        <div class="col-xl-8">
            <div class="card surface-card h-100">
                <div class="card-header d-flex align-items-center justify-content-between gap-3">
                    <div>
                        <h2 class="h6 mb-1 fw-bold">Recent orders</h2>
                        <p class="small text-secondary mb-0">Latest transactions in the Northwind database</p>
                    </div>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('orders.index') }}">Explore orders</a>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Order ID</th>
                                <th>Customer</th>
                                <th>Date</th>
                                <th>Ship City</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentOrders as $order)
                                <tr>
                                    <td class="fw-bold text-primary">#{{ $order->OrderID }}</td>
                                    <td>{{ $order->CompanyName ?? 'Guest customer' }}</td>
                                    <td>{{ \Carbon\Carbon::parse($order->OrderDate)->format('M d, Y') }}</td>
                                    <td>{{ $order->ShipCity ?? '—' }}</td>
                                    <td class="text-end fw-semibold">${{ number_format($order->TotalPrice, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card surface-card h-100">
                <div class="card-header">
                    <h2 class="h6 mb-1 fw-bold">Quick actions</h2>
                    <p class="small text-secondary mb-0">Move from insight to the supporting records</p>
                </div>
                <div class="card-body d-grid gap-2">
                    <a class="quick-link" href="{{ route('customers.index') }}">
                        <span><strong>Find a customer</strong><small class="d-block text-secondary">Search and edit customer records</small></span>
                        <span aria-hidden="true">→</span>
                    </a>
                    <a class="quick-link" href="{{ route('products.index') }}">
                        <span><strong>Manage products</strong><small class="d-block text-secondary">Review prices and stock levels</small></span>
                        <span aria-hidden="true">→</span>
                    </a>
                    <a class="quick-link" href="{{ route('reports.sales') }}">
                        <span><strong>Run sales report</strong><small class="d-block text-secondary">Review every order in a date range</small></span>
                        <span aria-hidden="true">→</span>
                    </a>
                    <a class="quick-link" href="{{ route('reports.inventory') }}">
                        <span><strong>Check inventory</strong><small class="d-block text-secondary">Inspect exact availability calculations</small></span>
                        <span aria-hidden="true">→</span>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script type="application/json" id="dashboardInitialData">@json($dashboardData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)</script>
@endsection
