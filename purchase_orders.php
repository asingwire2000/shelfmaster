<?php
/**
 * Purchase Orders Management Page
 * 
 * Handles the procurement process.
 * Features:
 * - List all purchase orders (POs)
 * - Create new POs with multiple line items
 * - Receive POs (updates stock inventory automatically)
 * - Print PO invoices
 */
require __DIR__ . '/bootstrap.php';
require_staff(); // Access Control: Staff and above

$errors = [];
$suppliers = $pdo->query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll();
$products = $pdo->query('SELECT id, product_code, name FROM products ORDER BY name')->fetchAll();

// Handle form submissions (Create or Receive PO)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'create';

    if ($action === 'create') {
        $supplierId = (int) ($_POST['supplier_id'] ?? 0);
        $expectedDate = trim($_POST['expected_date'] ?? '') ?: null;
        $reference = trim($_POST['reference'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if (!$supplierId) {
            $errors[] = 'Supplier is required.';
        }

        $productIds = $_POST['product_id'] ?? [];
        $quantities = $_POST['ordered_qty'] ?? [];
        $unitCosts = $_POST['unit_cost'] ?? [];
        $items = [];

        foreach ($productIds as $index => $productId) {
            $productId = (int) $productId;
            $qty = (int) ($quantities[$index] ?? 0);
            $cost = (float) ($unitCosts[$index] ?? 0);
            if ($productId && $qty > 0) {
                $items[] = [
                    'product_id' => $productId,
                    'ordered_qty' => $qty,
                    'unit_cost' => max($cost, 0),
                ];
            }
        }

        if (!$items) {
            $errors[] = 'Add at least one product line with quantity.';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('INSERT INTO purchase_orders (supplier_id, status, expected_date, reference, notes) VALUES (:supplier_id, :status, :expected_date, :reference, :notes)');
                $stmt->execute([
                    'supplier_id' => $supplierId,
                    'status' => 'open',
                    'expected_date' => $expectedDate,
                    'reference' => $reference ?: null,
                    'notes' => $notes ?: null,
                ]);
                $poId = (int) $pdo->lastInsertId();

                $itemStmt = $pdo->prepare('INSERT INTO purchase_order_items (purchase_order_id, product_id, ordered_qty, unit_cost) VALUES (:purchase_order_id, :product_id, :ordered_qty, :unit_cost)');
                foreach ($items as $item) {
                    $itemStmt->execute([
                        'purchase_order_id' => $poId,
                        'product_id' => $item['product_id'],
                        'ordered_qty' => $item['ordered_qty'],
                        'unit_cost' => $item['unit_cost'],
                    ]);
                }

                $pdo->commit();
                set_flash('success', 'Purchase order created.');
                redirect('purchase_orders.php');
            } catch (Throwable $e) {
                $pdo->rollBack();
                $errors[] = $e->getMessage();
            }
        }
    } elseif ($action === 'receive') {
        $orderId = (int) ($_POST['order_id'] ?? 0);
        if (!$orderId) {
            $errors[] = 'Invalid order selection.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('SELECT * FROM purchase_orders WHERE id = :id FOR UPDATE');
                $stmt->execute(['id' => $orderId]);
                $order = $stmt->fetch();

                if (!$order) {
                    throw new RuntimeException('Order not found.');
                }
                if ($order['status'] === 'received') {
                    throw new RuntimeException('Order already received.');
                }

                $itemsStmt = $pdo->prepare('SELECT poi.*, p.name FROM purchase_order_items poi JOIN products p ON poi.product_id = p.id WHERE poi.purchase_order_id = :id');
                $itemsStmt->execute(['id' => $orderId]);
                $items = $itemsStmt->fetchAll();

                if (!$items) {
                    throw new RuntimeException('Order has no items to receive.');
                }

                $pdo->prepare('UPDATE purchase_orders SET status = "received" WHERE id = :id')->execute(['id' => $orderId]);
                $pdo->prepare('UPDATE purchase_order_items SET received_qty = ordered_qty WHERE purchase_order_id = :id')->execute(['id' => $orderId]);

                foreach ($items as $item) {
                    record_stock_movement(
                        $pdo,
                        (int) $item['product_id'],
                        (int) $item['ordered_qty'],
                        'po_receipt',
                        'PO #' . $orderId,
                        'Received via purchase order',
                        current_user()['id'] ?? null
                    );
                }

                $pdo->commit();
                set_flash('success', 'Purchase order received and stock updated.');
                redirect('purchase_orders.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = $e->getMessage();
            }
        }
    }
}

$orders = $pdo->query('SELECT po.*, s.name AS supplier_name FROM purchase_orders po JOIN suppliers s ON po.supplier_id = s.id ORDER BY po.created_at DESC')->fetchAll();
$orderItems = $pdo->query('SELECT poi.*, p.name AS product_name FROM purchase_order_items poi JOIN products p ON poi.product_id = p.id ORDER BY poi.id')->fetchAll();
$itemsByOrder = [];
foreach ($orderItems as $item) {
    $itemsByOrder[$item['purchase_order_id']][] = $item;
}

include __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0">Purchase Orders</h1>
        <p class="text-muted">Track inbound stock from suppliers.</p>
    </div>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createOrderModal">
        <i class="bi bi-plus-circle me-1"></i> Create Order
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
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span>Existing Orders</span>
    </div>
    <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Supplier</th>
                            <th>Expected</th>
                            <th>Status</th>
                            <th>Items</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$orders): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No purchase orders yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td>#<?php echo $order['id']; ?></td>
                                    <td><?php echo html_escape($order['supplier_name']); ?></td>
                                    <td><?php echo $order['expected_date'] ? html_escape($order['expected_date']) : '-'; ?></td>
                                    <td>
                                    <span class="badge <?php echo $order['status'] === 'received' ? 'text-bg-success' : 'text-bg-warning'; ?> text-uppercase">
                                        <?php echo html_escape($order['status']); ?>
                                    </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($itemsByOrder[$order['id']])): ?>
                                            <ul class="list-unstyled mb-0 small">
                                                <?php foreach ($itemsByOrder[$order['id']] as $item): ?>
                                                    <li><?php echo html_escape($item['product_name']); ?> × <?php echo (int) $item['ordered_qty']; ?></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <a href="print_invoice.php?order_id=<?php echo $order['id']; ?>" target="_blank" class="btn btn-sm btn-outline-primary me-1">
                                            <i class="bi bi-printer"></i> Print
                                        </a>
                                        <?php if ($order['status'] !== 'received'): ?>
                                            <form method="post" class="d-inline" onsubmit="return confirm('Mark this order as received?');">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="action" value="receive">
                                                <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                                <button class="btn btn-sm btn-success">Receive</button>
                                            </form>
                                        <?php endif; ?>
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

<!-- Create Order Modal -->
<div class="modal fade" id="createOrderModal" tabindex="-1" aria-labelledby="createOrderModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="createOrderModalLabel">Create Purchase Order</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="post" id="po-form">
                <div class="modal-body">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="create">
                    <div class="mb-3">
                        <label class="form-label">Supplier</label>
                        <select class="form-select" name="supplier_id" required>
                            <option value="">— Select Supplier —</option>
                            <?php foreach ($suppliers as $supplier): ?>
                                <option value="<?php echo $supplier['id']; ?>"><?php echo html_escape($supplier['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Expected Date</label>
                            <input type="date" class="form-control" name="expected_date">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Reference</label>
                            <input type="text" class="form-control" name="reference">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" rows="2" name="notes"></textarea>
                    </div>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <strong>Line Items</strong>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="add-line">
                                <i class="bi bi-plus"></i> Add Line
                            </button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle" id="line-items">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th style="width: 90px;">Qty</th>
                                        <th style="width: 110px;">Unit Cost</th>
                                        <th style="width: 60px;"></th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Order</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function() {
    const products = <?php echo json_encode($products, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>;
    const tbody = document.querySelector('#line-items tbody');
    const addBtn = document.getElementById('add-line');

    function createRow() {
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td>
                <select class="form-select form-select-sm" name="product_id[]" required>
                    <option value="">— Select —</option>
                    ${products.map(p => `<option value="${p.id}">${p.name} (${p.product_code})</option>`).join('')}
                </select>
            </td>
            <td><input type="number" min="1" class="form-control form-control-sm" name="ordered_qty[]" value="1" required></td>
            <td><input type="number" min="0" step="0.01" class="form-control form-control-sm" name="unit_cost[]" value="0" required></td>
            <td class="text-end"><button type="button" class="btn btn-link text-danger p-0 remove-line"><i class="bi bi-trash"></i></button></td>
        `;
        tbody.appendChild(tr);
    }

    addBtn.addEventListener('click', () => {
        createRow();
    });

    tbody.addEventListener('click', (event) => {
        if (event.target.classList.contains('remove-line') || event.target.closest('.remove-line')) {
            event.target.closest('tr').remove();
        }
    });

    // Initialize with one row when modal is opened
    document.getElementById('createOrderModal').addEventListener('show.bs.modal', function () {
        if (tbody.children.length === 0) {
            createRow();
        }
    });

    <?php if ($errors): ?>
    // If there are errors, show the modal automatically
    const modal = new bootstrap.Modal(document.getElementById('createOrderModal'));
    modal.show();
    <?php endif; ?>
})();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>

