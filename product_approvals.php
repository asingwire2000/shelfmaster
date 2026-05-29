<?php
require __DIR__ . '/bootstrap.php';
require_admin(); // Only Admins/Directors can approve

$user = current_user();

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $requestId = (int)($_POST['request_id'] ?? 0);

    if ($requestId) {
        $requestStmt = $pdo->prepare("SELECT * FROM product_updates_pending WHERE id = :id AND status = 'pending'");
        $requestStmt->execute(['id' => $requestId]);
        $request = $requestStmt->fetch();

        if ($request) {
            if ($action === 'approve') {
                $changes = json_decode($request['changes'], true);
                
                // Build dynamic UPDATE query
                $fields = [];
                $params = ['id' => $request['product_id']];
                
                // Fields mapping to ensure safety
                $allowedFields = [
                    'name', 'category_id', 'supplier_id', 'description', 
                    'cost_price', 'sale_price', 'wholesale_price', 
                    'currency', 'quantity_on_hand', 'expiry_date'
                ];

                foreach ($changes as $key => $value) {
                    if (in_array($key, $allowedFields)) {
                        $fields[] = "$key = :$key";
                        $params[$key] = $value;
                    }
                }

                if (!empty($fields)) {
                    $sql = "UPDATE products SET " . implode(', ', $fields) . " WHERE id = :id";
                    $updateStmt = $pdo->prepare($sql);
                    $updateStmt->execute($params);

                    // Mark request as approved
                    $pdo->prepare("UPDATE product_updates_pending SET status = 'approved' WHERE id = ?")->execute([$requestId]);
                    
                    log_activity('Approve Update', "Approved product update ID: $requestId");
                    set_flash('success', 'Product update approved and applied.');
                }
            } elseif ($action === 'reject') {
                $pdo->prepare("UPDATE product_updates_pending SET status = 'rejected' WHERE id = ?")->execute([$requestId]);
                set_flash('info', 'Product update rejected.');
            }
        }
    }
    redirect('product_approvals.php');
}

// Fetch Pending Updates
$pendingUpdates = $pdo->query("
    SELECT u.*, p.name as product_name, p.product_code, users.name as user_name 
    FROM product_updates_pending u 
    JOIN products p ON u.product_id = p.id 
    JOIN users ON u.user_id = users.id 
    WHERE u.status = 'pending' 
    ORDER BY u.created_at ASC
")->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold mb-0">Product Approvals</h2>
            <p class="text-muted small">Review changes submitted by staff</p>
        </div>
        <a href="products.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Products
        </a>
    </div>

    <?php if (empty($pendingUpdates)): ?>
        <div class="text-center py-5 bg-white shadow-sm rounded">
            <i class="bi bi-check-circle fs-1 text-success mb-3 d-block"></i>
            <h5 class="text-muted">No pending approvals</h5>
            <p class="text-muted small mb-0">All product updates have been reviewed.</p>
        </div>
    <?php else: ?>
        <div class="row">
            <?php foreach ($pendingUpdates as $update): ?>
                <?php $changes = json_decode($update['changes'], true); ?>
                <div class="col-12 mb-3">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-white py-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-1 fw-bold"><?php echo html_escape($update['product_name']); ?> <span class="text-muted font-monospace small">(<?php echo html_escape($update['product_code']); ?>)</span></h6>
                                    <small class="text-muted">Variable edited by <strong><?php echo html_escape($update['user_name']); ?></strong> on <?php echo $update['created_at']; ?></small>
                                </div>
                            </div>
                        </div>
                        <div class="card-body">
                            <h6 class="text-primary smaller text-uppercase fw-bold mb-3" style="font-size: 0.75rem; letter-spacing: 1px;">Proposed Changes</h6>
                            <div class="table-responsive">
                                <table class="table table-sm table-bordered mb-0">
                                    <thead class="bg-light">
                                        <tr>
                                            <th>Field</th>
                                            <th>New Value</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($changes as $field => $val): ?>
                                            <tr>
                                                <td class="fw-medium text-muted text-capitalize"><?php echo str_replace('_', ' ', $field); ?></td>
                                                <td>
                                                    <?php 
                                                    if ($field === 'category_id') {
                                                        // Fetch category name for better display (optional optimization)
                                                        echo "ID: " . html_escape($val); 
                                                    } else {
                                                        echo html_escape($val); 
                                                    }
                                                    ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="card-footer bg-white d-flex justify-content-end gap-2 py-3">
                            <form method="post">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="request_id" value="<?php echo $update['id']; ?>">
                                <input type="hidden" name="action" value="reject">
                                <button type="submit" class="btn btn-outline-danger btn-sm">Reject</button>
                            </form>
                            <form method="post">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="request_id" value="<?php echo $update['id']; ?>">
                                <input type="hidden" name="action" value="approve">
                                <button type="submit" class="btn btn-success btn-sm">Approve & Apply</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
