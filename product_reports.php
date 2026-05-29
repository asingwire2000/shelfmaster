<?php
require __DIR__ . '/bootstrap.php';
require_staff();

// Get date range from query params or default to last 30 days
$startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');

// Pagination setup
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Search term
$search = $_GET['search'] ?? '';

// Build query conditions
$whereClause = "WHERE sm.created_at BETWEEN :startDate AND :endDate";
$params = [
    ':startDate' => $startDate . ' 00:00:00',
    ':endDate' => $endDate . ' 23:59:59'
];

if (!empty($search)) {
    $whereClause .= " AND (p.name LIKE :search OR p.product_code LIKE :search)";
    $params[':search'] = "%$search%";
}

// Count total records for pagination
$countSql = "
    SELECT COUNT(DISTINCT p.id) 
    FROM products p
    LEFT JOIN stock_movements sm ON p.id = sm.product_id
    $whereClause
";
$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$totalRecords = $stmt->fetchColumn();
$totalPages = ceil($totalRecords / $perPage);

// Fetch product performance data
$sql = "
    SELECT 
        p.name,
        p.product_code,
        p.quantity_on_hand,
        COUNT(sm.id) as movement_count,
        SUM(CASE WHEN sm.quantity < 0 THEN ABS(sm.quantity) ELSE 0 END) as total_sold,
        SUM(CASE WHEN sm.quantity > 0 THEN sm.quantity ELSE 0 END) as total_restocked,
        SUM(ABS(sm.quantity)) as total_moved
    FROM products p
    LEFT JOIN stock_movements sm ON p.id = sm.product_id
    $whereClause
    GROUP BY p.id
    ORDER BY total_moved DESC
    LIMIT $perPage OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0">Product Performance Report</h1>
        <p class="text-muted">Detailed breakdown of product movements and stock activity.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="reports.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Back to Dashboard
        </a>
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label">Search Product</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Code or Name..." value="<?php echo html_escape($search); ?>">
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label">Start Date</label>
                <input type="date" name="start_date" class="form-control" value="<?php echo html_escape($startDate); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">End Date</label>
                <input type="date" name="end_date" class="form-control" value="<?php echo html_escape($endDate); ?>">
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-funnel"></i> Filter
                </button>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4">Product Code</th>
                        <th>Product Name</th>
                        <th class="text-center">Current Stock</th>
                        <th class="text-end">Movements</th>
                        <th class="text-end text-success">Restocked</th>
                        <th class="text-end text-danger">Sold/Used</th>
                        <th class="text-end pe-4">Total Activity</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($products)): ?>
                        <tr><td colspan="7" class="text-center py-5 text-muted">No data found for selected period.</td></tr>
                    <?php else: ?>
                        <?php foreach ($products as $product): ?>
                        <tr>
                            <td class="ps-4 text-nowrap font-monospace"><?php echo html_escape($product['product_code']); ?></td>
                            <td><?php echo html_escape($product['name']); ?></td>
                            <td class="text-center">
                                <span class="badge text-bg-secondary"><?php echo number_format($product['quantity_on_hand']); ?></span>
                            </td>
                            <td class="text-end"><?php echo number_format($product['movement_count']); ?></td>
                            <td class="text-end text-success">+<?php echo number_format($product['total_restocked']); ?></td>
                            <td class="text-end text-danger">-<?php echo number_format($product['total_sold']); ?></td>
                            <td class="text-end pe-4 fw-bold"><?php echo number_format($product['total_moved']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="card-footer bg-white py-3">
        <nav aria-label="Page navigation">
            <ul class="pagination justify-content-center mb-0">
                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $page - 1; ?>&start_date=<?php echo $startDate; ?>&end_date=<?php echo $endDate; ?>&search=<?php echo urlencode($search); ?>">Previous</a>
                </li>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $i; ?>&start_date=<?php echo $startDate; ?>&end_date=<?php echo $endDate; ?>&search=<?php echo urlencode($search); ?>"><?php echo $i; ?></a>
                </li>
                <?php endfor; ?>
                <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?page=<?php echo $page + 1; ?>&start_date=<?php echo $startDate; ?>&end_date=<?php echo $endDate; ?>&search=<?php echo urlencode($search); ?>">Next</a>
                </li>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
