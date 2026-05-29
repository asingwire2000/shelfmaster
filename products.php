<?php
/**
 * Products Management Page
 * 
 * Displays a paginated list of all products in the inventory.
 * Features:
 * - Search by product name or SKU
 * - Filtering by Category
 * - Pagination
 * - Actions: Add Product, Edit, Delete (Admin only)
 */
require __DIR__ . '/bootstrap.php';
require_staff(); // Access Control: Staff and above
$user = current_user();


// Handle delete action only
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    
    if ($action === 'delete') {
        // Only directors, super admins, and admins can delete products
        if (!in_array($user['role'], ['director', 'super_admin', 'admin'])) {
            set_flash('error', 'You do not have permission to delete products.');
            redirect('products.php');
        }
        
        $id = (int) ($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
            $stmt->execute(['id' => $id]);
            
            log_activity('Delete Product', "Deleted product ID: $id");
            
            set_flash('success', 'Product deleted.');
            redirect('products.php');
        }
    } elseif ($action === 'bulk_delete') {
        // Bulk delete logic
        if (!in_array($user['role'], ['director', 'super_admin', 'admin'])) {
            set_flash('error', 'You do not have permission to delete products.');
            redirect('products.php');
        }

        $ids = $_POST['ids'] ?? [];
        if (!empty($ids) && is_array($ids)) {
            $count = 0;
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
                foreach ($ids as $id) {
                    $id = (int)$id;
                    if ($id) {
                        $stmt->execute(['id' => $id]);
                        $count++;
                    }
                }
                $pdo->commit();
                log_activity('Bulk Delete', "Deleted $count products");
                set_flash('success', "$count products deleted successfully.");
            } catch (Exception $e) {
                $pdo->rollBack();
                set_flash('error', 'Error deleting products: ' . $e->getMessage());
            }
        }
        redirect('products.php');
    }
}

// Handle search
$search = trim($_GET['search'] ?? '');
$sql = 'SELECT p.*, c.name AS category_name, s.name AS supplier_name
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN suppliers s ON p.supplier_id = s.id';

if ($search) {
    $sql .= ' WHERE p.name LIKE :search 
              OR p.product_code LIKE :search 
              OR c.name LIKE :search 
              OR s.name LIKE :search';
}

$sql .= ' ORDER BY p.created_at DESC';

if ($search) {
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['search' => "%$search%"]);
    $products = $stmt->fetchAll();
} else {
    $products = $pdo->query($sql)->fetchAll();
}

// Calculate Totals
$totalBuyingValue = 0;
$totalRetailValue = 0;
$totalWholesaleValue = 0;
foreach ($products as $p) {
    $qty = (int)$p['quantity_on_hand'];
    $totalBuyingValue += $qty * (float)$p['cost_price'];
    $totalRetailValue += $qty * (float)$p['sale_price'];
    $totalWholesaleValue += $qty * (float)$p['wholesale_price'];
}

include __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold mb-0">Stock Management</h2>
            <p class="text-muted small">Manage your product inventory and pricing</p>
        </div>
        <div class="d-flex gap-2">
            <?php if (in_array($user['role'], ['director', 'super_admin', 'admin'])): ?>
                <a href="import_products.php" class="btn btn-outline-primary shadow-sm">
                    <i class="bi bi-cloud-upload me-1"></i> Import List
                </a>
            <?php endif; ?>
            <a href="export_products.php" class="btn btn-outline-success shadow-sm">
                <i class="bi bi-file-earmark-excel me-1"></i> Export to Excel
            </a>
            <a href="add_product.php" class="btn btn-primary shadow-sm">
                <i class="bi bi-plus-lg me-1"></i> Add Product
            </a>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white border-bottom py-3 px-4 d-flex justify-content-between align-items-center">
            <form method="get" class="d-flex align-items-center gap-2 flex-grow-1">
                <div class="input-group" style="max-width: 400px;">
                    <span class="input-group-text bg-light border-end-0">
                        <i class="bi bi-search text-muted"></i>
                    </span>
                    <input type="text" 
                           name="search" 
                           class="form-control border-start-0 bg-light" 
                           placeholder="Search..." 
                           value="<?php echo html_escape($search); ?>"
                           autofocus>
                    <?php if ($search): ?>
                        <a href="products.php" class="btn btn-outline-secondary">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    <?php endif; ?>
                </div>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-search me-1"></i> Search
                </button>
            </form>
            
            <?php if (in_array($user['role'], ['director', 'super_admin', 'admin'])): ?>
                <button type="submit" form="bulkForm" class="btn btn-danger d-none" id="bulkDeleteBtn" onclick="return confirm('Are you sure you want to delete selected products?');">
                    <i class="bi bi-trash me-1"></i> Delete Selected
                </button>
            <?php endif; ?>
        </div>
        
        <div class="card-body p-0">
            <form id="bulkForm" method="post" action="products.php">
                <input type="hidden" name="action" value="bulk_delete">
                <?php echo csrf_field(); ?>
                
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" style="font-size: 0.9rem;">
                        <thead>
                            <tr style="background-color: #f8fafc; border-bottom: 2px solid #e2e8f0;">
                                <?php if (in_array($user['role'], ['director', 'super_admin', 'admin'])): ?>
                                    <th class="ps-3 py-3" style="width: 40px;">
                                        <input type="checkbox" class="form-check-input" id="selectAll">
                                    </th>
                                <?php endif; ?>
                                <th class="ps-3 py-3 text-muted fw-semibold" style="width: 50px;">#</th>
                                <th class="ps-3 py-3 text-muted fw-semibold" style="width: 250px;">Product</th>
                                <th class="py-3 text-muted fw-semibold" style="width: 120px;">Category</th>
                                <th class="text-end py-3 text-muted fw-semibold" style="width: 100px;">Cost</th>
                                <th class="text-end py-3 text-muted fw-semibold" style="width: 100px;">Retail</th>
                                <th class="text-end py-3 text-muted fw-semibold" style="width: 100px;">Wholesale</th>
                                <th class="text-center py-3 text-muted fw-semibold" style="width: 80px;">Qty</th>
                                <th class="text-center pe-3 py-3 text-muted fw-semibold" style="width: 100px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$products): ?>
                            <tr>
                                <td colspan="9" class="text-center py-5">
                                    <i class="bi bi-inbox fs-1 d-block mb-3 text-muted opacity-50"></i>
                                    <p class="text-muted mb-2">No products found</p>
                                    <a href="add_product.php" class="btn btn-sm btn-primary">
                                        <i class="bi bi-plus-lg me-1"></i> Add your first product
                                    </a>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($products as $index => $product): ?>
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <?php if (in_array($user['role'], ['director', 'super_admin', 'admin'])): ?>
                                        <td class="ps-3 py-2">
                                            <input type="checkbox" name="ids[]" value="<?php echo $product['id']; ?>" class="form-check-input product-check">
                                        </td>
                                    <?php endif; ?>
                                    <td class="ps-3 py-2">
                                        <span class="text-muted small"><?php echo $index + 1; ?></span>
                                    </td>
                                    <td class="ps-3 py-2">
                                        <div class="d-flex flex-column">
                                            <span class="fw-semibold text-dark text-truncate" style="max-width: 200px;" title="<?php echo html_escape($product['name']); ?>">
                                                <?php echo html_escape($product['name']); ?>
                                            </span>
                                            <small class="text-muted font-monospace"><?php echo html_escape($product['product_code']); ?></small>
                                            
                                            <?php if (!empty($product['expiry_date'])): 
                                                $expiryDate = new DateTime($product['expiry_date']);
                                                $today = new DateTime('today'); // Resets time to 00:00:00
                                                $interval = $today->diff($expiryDate);
                                                $daysUntilExpiry = (int)$interval->format('%r%a');
                                                
                                                if ($daysUntilExpiry < 0) {
                                                    echo '<span class="badge bg-danger bg-opacity-10 text-danger mt-1 border border-danger border-opacity-25" style="width: fit-content; font-size: 0.75rem;"><i class="bi bi-exclamation-octagon me-1"></i>Expired</span>';
                                                } elseif ($daysUntilExpiry <= 7) {
                                                    echo '<span class="badge bg-orange text-white mt-1" style="width: fit-content; font-size: 0.75rem; background-color: #fd7e14;"><i class="bi bi-exclamation-circle me-1"></i>Critical (' . $daysUntilExpiry . 'd)</span>';
                                                } elseif ($daysUntilExpiry <= 30) {
                                                    echo '<span class="badge bg-warning bg-opacity-10 text-warning mt-1 border border-warning border-opacity-25" style="width: fit-content; font-size: 0.75rem;"><i class="bi bi-exclamation-triangle me-1"></i>Expiring (' . $daysUntilExpiry . 'd)</span>';
                                                }
                                            endif; ?>
                                        </div>
                                    </td>
                                    <td class="py-2">
                                        <?php if ($product['category_name']): ?>
                                            <span class="badge bg-light text-dark fw-normal border"><?php echo html_escape($product['category_name']); ?></span>
                                        <?php else: ?>
                                            <span class="text-muted small">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end py-2">
                                        <span class="text-secondary fw-medium"><?php echo format_currency($product['cost_price'], 'UGX'); ?></span>
                                    </td>
                                    <td class="text-end py-2">
                                        <span class="text-success fw-medium"><?php echo format_currency($product['sale_price'], 'UGX'); ?></span>
                                    </td>
                                    <td class="text-end py-2">
                                        <span class="text-primary fw-medium"><?php echo format_currency($product['wholesale_price'], 'UGX'); ?></span>
                                    </td>
                                    <td class="text-center py-2">
                                        <?php 
                                        $qty = (int) $product['quantity_on_hand'];
                                        $qtyClass = $qty <= 0 ? 'text-danger' : ($qty <= $product['reorder_level'] ? 'text-warning' : 'text-dark');
                                        ?>
                                        <span class="fw-bold <?php echo $qtyClass; ?>" style="font-size: 0.95rem;">
                                            <?php echo $qty; ?>
                                        </span>
                                    </td>
                                    <td class="text-center pe-3 py-2">
                                        <div class="d-flex justify-content-center gap-1">
                                            <?php if (in_array($user['role'], ['director', 'super_admin', 'admin'])): ?>
                                                <a href="edit_product.php?id=<?php echo $product['id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary border-0 p-1" 
                                                   title="Edit">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                                <button type="submit" form="deleteForm<?php echo $product['id']; ?>" class="btn btn-sm btn-outline-danger border-0 p-1" 
                                                            title="Delete">
                                                        <i class="bi bi-trash"></i>
                                                </button>
                                            <?php else: ?>
                                                <span class="text-muted small">—</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot style="background-color: #f8fafc; border-top: 2px solid #e2e8f0;">
                        <tr>
                            <td colspan="<?php echo in_array($user['role'], ['director', 'super_admin', 'admin']) ? 4 : 3; ?>" class="text-end py-3 pe-3">
                                <span class="fw-bold text-dark">Total Inventory Value:</span>
                            </td>
                            <td class="text-end py-3">
                                <span class="fw-bold text-secondary"><?php echo format_currency($totalBuyingValue, 'UGX'); ?></span>
                            </td>
                            <td class="text-end py-3">
                                <span class="fw-bold text-success"><?php echo format_currency($totalRetailValue, 'UGX'); ?></span>
                            </td>
                            <td class="text-end py-3">
                                <span class="fw-bold text-primary"><?php echo format_currency($totalWholesaleValue, 'UGX'); ?></span>
                            </td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
                </div>
            </form>
            
            <!-- Individual Delete Forms (outside the main form) -->
            <?php if ($products): foreach ($products as $product): ?>
                <?php if (in_array($user['role'], ['director', 'super_admin', 'admin'])): ?>
                    <form id="deleteForm<?php echo $product['id']; ?>" method="post" action="products.php" class="d-none" onsubmit="return confirm('Delete this product?');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?php echo $product['id']; ?>">
                    </form>
                <?php endif; ?>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const selectAllInfo = document.getElementById('selectAll');
    const checkboxes = document.querySelectorAll('.product-check');
    const deleteBtn = document.getElementById('bulkDeleteBtn');

    if (selectAllInfo) {
        selectAllInfo.addEventListener('change', function() {
            checkboxes.forEach(cb => cb.checked = this.checked);
            toggleDeleteButton();
        });
    }

    checkboxes.forEach(cb => {
        cb.addEventListener('change', toggleDeleteButton);
    });

    function toggleDeleteButton() {
        const checkedCount = document.querySelectorAll('.product-check:checked').length;
        if (checkedCount > 0) {
            deleteBtn.classList.remove('d-none');
            deleteBtn.innerHTML = `<i class="bi bi-trash me-1"></i> Delete Selected (${checkedCount})`;
        } else {
            deleteBtn.classList.add('d-none');
        }
    }
});
</script>

<!-- Scroll to Bottom Button -->
<button id="scrollToBottomBtn" class="btn btn-primary rounded-circle shadow-lg position-fixed" 
        style="bottom: 20px; right: 20px; width: 50px; height: 50px; z-index: 1000; display: none;"
        title="Scroll to bottom">
    <i class="bi bi-arrow-down"></i>
</button>

<script>
// Scroll to Bottom functionality
const scrollBtn = document.getElementById('scrollToBottomBtn');

// Show button when user scrolls down
window.addEventListener('scroll', function() {
    if (window.scrollY > 200) {
        scrollBtn.style.display = 'block';
    } else {
        scrollBtn.style.display = 'none';
    }
});

// Scroll to bottom when clicked
scrollBtn.addEventListener('click', function() {
    window.scrollTo({
        top: document.body.scrollHeight,
        behavior: 'smooth'
    });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
