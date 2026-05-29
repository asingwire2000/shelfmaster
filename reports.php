<?php
/**
 * Reports & Analytics Page
 * 
 * Provides visual and tabular insights into business performance.
 * Features:
 * - Date range filtering
 * - Financial summary (Revenue, Profit, Margins)
 * - Stock valuation
 * - Top performing products chart
 * - Daily sales performance table
 */
require __DIR__ . '/bootstrap.php';
require_staff();

// Get date range from query params or default to last 30 days
$startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');

// --- DATA FETCHING ---

// Stock Summary: Total items and valuation
$stockSummary = $pdo->query("
    SELECT 
        COUNT(*) as total_products,
        SUM(quantity_on_hand) as total_quantity,
        SUM(quantity_on_hand * cost_price) as total_value
    FROM products
")->fetch();

// Stock Movements by Type
$movementsByType = $pdo->query("
    SELECT 
        movement_type,
        COUNT(*) as count,
        SUM(quantity) as total_quantity
    FROM stock_movements
    WHERE created_at BETWEEN '$startDate 00:00:00' AND '$endDate 23:59:59'
    GROUP BY movement_type
    ORDER BY count DESC
")->fetchAll();

// Top Products by Movement
$topProducts = $pdo->query("
    SELECT 
        p.name,
        p.product_code,
        COUNT(sm.id) as movement_count,
        SUM(ABS(sm.quantity)) as total_moved
    FROM products p
    LEFT JOIN stock_movements sm ON p.id = sm.product_id
    WHERE sm.created_at BETWEEN '$startDate 00:00:00' AND '$endDate 23:59:59'
    GROUP BY p.id
    ORDER BY movement_count DESC
    LIMIT 10
")->fetchAll();

// Low Stock Products

// Stock Value by Category
$valueByCategory = $pdo->query("
    SELECT 
        c.name as category_name,
        COUNT(p.id) as product_count,
        SUM(p.quantity_on_hand) as total_quantity,
        SUM(p.quantity_on_hand * p.cost_price) as total_value
    FROM categories c
    LEFT JOIN products p ON c.id = p.category_id
    GROUP BY c.id
    ORDER BY total_value DESC
")->fetchAll();

// Financial Performance (Daily Sales & Profit)
$financials = $pdo->query("
    SELECT 
        DATE(s.created_at) as sale_date,
        COUNT(DISTINCT s.id) as total_orders,
        SUM(si.subtotal) as revenue,
        SUM(si.quantity * si.cost_price) as cogs
    FROM sales s
    JOIN sale_items si ON s.id = si.sale_id
    WHERE s.created_at BETWEEN '$startDate 00:00:00' AND '$endDate 23:59:59'
    GROUP BY DATE(s.created_at)
    ORDER BY sale_date ASC
")->fetchAll();

// Calculate totals for summary
$totalRevenue = 0;
$totalProfit = 0;
$totalOrders = 0;
$chartLabels = [];
$chartRevenue = [];
$chartProfit = [];

foreach ($financials as $day) {
    $revenue = $day['revenue'];
    $cost = $day['cogs'];
    $profit = $revenue - $cost;
    
    $totalRevenue += $revenue;
    $totalProfit += $profit;
    $totalOrders += $day['total_orders'];
    
    $chartLabels[] = date('M d', strtotime($day['sale_date']));
    $chartRevenue[] = $revenue;
    $chartProfit[] = $profit;
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0">Reports & Analytics</h1>
        <p class="text-muted">Inventory insights and financial performance.</p>
    </div>
    <form method="get" class="d-flex gap-2">
        <input type="date" name="start_date" class="form-control" value="<?php echo html_escape($startDate); ?>" required>
        <input type="date" name="end_date" class="form-control" value="<?php echo html_escape($endDate); ?>" required>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-funnel"></i> Filter
        </button>
    </form>
</div>

<!-- Financial Summary Cards -->
<div class="row g-4 mb-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <div class="bg-success bg-opacity-10 text-success rounded p-3">
                            <i class="bi bi-cash-coin fs-4"></i>
                        </div>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h6 class="text-muted mb-1">Total Revenue</h6>
                        <h3 class="mb-0">UGX <?php echo number_format($totalRevenue); ?></h3>
                        <small class="text-muted"><?php echo number_format($totalOrders); ?> Orders</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <div class="bg-primary bg-opacity-10 text-primary rounded p-3">
                            <i class="bi bi-graph-up-arrow fs-4"></i>
                        </div>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h6 class="text-muted mb-1">Total Profit</h6>
                        <h3 class="mb-0">UGX <?php echo number_format($totalProfit); ?></h3>
                        <small class="text-success fw-bold">
                            <?php echo $totalRevenue > 0 ? round(($totalProfit / $totalRevenue) * 100, 1) : 0; ?>% Margin
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Existing Stock Summary Cards -->
    <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <div class="bg-info bg-opacity-10 text-info rounded p-3">
                            <i class="bi bi-box-seam fs-4"></i>
                        </div>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h6 class="text-muted mb-1">Stock Value</h6>
                        <h3 class="mb-0">UGX <?php echo number_format($stockSummary['total_value'] ?? 0); ?></h3>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Financial Charts and Tables -->
<div class="row g-4 mb-4">
    <!-- Revenue vs Profit Chart -->
    <div class="col-lg-12">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white">
                <h5 class="mb-0">Daily Revenue</h5>
            </div>
            <div class="card-body">
                <canvas id="financialChart" style="height: 300px;"></canvas>
            </div>
        </div>
    </div>
</div>


<div class="row g-4 mb-4">
    <!-- Top Products by Movement -->
    <div class="col-lg-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-0">Top Products by Activity</h5>
                    <small class="text-muted"><?php echo html_escape($startDate); ?> to <?php echo html_escape($endDate); ?></small>
                </div>
                <a href="product_reports.php?start_date=<?php echo urlencode($startDate); ?>&end_date=<?php echo urlencode($endDate); ?>" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-table"></i> View Full Report
                </a>
            </div>
            <div class="card-body">
                <?php if ($topProducts): ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th class="text-end">Movements</th>
                                    <th class="text-end">Total Moved</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($topProducts as $product): ?>
                                    <tr>
                                        <td>
                                            <div><?php echo html_escape($product['name']); ?></div>
                                            <small class="text-muted"><?php echo html_escape($product['product_code']); ?></small>
                                        </td>
                                        <td class="text-end"><?php echo number_format($product['movement_count'] ?? 0); ?></td>
                                        <td class="text-end"><?php echo number_format($product['total_moved'] ?? 0); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center py-4">No product movements in selected period.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Daily Performance Table -->
<div class="row g-4 mb-4">
    <div class="col-lg-12">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white">
                <h5 class="mb-0">Daily Performance</h5>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                    <table class="table table-hover mb-0">
                        <thead class="table-light sticky-top">
                            <tr>
                                <th class="ps-3">Date</th>
                                <th class="text-end">Orders</th>
                                <th class="text-end">Revenue</th>
                                <th class="text-end">Cost</th>
                                <th class="text-end pe-3">Profit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($financials)): ?>
                                <tr><td colspan="5" class="text-center py-4 text-muted">No sales in period</td></tr>
                            <?php else: ?>
                                <?php foreach (array_reverse($financials) as $day): 
                                    $profit = $day['revenue'] - $day['cogs'];
                                ?>
                                <tr>
                                    <td class="ps-3"><?php echo date('M d, Y', strtotime($day['sale_date'])); ?></td>
                                    <td class="text-end"><?php echo number_format($day['total_orders']); ?></td>
                                    <td class="text-end"><?php echo number_format($day['revenue']); ?></td>
                                    <td class="text-end text-muted"><?php echo number_format($day['cogs']); ?></td>
                                    <td class="text-end pe-3 <?php echo $profit >= 0 ? 'text-success' : 'text-danger'; ?>">
                                        <?php echo number_format($profit); ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Chart JS Script -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.0.0"></script>
<script>
    const ctx = document.getElementById('financialChart');
    if (ctx) {
        // Register the plugin to all charts:
        Chart.register(ChartDataLabels);
        
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($chartLabels); ?>,
                datasets: [{
                    label: 'Revenue',
                    data: <?php echo json_encode($chartRevenue); ?>,
                    backgroundColor: '#0d6efd',
                    borderRadius: 4,
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    datalabels: {
                        color: '#fff',
                        anchor: 'end',
                        align: 'start',
                        offset: -4,
                        font: {
                            weight: 'bold',
                            size: 10
                        },
                        formatter: function(value) {
                             if (value >= 1000000) return (value/1000000).toFixed(1) + 'M';
                             if (value >= 1000) return (value/1000).toFixed(1) + 'k';
                             return value;
                        }
                    },
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: 'rgba(255, 255, 255, 0.95)',
                        titleColor: '#000',
                        bodyColor: '#666',
                        borderColor: '#ddd',
                        borderWidth: 1,
                        padding: 12,
                        displayColors: false,
                        callbacks: {
                            label: function(context) {
                                return 'Revenue: UGX ' + context.parsed.y.toLocaleString();
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            borderDash: [2, 4],
                            color: '#e9ecef'
                        },
                        ticks: {
                            callback: function(value) {
                                if (value >= 1000000) return (value/1000000).toFixed(1) + 'M';
                                if (value >= 1000) return (value/1000).toFixed(0) + 'k';
                                return value;
                            }
                        }
                    },
                    x: {
                        grid: { display: false }
                    }
                }
            }
        });
    }
</script>

<div class="row g-4 mb-4">
    <!-- Stock Movements by Type -->
    <div class="col-lg-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0">Stock Movements by Type</h5>
                <small class="text-muted"><?php echo html_escape($startDate); ?> to <?php echo html_escape($endDate); ?></small>
            </div>
            <div class="card-body">
                <?php if ($movementsByType): ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Type</th>
                                    <th class="text-end">Count</th>
                                    <th class="text-end">Total Qty</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($movementsByType as $movement): ?>
                                    <tr>
                                        <td>
                                            <span class="badge text-bg-secondary text-uppercase">
                                                <?php echo html_escape($movement['movement_type']); ?>
                                            </span>
                                        </td>
                                        <td class="text-end"><?php echo number_format($movement['count'] ?? 0); ?></td>
                                        <td class="text-end"><?php echo number_format($movement['total_quantity'] ?? 0); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center py-4">No movements in selected period.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Stock Value by Category -->
    <div class="col-lg-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0">Stock Value by Category</h5>
            </div>
            <div class="card-body">
                <?php if ($valueByCategory): ?>
                    <div class="table-responsive">
                        <table class="table table-sm">
                            <thead>
                                <tr>
                                    <th>Category</th>
                                    <th class="text-end">Products</th>
                                    <th class="text-end">Quantity</th>
                                    <th class="text-end">Value</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($valueByCategory as $category): ?>
                                    <tr>
                                        <td><?php echo html_escape($category['category_name']); ?></td>
                                        <td class="text-end"><?php echo number_format($category['product_count'] ?? 0); ?></td>
                                        <td class="text-end"><?php echo number_format($category['total_quantity'] ?? 0); ?></td>
                                        <td class="text-end">UGX <?php echo number_format($category['total_value'] ?? 0, 0); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p class="text-muted text-center py-4">No data available.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    </div>
</div>


<?php include __DIR__ . '/includes/footer.php'; ?>
