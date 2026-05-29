<?php
// Include the bootstrap file to initialize the app (DB connection, session, helpers)
require __DIR__ . '/bootstrap.php';

// Enforce login: Redirects to login page if the user is not authenticated
require_login();

// specific check for timeout parameter to display message
if (isset($_GET['timeout'])) {
    // This is handled in login.php, but good to know
}

// Retrieve the current logged-in user's data
$user = current_user();

// --- Date Range Logic ---
// The dashboard supports filtering key metrics by date range.
// We capture the 'range' parameter from the GET request.
$range = $_GET['range'] ?? '';
$startDate = null;
$endDate = null;
$dateLabel = 'All Time';

switch ($range) {
    case '7_days':
        $startDate = date('Y-m-d', strtotime('-7 days'));
        $dateLabel = 'Last 7 Days';
        break;
    case '30_days':
        $startDate = date('Y-m-d', strtotime('-30 days'));
        $dateLabel = 'Last 30 Days';
        break;
    case '90_days':
        $startDate = date('Y-m-d', strtotime('-90 days'));
        $dateLabel = 'Last 90 Days';
        break;
    case 'this_month':
        $startDate = date('Y-m-01');
        $dateLabel = 'This Month';
        break;
    case 'last_month':
        $startDate = date('Y-m-01', strtotime('last month'));
        $endDate = date('Y-m-t', strtotime('last month')); // Special case for end date
        $dateLabel = 'Last Month';
        break;
    case 'this_year':
        $startDate = date('Y-01-01');
        $dateLabel = 'This Year';
        break;
    default:
        // No range selected - show all data
        $range = '';
        break;
}

// Helper for date condition (for sales table with alias 's')
$dateCondition = "created_at IS NOT NULL"; // Default: no date filter (always true)
if ($startDate) {
    if ($range === 'last_month' && $endDate) {
        $dateCondition = "created_at >= '$startDate' AND created_at <= '$endDate 23:59:59'";
    } else {
        $dateCondition = "created_at >= '$startDate'";
    }
}

// --- Key Metrics (Global - Current State) ---
// Note: Stock levels are current state, so date range doesn't apply to "Current Stock" usually.
// However, we can apply it to "Revenue" and "Charts".
$totalProducts = $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
$totalSuppliers = $pdo->query('SELECT COUNT(*) FROM suppliers')->fetchColumn();
$totalCustomers = $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
$lowStock = $pdo->query('SELECT COUNT(*) FROM products WHERE quantity_on_hand <= reorder_level')->fetchColumn();
$outOfStock = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE quantity_on_hand <= 0')->fetchColumn();

// Expiry Tracking
$expiredCount = $pdo->query("SELECT COUNT(*) FROM products WHERE expiry_date IS NOT NULL AND expiry_date < CURDATE()")->fetchColumn();
$expiringSoonCount = $pdo->query("SELECT COUNT(*) FROM products WHERE expiry_date IS NOT NULL AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)")->fetchColumn();

// Calculate shortage value (potential lost revenue from shortage)
$shortageData = $pdo->query("
    SELECT 
        SUM(CASE 
            WHEN quantity_on_hand <= 0 THEN (reorder_level - quantity_on_hand) * sale_price 
            WHEN quantity_on_hand <= reorder_level THEN (reorder_level - quantity_on_hand) * sale_price
            ELSE 0 
        END) as retail_shortage,
        SUM(CASE 
            WHEN quantity_on_hand <= 0 THEN (reorder_level - quantity_on_hand) * wholesale_price 
            WHEN quantity_on_hand <= reorder_level THEN (reorder_level - quantity_on_hand) * wholesale_price
            ELSE 0 
        END) as wholesale_shortage
    FROM products 
    WHERE quantity_on_hand <= reorder_level
")->fetch();

$retailShortageValue = $shortageData['retail_shortage'] ?? 0;
$wholesaleShortageValue = $shortageData['wholesale_shortage'] ?? 0;


// --- Financials (Admins) - Filtered by Range ---
$totalRevenue = 0;
$retailRevenue = 0;
$wholesaleRevenue = 0;
$periodCOGS = 0;
$retailCOGS = 0;
$wholesaleCOGS = 0;
$periodExpenses = 0;
$periodNetProfit = 0;
$retailProfit = 0;
$wholesaleProfit = 0;

if (in_array($user['role'], ['super_admin', 'director', 'admin'])) {
    // Sales Logic - Broken down by type
    $salesData = $pdo->query("
        SELECT 
            s.sale_type,
            SUM(si.subtotal) as revenue,
            SUM(si.quantity * si.cost_price) as cogs
        FROM sales s
        JOIN sale_items si ON s.id = si.sale_id
        WHERE s.$dateCondition
        GROUP BY s.sale_type
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($salesData as $row) {
        $type = $row['sale_type'] ?? 'retail';
        $rev = $row['revenue'] ?? 0;
        $cost = $row['cogs'] ?? 0;

        $totalRevenue += $rev;
        $periodCOGS += $cost;

        if ($type === 'wholesale') {
            $wholesaleRevenue += $rev;
            $wholesaleCOGS += $cost;
            $wholesaleProfit = $wholesaleRevenue - $wholesaleCOGS;
        } else {
            $retailRevenue += $rev;
            $retailCOGS += $cost;
            $retailProfit = $retailRevenue - $retailCOGS;
        }
    }

    // Expenses Logic
    $expenseDateCondition = "expense_date IS NOT NULL"; // Default: no date filter
    if ($startDate) {
        if ($range === 'last_month' && $endDate) {
            $expenseDateCondition = "expense_date >= '$startDate' AND expense_date <= '$endDate'";
        } else {
            $expenseDateCondition = "expense_date >= '$startDate'";
        }
    }
    
    $periodExpenses = $pdo->query("SELECT SUM(amount) FROM expenses WHERE $expenseDateCondition")->fetchColumn() ?: 0;
    
    // Net Profit = Revenue - COGS - Expenses
    $periodNetProfit = $totalRevenue - $periodCOGS - $periodExpenses;
}

// ... Stock Valuation (kept same) ...
// --- Stock Valuation (Admins - Current State) ---
$totalStockCost = 0;
$totalStockValue = 0;
$potentialProfit = 0;

if (in_array($user['role'], ['super_admin', 'director', 'admin'])) {
    $valuation = $pdo->query("
        SELECT 
            SUM(quantity_on_hand * cost_price) as total_cost,
            SUM(quantity_on_hand * sale_price) as total_value
        FROM products 
        WHERE quantity_on_hand > 0
    ")->fetch();
    
    $totalStockCost = $valuation['total_cost'] ?? 0;
    $totalStockValue = $valuation['total_value'] ?? 0;
    $potentialProfit = $totalStockValue - $totalStockCost;
}

// ... Best Selling & Suppliers (kept same, maybe filtered later) ...
// --- Best Selling Products (Filtered) ---
$bestSelling = $pdo->query("
    SELECT p.name, SUM(si.quantity) as total_qty
    FROM sale_items si
    JOIN products p ON si.product_id = p.id
    JOIN sales s ON si.sale_id = s.id
    WHERE s.$dateCondition
    GROUP BY p.id, p.name
    ORDER BY total_qty DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

$bestSellingLabels = json_encode(array_column($bestSelling, 'name'));
$bestSellingData = json_encode(array_column($bestSelling, 'total_qty'));

// --- Top Suppliers (Filtered) ---
$poDateCondition = "po.created_at IS NOT NULL"; // Default: no date filter
if ($startDate) {
    if ($range === 'last_month' && $endDate) {
        $poDateCondition = "po.created_at >= '$startDate' AND po.created_at <= '$endDate 23:59:59'";
    } else {
        $poDateCondition = "po.created_at >= '$startDate'";
    }
}

$topSuppliers = $pdo->query("
    SELECT s.name, SUM(poi.ordered_qty * poi.unit_cost) as total_spend
    FROM purchase_order_items poi
    JOIN purchase_orders po ON poi.purchase_order_id = po.id
    JOIN suppliers s ON po.supplier_id = s.id
    WHERE po.status != 'cancelled' AND $poDateCondition
    GROUP BY s.id, s.name
    ORDER BY total_spend DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

$topSupplierLabels = json_encode(array_column($topSuppliers, 'name'));
$topSupplierData = json_encode(array_column($topSuppliers, 'total_spend'));

// --- Recent Activity ---
$activities = [];
if (in_array($user['role'], ['super_admin', 'director', 'admin'])) {
    $activities = $pdo->query('
        SELECT al.*, u.name 
        FROM audit_logs al 
        JOIN users u ON al.user_id = u.id 
        ORDER BY al.created_at DESC 
        LIMIT 5
    ')->fetchAll();
} else {
    $activities = $pdo->query("SELECT name, 'Login' as action, 'User logged in' as description, last_login as created_at FROM users WHERE last_login IS NOT NULL ORDER BY last_login DESC LIMIT 5")->fetchAll();
}

// --- Pending Approvals (Admins) ---
$pendingApprovalsCount = 0;
if (in_array($user['role'], ['super_admin', 'director', 'admin'])) {
    $pendingApprovalsCount = $pdo->query("SELECT COUNT(*) FROM product_updates_pending WHERE status = 'pending'")->fetchColumn();
}

include __DIR__ . '/includes/header.php';
?>

<!-- Dashboard Content -->
<div class="p-4 px-5">
    
    <?php if ($pendingApprovalsCount > 0): ?>
    <div class="alert alert-info border-0 shadow-sm d-flex align-items-center justify-content-between mb-4 fade show" role="alert" style="background: linear-gradient(90deg, #e0f2fe 0%, #ffffff 100%); border-left: 4px solid #0ea5e9 !important;">
        <div class="d-flex align-items-center text-primary">
            <i class="bi bi-info-circle-fill fs-4 me-3"></i>
            <div>
                <h6 class="fw-bold mb-0">Pending Product Updates</h6>
                <small>There are <strong><?php echo $pendingApprovalsCount; ?></strong> product changes waiting for your approval.</small>
            </div>
        </div>
        <a href="product_approvals.php" class="btn btn-sm btn-primary px-3 shadow-sm rounded-pill">Review Now</a>
    </div>
    <?php endif; ?>
<style>
/* Custom 5-column grid for dashboard cards */
@media (min-width: 1200px) {
    .dashboard-5-col {
        flex: 0 0 20%;
        max-width: 20%;
    }
}
</style>

<div class="container-fluid px-4 px-md-5 py-4">
    
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-4 gap-3">
        <div>
            <h3 class="fw-bold text-dark mb-1">Dashboard</h3>
            <p class="text-muted small mb-0">Overview of your inventory performance.</p>
        </div>
        
        <div class="d-flex align-items-center gap-2">
            <form method="get" class="d-flex align-items-center bg-white p-1 rounded-3 border shadow-sm">
                <i class="bi bi-calendar3 ms-3 me-2 text-primary"></i>
                <select name="range" class="form-select border-0 bg-transparent py-1 pe-5 small fw-semibold text-dark" style="min-width: 150px; cursor: pointer;" onchange="this.form.submit()">
                    <option value="" <?php echo $range === '' ? 'selected' : ''; ?>>All Time</option>
                    <option value="7_days" <?php echo $range === '7_days' ? 'selected' : ''; ?>>Last 7 Days</option>
                    <option value="30_days" <?php echo $range === '30_days' ? 'selected' : ''; ?>>Last 30 Days</option>
                    <option value="this_month" <?php echo $range === 'this_month' ? 'selected' : ''; ?>>This Month</option>
                    <option value="last_month" <?php echo $range === 'last_month' ? 'selected' : ''; ?>>Last Month</option>
                    <option value="90_days" <?php echo $range === '90_days' ? 'selected' : ''; ?>>Last 90 Days</option>
                    <option value="this_year" <?php echo $range === 'this_year' ? 'selected' : ''; ?>>This Year</option>
                </select>
            </form>
        </div>
    </div>

    <!-- Row 1: Key Metrics & Revenue Split -->
    <div class="row g-4 mb-4">
        <?php if (in_array($user['role'], ['super_admin', 'director', 'admin'])): ?>
            <!-- Retail Revenue -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-success-soft text-success rounded-3">
                                <i class="bi bi-shop fs-4"></i>
                            </div>
                            <small class="text-success fw-bold bg-success-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Retail
                            </small>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Retail Sales</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight">UGX <?php echo number_format($retailRevenue); ?></h3>
                        <p class="text-muted small mb-0">Money from direct sales</p>
                    </div>
                </div>
            </div>
            
             <!-- Wholesale Revenue -->
             <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-info-soft text-info rounded-3">
                                <i class="bi bi-box-seam fs-4"></i>
                            </div>
                            <small class="text-info fw-bold bg-info-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Wholesale
                            </small>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Wholesale Sales</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight">UGX <?php echo number_format($wholesaleRevenue); ?></h3>
                        <p class="text-muted small mb-0">Money from bulk orders</p>
                    </div>
                </div>
            </div>

            <!-- Retail Profit -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-success-soft text-success rounded-3">
                                <i class="bi bi-currency-dollar fs-4"></i>
                            </div>
                            <small class="text-success fw-bold bg-success-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Retail
                            </small>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Retail Earnings</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight">UGX <?php echo number_format($retailProfit); ?></h3>
                        <p class="text-muted small mb-0">Profit from direct sales</p>
                    </div>
                </div>
            </div>

            <!-- Wholesale Profit -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-info-soft text-info rounded-3">
                                <i class="bi bi-currency-exchange fs-4"></i>
                            </div>
                            <small class="text-info fw-bold bg-info-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Wholesale
                            </small>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Wholesale Earnings</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight">UGX <?php echo number_format($wholesaleProfit); ?></h3>
                        <p class="text-muted small mb-0">Profit from bulk orders</p>
                    </div>
                </div>
            </div>

            <!-- Net Profit -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-primary-soft text-primary rounded-3">
                                <i class="bi bi-graph-up-arrow fs-4"></i>
                            </div>
                            <small class="text-primary fw-bold bg-primary-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Total Profit
                            </small>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Total Profit</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight">UGX <?php echo number_format($periodNetProfit); ?></h3>
                        <p class="text-muted small mb-0">Money left after all costs</p>
                    </div>
                </div>
            </div>
        </div> <!-- End Row 1 -->

        <!-- Row 2: Additional Metrics -->
        <div class="row g-4 mb-4">
            <!-- Expenses (Compact) -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-danger-soft text-danger rounded-3">
                                <i class="bi bi-wallet2 fs-4"></i>
                            </div>
                            <small class="text-danger fw-bold bg-danger-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Outflow
                            </small>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Expenses</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight">UGX <?php echo number_format($periodExpenses); ?></h3>
                        <p class="text-muted small mb-0">Money spent on costs</p>
                    </div>
                </div>
            </div>

            <!-- Customers -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-success-soft text-success rounded-3">
                                <i class="bi bi-people fs-4"></i>
                            </div>
                            <small class="text-success fw-bold bg-success-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Total
                            </small>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Customers</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight"><?php echo number_format($totalCustomers); ?></h3>
                        <p class="text-muted small mb-0">Registered clients</p>
                    </div>
                </div>
            </div>

            <!-- Low Stock -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-orange-soft text-orange rounded-3">
                                <i class="bi bi-exclamation-triangle fs-4"></i>
                            </div>
                            <small class="text-orange fw-bold bg-orange-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Action Needed
                            </small>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Low Stock</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight"><?php echo number_format($lowStock); ?></h3>
                        <p class="text-muted small mb-0">Running low</p>
                    </div>
                </div>
            </div>

            <!-- Out of Stock -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-danger-soft text-danger rounded-3">
                                <i class="bi bi-x-octagon fs-4"></i>
                            </div>
                            <small class="text-danger fw-bold bg-danger-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Critical
                            </small>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Out of Stock</h6>
                        <h3 class="fw-bold text-danger mb-1 tracking-tight"><?php echo number_format($outOfStock); ?></h3>
                        <p class="text-danger-emphasis small mb-0">Items with 0 quantity</p>
                    </div>
                </div>
            </div>

            <!-- Expired Products -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-danger-soft text-danger rounded-3">
                                <i class="bi bi-calendar-x fs-4"></i>
                            </div>
                            <?php if ($expiredCount > 0): ?>
                            <small class="text-danger fw-bold bg-danger-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Remove Now
                            </small>
                            <?php endif; ?>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Expired</h6>
                        <h3 class="fw-bold text-danger mb-1 tracking-tight"><?php echo number_format($expiredCount); ?></h3>
                        <p class="text-danger-emphasis small mb-0">Items past expiry</p>
                    </div>
                </div>
            </div>

            <!-- Expiring Soon -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-warning-soft text-warning rounded-3">
                                <i class="bi bi-hourglass-split fs-4"></i>
                            </div>
                            <?php if ($expiringSoonCount > 0): ?>
                            <small class="text-warning fw-bold bg-warning-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Check Stock
                            </small>
                            <?php endif; ?>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Expiring Soon</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight"><?php echo number_format($expiringSoonCount); ?></h3>
                        <p class="text-muted small mb-0">Within 30 days</p>
                    </div>
                </div>
            </div>

            <!-- Shortage Value (Monetary) -->
            <?php 
            $shortage = $lowStock + $outOfStock;
            $totalShortageValue = $retailShortageValue + $wholesaleShortageValue;
            ?>
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-warning-soft text-warning rounded-3">
                                <i class="bi bi-cash-stack fs-4"></i>
                            </div>
                            <small class="text-warning fw-bold bg-warning-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Lost Revenue
                            </small>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Shortage Value</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight">UGX <?php echo number_format($totalShortageValue); ?></h3>
                        <p class="text-muted small mb-0">
                            Retail: <?php echo number_format($retailShortageValue); ?> | 
                            Wholesale: <?php echo number_format($wholesaleShortageValue); ?>
                        </p>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <!-- Products -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-info-soft text-info rounded-3">
                                <i class="bi bi-box-seam fs-4"></i>
                            </div>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Products</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight"><?php echo number_format($totalProducts); ?></h3>
                        <p class="text-muted small mb-0">Active catalogue items</p>
                    </div>
                </div>
            </div>

            <!-- Suppliers -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-primary-soft text-primary rounded-3">
                                <i class="bi bi-truck fs-4"></i>
                            </div>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Suppliers</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight"><?php echo number_format($totalSuppliers); ?></h3>
                        <p class="text-muted small mb-0">Active supply partners</p>
                    </div>
                </div>
            </div>

            <!-- Customers -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-success-soft text-success rounded-3">
                                <i class="bi bi-people fs-4"></i>
                            </div>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Customers</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight"><?php echo number_format($totalCustomers); ?></h3>
                        <p class="text-muted small mb-0">Registered clients</p>
                    </div>
                </div>
            </div>

            <!-- Low Stock -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-orange-soft text-orange rounded-3">
                                <i class="bi bi-exclamation-triangle fs-4"></i>
                            </div>
                            <small class="text-orange fw-bold bg-orange-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Action Needed
                            </small>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Low Stock</h6>
                        <h3 class="fw-bold text-dark mb-1 tracking-tight"><?php echo number_format($lowStock); ?></h3>
                        <p class="text-muted small mb-0">Running low</p>
                    </div>
                </div>
            </div>

            <!-- Out of Stock -->
            <div class="dashboard-5-col col-md-6">
                <div class="card border-0 shadow-sm h-100 position-relative overflow-hidden">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start mb-4">
                            <div class="stat-card-icon bg-danger-soft text-danger rounded-3">
                                <i class="bi bi-x-octagon fs-4"></i>
                            </div>
                            <small class="text-danger fw-bold bg-danger-soft px-2 py-1 rounded-pill" style="font-size: 0.7rem;">
                                Critical
                            </small>
                        </div>
                        <h6 class="text-muted small fw-semibold text-uppercase ls-1 mb-1">Out of Stock</h6>
                        <h3 class="fw-bold text-danger mb-1 tracking-tight"><?php echo number_format($outOfStock); ?></h3>
                        <p class="text-danger-emphasis small mb-0">Items with 0 quantity</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div> <!-- End Row 2 -->


    <!-- Row 3: Analytics Charts -->
    <div class="row g-4 mb-4">
        <!-- Best Selling Products -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-transparent border-0 pt-4 px-4 pb-0 d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="fw-bold mb-0 text-dark">Best Selling Products</h6>
                        <small class="text-muted">Top 5 products by quantity</small>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-sm btn-light border-0" type="button"><i class="bi bi-three-dots"></i></button>
                    </div>
                </div>
                <div class="card-body px-4 pb-4">
                    <div style="height: 320px; width: 100%;">
                        <canvas id="bestSellingChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Suppliers -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                 <div class="card-header bg-transparent border-0 pt-4 px-4 pb-0 d-flex justify-content-between align-items-center">
                    <div>
                        <h6 class="fw-bold mb-0 text-dark">Top Suppliers</h6>
                        <small class="text-muted">Top 5 suppliers by spend</small>
                    </div>
                    <div class="dropdown">
                         <button class="btn btn-sm btn-light border-0" type="button"><i class="bi bi-three-dots"></i></button>
                    </div>
                </div>
                <div class="card-body px-4 pb-4">
                    <div style="height: 320px; width: 100%;">
                        <canvas id="topSuppliersChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Row 3: Recent Activity -->
    <div class="row g-4 mb-5">
        <!-- Inventory Values / Valuation -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                 <div class="card-header bg-transparent border-0 pt-4 px-4 pb-0">
                    <h6 class="fw-bold mb-0 text-dark">Inventory Valuation</h6>
                    <?php if (in_array($user['role'], ['super_admin', 'director', 'admin'])): ?>
                        <small class="text-muted">Current value of stock on hand</small>
                    <?php endif; ?>
                </div>
                
                <div class="card-body p-4 d-flex flex-column justify-content-center">
                    
                    <?php if (in_array($user['role'], ['super_admin', 'director', 'admin'])): ?>
                        <!-- Admin View: Detailed Valuation -->
                        <div class="d-flex flex-column gap-4">
                            <!-- Cost Value -->
                            <div>
                                <div class="d-flex justify-content-between align-items-end mb-2">
                                    <span class="text-muted small fw-semibold text-uppercase ls-1">Total Cost Value</span>
                                    <span class="fw-bold text-dark fs-5">UGX <?php echo number_format($totalStockCost); ?></span>
                                </div>
                                <div class="progress rounded-pill bg-light" style="height: 8px;">
                                    <div class="progress-bar rounded-pill bg-primary" role="progressbar" style="width: 100%"></div>
                                </div>
                            </div>
                            
                            <!-- Sales Value -->
                            <div>
                                <div class="d-flex justify-content-between align-items-end mb-2">
                                    <span class="text-muted small fw-semibold text-uppercase ls-1">Total Sales Value</span>
                                    <span class="fw-bold text-dark fs-5">UGX <?php echo number_format($totalStockValue); ?></span>
                                </div>
                                <div class="progress rounded-pill bg-light" style="height: 8px;">
                                    <div class="progress-bar rounded-pill bg-success" role="progressbar" style="width: 100%"></div>
                                </div>
                            </div>

                            <!-- Expected Profit -->
                            <div class="mt-2 p-3 rounded-3 bg-success-soft border border-success border-opacity-10">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="stat-card-icon bg-success text-white rounded-3" style="width: 40px; height: 40px;">
                                        <i class="bi bi-graph-up-arrow fs-5"></i>
                                    </div>
                                    <div>
                                        <h6 class="mb-0 fw-bold text-success">Expected Profit</h6>
                                        <div class="small text-success text-opacity-75 font-monospace">UGX <?php echo number_format($potentialProfit); ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    <?php else: ?>
                        <!-- Staff View: Chart -->
                        <div class="d-flex align-items-center justify-content-center position-relative py-4">
                            <div style="height: 200px; width: 200px;">
                                <canvas id="inventoryValueChart"></canvas>
                            </div>
                        </div>
                    <?php endif; ?>

                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-transparent border-0 pt-4 px-4 pb-2">
                    <h6 class="fw-bold mb-0 text-dark">Recent Activity</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-light">
                                <tr>
                                    <th class="ps-4">User</th>
                                    <th>Action</th>
                                    <th>Details</th>
                                    <th class="text-end pe-4">Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($activities)): ?>
                                    <tr><td colspan="4" class="text-center py-4 text-muted">No recent activity found.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($activities as $act): ?>
                                    <tr>
                                        <td class="ps-4">
                                            <div class="d-flex align-items-center gap-3">
                                                <div class="avatar-circle small bg-primary text-white d-flex align-items-center justify-content-center rounded-circle" style="width: 36px; height: 36px; font-size: 0.85rem; font-weight: 600;">
                                                    <?php echo strtoupper(substr($act['name'], 0, 1)); ?>
                                                </div>
                                                <span class="fw-medium text-dark"><?php echo html_escape($act['name']); ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark border fw-normal text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.05em;"><?php echo html_escape($act['action']); ?></span>
                                        </td>
                                        <td class="text-muted small"><?php echo html_escape($act['description']); ?></td>
                                        <td class="text-end pe-4 text-muted small" style="font-variant-numeric: tabular-nums;">
                                            <?php 
                                            $diff = time() - strtotime($act['created_at']);
                                            if ($diff < 60) echo 'Just now';
                                            elseif ($diff < 3600) echo floor($diff / 60) . 'm ago';
                                            elseif ($diff < 86400) echo floor($diff / 3600) . 'h ago';
                                            else echo date('M d', strtotime($act['created_at']));
                                            ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="card-footer bg-light border-0 text-center py-3">
                    <a href="activity_log.php" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-clock-history me-1"></i> See More Activity
                    </a>
                </div>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
// Modern Color Palette
const colors = {
    primary: '#6366f1', // Indigo 500
    success: '#10b981', // Emerald 500
    danger: '#ef4444',  // Red 500
    warning: '#f59e0b', // Amber 500
    info: '#0ea5e9',    // Sky 500
    body: '#64748b',    // Slate 500
    grid: '#f1f5f9'     // Slate 100
};

Chart.defaults.font.family = "'Inter', system-ui, -apple-system, sans-serif";
Chart.defaults.color = colors.body;
Chart.defaults.scale.grid.color = colors.grid;
Chart.defaults.scale.grid.tickLength = 0;

// Common Options
const commonOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: { display: false },
        tooltip: { 
            backgroundColor: '#1e293b',
            titleColor: '#f8fafc',
            bodyColor: '#cbd5e1',
            padding: 12,
            cornerRadius: 8,
            displayColors: false,
            titleFont: { weight: 600, size: 13 },
            bodyFont: { size: 12 }
        }
    },
    layout: {
        padding: { top: 10, bottom: 10, left: 10, right: 10 }
    }
};

// Best Selling Products Chart
const ctxBestSelling = document.getElementById('bestSellingChart');
if (ctxBestSelling) {
    const labels = <?php echo $bestSellingLabels; ?>;
    const data = <?php echo $bestSellingData; ?>;

    new Chart(ctxBestSelling, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Units Sold',
                data: data,
                backgroundColor: colors.primary,
                borderRadius: 6,
                barThickness: 24,
                hoverBackgroundColor: '#4f46e5'
            }]
        },
        options: {
            ...commonOptions,
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { borderDash: [4, 4], color: colors.grid, drawBorder: false },
                    ticks: { 
                        display: true,
                        font: { size: 11 }
                    },
                    border: { display: false }
                },
                x: {
                    grid: { display: false },
                    border: { display: false },
                    ticks: { 
                        display: true,
                        font: { size: 11 }
                    }
                }
            },
            plugins: {
                ...commonOptions.plugins,
                tooltip: {
                    ...commonOptions.plugins.tooltip,
                    callbacks: {
                        label: function(context) {
                            return context.raw + ' units sold';
                        }
                    }
                }
            }
        }
    });
}

// Top Suppliers Chart
const ctxSuppliers = document.getElementById('topSuppliersChart');
if (ctxSuppliers) {
    const labels = <?php echo $topSupplierLabels; ?>;
    const data = <?php echo $topSupplierData; ?>;

    new Chart(ctxSuppliers, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Total Spend',
                data: data,
                backgroundColor: colors.success,
                borderRadius: 6,
                barThickness: 32,
                hoverBackgroundColor: '#059669'
            }]
        },
        options: {
            ...commonOptions,
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { borderDash: [4, 4], color: colors.grid, drawBorder: false },
                    ticks: { 
                        callback: function(value) {
                            if (value >= 1000000) return (value/1000000).toFixed(1) + 'M';
                            if (value >= 1000) return (value/1000).toFixed(0) + 'k';
                            return value;
                        },
                        font: { size: 11 }
                    },
                    border: { display: false }
                },
                x: {
                    grid: { display: false },
                    border: { display: false },
                    ticks: { font: { size: 11 } }
                }
            },
            plugins: {
                ...commonOptions.plugins,
                tooltip: {
                    ...commonOptions.plugins.tooltip,
                    callbacks: {
                        label: function(context) {
                            return 'UGX ' + new Intl.NumberFormat().format(context.raw);
                        }
                    }
                }
            }
        }
    });
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
