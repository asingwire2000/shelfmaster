<?php
require __DIR__ . '/bootstrap.php';
require_staff();
$user = current_user();

$startDate = $_GET['start_date'] ?? date('Y-m-d');
$endDate = $_GET['end_date'] ?? date('Y-m-d');

// Fetch sales with details
$sql = "
    SELECT 
        s.id, 
        s.sale_number, 
        s.created_at, 
        s.customer_name, 
        s.customer_contact, 
        s.total_amount,
        s.sale_type, 
        u.name as seller_name,
        SUM(si.quantity * si.cost_price) as total_cost,
        SUM(si.subtotal) as total_revenue,
        GROUP_CONCAT(CONCAT(p.name, ' (', si.quantity, ' @ ', si.unit_price, ')') SEPARATOR ', ') as product_summary
    FROM sales s
    LEFT JOIN users u ON s.user_id = u.id
    LEFT JOIN sale_items si ON s.id = si.sale_id
    LEFT JOIN products p ON si.product_id = p.id
    WHERE DATE(s.created_at) BETWEEN :start_date AND :end_date
    GROUP BY s.id
    ORDER BY s.created_at DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute(['start_date' => $startDate, 'end_date' => $endDate]);
$sales = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold mb-0">Sales History</h2>
            <p class="text-muted small">View daily sales transactions</p>
        </div>
        <div class="d-flex gap-2">
            <a href="sales.php" class="btn btn-outline-primary">
                <i class="bi bi-cart me-1"></i> New Sale
            </a>
            <form method="get" class="d-flex gap-2">
                <input type="date" name="start_date" class="form-control" value="<?php echo html_escape($startDate); ?>">
                <input type="date" name="end_date" class="form-control" value="<?php echo html_escape($endDate); ?>">
                <button type="submit" class="btn btn-primary">Filter</button>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-4">Time</th>
                            <th>Sale #</th>
                            <th>Type</th>
                            <th>Customer</th>
                            <th>Products</th>
                            <th class="text-end">Cost</th>
                            <th class="text-end">Revenue</th>
                            <th class="text-end">Profit</th>
                            <th>Sold By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($sales)): ?>
                            <tr><td colspan="9" class="text-center py-5 text-muted">No sales found for this period.</td></tr>
                        <?php else: ?>
                            <?php foreach ($sales as $sale): ?>
                                <tr>
                                    <td class="ps-4 text-muted small">
                                        <?php echo date('H:i', strtotime($sale['created_at'])); ?>
                                        <div class="small text-muted"><?php echo date('M d', strtotime($sale['created_at'])); ?></div>
                                    </td>
                                    <td>
                                        <a href="print_receipt.php?sale_id=<?php echo $sale['id']; ?>" target="_blank" class="text-decoration-none fw-semibold">
                                            <?php echo html_escape($sale['sale_number']); ?>
                                        </a>
                                    </td>
                                    <td>
                                        <?php 
                                        $saleType = $sale['sale_type'] ?? 'retail';
                                        $badgeClass = $saleType === 'wholesale' ? 'bg-info' : 'bg-success';
                                        $icon = $saleType === 'wholesale' ? 'box-seam' : 'shop';
                                        ?>
                                        <span class="badge <?php echo $badgeClass; ?> text-white">
                                            <i class="bi bi-<?php echo $icon; ?> me-1"></i><?php echo ucfirst($saleType); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div><?php echo html_escape($sale['customer_name'] ?: 'Walk-in Customer'); ?></div>
                                        <?php if ($sale['customer_contact']): ?>
                                            <small class="text-muted"><i class="bi bi-telephone me-1"></i><?php echo html_escape($sale['customer_contact']); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td style="max-width: 250px;">
                                        <small class="text-dark"><?php echo html_escape($sale['product_summary']); ?></small>
                                    </td>
                                    <td class="text-end">
                                        <span class="text-danger fw-semibold">UGX <?php echo number_format($sale['total_cost']); ?></span>
                                    </td>
                                    <td class="text-end">
                                        <span class="text-primary fw-semibold">UGX <?php echo number_format($sale['total_revenue']); ?></span>
                                    </td>
                                    <td class="text-end">
                                        <?php 
                                        $profit = $sale['total_revenue'] - $sale['total_cost'];
                                        $profitClass = $profit >= 0 ? 'text-success' : 'text-danger';
                                        $profitPercent = $sale['total_cost'] > 0 ? (($profit / $sale['total_cost']) * 100) : 0;
                                        ?>
                                        <span class="<?php echo $profitClass; ?> fw-bold">
                                            UGX <?php echo number_format($profit); ?>
                                        </span>
                                        <br><small class="<?php echo $profitClass; ?>"><?php echo number_format($profitPercent, 1); ?>%</small>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary bg-opacity-10 text-secondary">
                                            <i class="bi bi-person me-1"></i><?php echo html_escape($sale['seller_name'] ?? 'Unknown'); ?>
                                        </span>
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

<?php include __DIR__ . '/includes/footer.php'; ?>
