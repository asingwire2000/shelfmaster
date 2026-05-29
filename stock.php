<?php
require __DIR__ . '/bootstrap.php';
require_staff();

$errors = [];
$products = $pdo->query('SELECT id, product_code, name, quantity_on_hand FROM products ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $productId = (int) ($_POST['product_id'] ?? 0);
    $quantity = (int) ($_POST['quantity'] ?? 0);
    $movementType = $_POST['movement_type'] ?? 'adjustment';
    $reference = trim($_POST['reference'] ?? '');
    $note = trim($_POST['note'] ?? '');

    if (!$productId) {
        $errors[] = 'Product is required.';
    }
    if ($quantity === 0) {
        $errors[] = 'Quantity cannot be zero.';
    }

    if (!$errors) {
        try {
            record_stock_movement($pdo, $productId, $quantity, $movementType, $reference, $note, current_user()['id']);
            set_flash('success', 'Stock movement recorded.');
            redirect('stock.php');
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$movements = $pdo->query('SELECT sm.*, p.name AS product_name FROM stock_movements sm JOIN products p ON sm.product_id = p.id ORDER BY sm.created_at DESC LIMIT 50')->fetchAll();
include __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0">Stock Movements</h1>
        <p class="text-muted">Adjust inventory levels and review history.</p>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#recordMovementModal">
        <i class="bi bi-plus-circle me-1"></i> Record Movement
    </button>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $error): ?>
                <li><?php echo html_escape($error); ?></li>
            <?php endforeach; ?>
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">Recent Movements</div>
    <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Type</th>
                            <th>Qty</th>
                            <th>Reference</th>
                            <th>Note</th>
                            <th>When</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$movements): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No movements yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($movements as $movement): ?>
                                <tr>
                                    <td><?php echo html_escape($movement['product_name']); ?></td>
                                    <td><span class="badge text-bg-secondary text-uppercase"><?php echo html_escape($movement['movement_type']); ?></span></td>
                                    <td><?php echo (int) $movement['quantity']; ?></td>
                                    <td><?php echo html_escape($movement['reference'] ?? '-'); ?></td>
                                    <td><?php echo html_escape($movement['note'] ?? '-'); ?></td>
                                    <td><?php echo html_escape($movement['created_at']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Record Movement Modal -->
<div class="modal fade" id="recordMovementModal" tabindex="-1" aria-labelledby="recordMovementModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="recordMovementModalLabel">Record Stock Movement</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post">
                <div class="modal-body">
                    <?php echo csrf_field(); ?>
                    <div class="mb-3">
                        <label class="form-label">Product</label>
                        <select class="form-select" name="product_id" required>
                            <option value="">— Select —</option>
                            <?php foreach ($products as $product): ?>
                                <option value="<?php echo $product['id']; ?>">
                                    <?php echo html_escape($product['name']); ?> (<?php echo html_escape($product['product_code']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Quantity Change</label>
                        <input type="number" class="form-control" name="quantity" required>
                        <div class="form-text">Use negative values for deductions.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Movement Type</label>
                        <select class="form-select" name="movement_type">
                            <option value="adjustment">Adjustment</option>
                            <option value="receipt">Receipt</option>
                            <option value="sale">Sale</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reference</label>
                        <input type="text" class="form-control" name="reference">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" rows="3" name="note"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Record Movement</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($errors): ?>
<script>
// If there are errors, show the modal automatically
const modal = new bootstrap.Modal(document.getElementById('recordMovementModal'));
modal.show();
</script>
<?php endif; ?>

</div> <!-- Close container -->

<?php include __DIR__ . '/includes/footer.php'; ?>
