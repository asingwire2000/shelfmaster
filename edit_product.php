<?php
/**
 * Edit Product Page
 * 
 * Allows modifying existing product details.
 * Features:
 * - Load existing data
 * - Permission checks (distinct behavior for Admins vs Staff)
 * - 'Pending Update' workflow for non-admin users
 * - Direct update for admins
 */
require __DIR__ . '/bootstrap.php';
// require_admin(); removed - we handle permissions in-file now
require_staff();

$user = current_user();

// Check permissions: Directors/Admins/Super Admins AND Attendants can edit (but attendant goes to approval)
if (!in_array($user['role'], ['director', 'super_admin', 'admin', 'attendant', 'staff'])) {
    set_flash('error', 'You do not have permission to edit products.');
    redirect('products.php');
}

$id = (int) ($_GET['id'] ?? 0);
if (!$id) {
    redirect('products.php');
}

$product = $pdo->prepare('SELECT * FROM products WHERE id = :id');
$product->execute(['id' => $id]);
$product = $product->fetch();

if (!$product) {
    set_flash('error', 'Product not found.');
    redirect('products.php');
}

$errors = [];
$categories = $pdo->query('SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name')->fetchAll();
$suppliers = $pdo->query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    $data = [
        'name' => trim($_POST['name'] ?? ''),
        'category_id' => $_POST['category_id'] ?: null,
        'supplier_id' => $_POST['supplier_id'] ?: null,
        'description' => trim($_POST['description'] ?? ''),
        'cost_price' => (float) ($_POST['cost_price'] ?? 0),
        'sale_price' => (float) ($_POST['sale_price'] ?? 0),
        'wholesale_price' => (float) ($_POST['wholesale_price'] ?? 0),
        'currency' => $_POST['currency'] ?? 'UGX',
        'quantity_on_hand' => (int) ($_POST['quantity_on_hand'] ?? 0),
        'expiry_date' => $_POST['expiry_date'] ?: null,
    ];

    $requiredErrors = validate_required([
        'name' => 'Name',
    ], $data);
    $errors = array_merge($errors, $requiredErrors);

    if ($data['cost_price'] < 0 || $data['sale_price'] < 0) {
        $errors[] = 'Prices must be zero or greater.';
    }

    if (!$errors) {
        // PERMISSION CHECK:
        // If Admin/Director -> Update Directly
        // If Attendant/Staff -> Send to Pending Table
        
        if (in_array($user['role'], ['director', 'super_admin', 'admin'])) {
            $stmt = $pdo->prepare('UPDATE products SET name = :name, category_id = :category_id, supplier_id = :supplier_id, description = :description, cost_price = :cost_price, sale_price = :sale_price, wholesale_price = :wholesale_price, currency = :currency, quantity_on_hand = :quantity_on_hand, expiry_date = :expiry_date WHERE id = :id');
            
            $stmt->execute([
                'name' => $data['name'],
                'category_id' => $data['category_id'],
                'supplier_id' => $data['supplier_id'],
                'description' => $data['description'],
                'cost_price' => $data['cost_price'],
                'sale_price' => $data['sale_price'],
                'wholesale_price' => $data['wholesale_price'],
                'currency' => $data['currency'],
                'quantity_on_hand' => $data['quantity_on_hand'],
                'expiry_date' => $data['expiry_date'],
                'id' => $id
            ]);
            
            log_activity('Edit Product', "Updated product: {$data['name']} (ID: $id)");
            set_flash('success', 'Product updated successfully.');

        } else {
            // Submit for Approval
            $changesJson = json_encode($data);
            
            $stmt = $pdo->prepare("INSERT INTO product_updates_pending (product_id, user_id, changes) VALUES (:product_id, :user_id, :changes)");
            $stmt->execute([
                'product_id' => $id,
                'user_id' => $user['id'],
                'changes' => $changesJson
            ]);
            
            set_flash('success', 'Changes submitted for approval. An admin will review them shortly.');
        }

        redirect('products.php');
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold mb-0">Edit Product</h2>
            <p class="text-muted small">Update product details and pricing</p>
        </div>
        <div class="d-flex gap-2">
            <a href="products.php" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
            <button type="submit" form="productForm" class="btn btn-primary">
                <i class="bi bi-save me-1"></i> Update
            </button>
        </div>
    </div>

    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <?php if ($errors): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as $error): ?>
                                    <li><?php echo html_escape($error); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="post" id="productForm">
                        <?php echo csrf_field(); ?>
                        
                        <div class="row g-3">
                            <div class="col-md-12">
                                <label class="form-label fw-semibold">Product Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="name" value="<?php echo html_escape($_POST['name'] ?? $product['name']); ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Category</label>
                                <select class="form-select" name="category_id">
                                    <option value="">— Select Category —</option>
                                    <?php foreach ($categories as $category): ?>
                                        <option value="<?php echo $category['id']; ?>" <?php echo (($_POST['category_id'] ?? $product['category_id']) == $category['id']) ? 'selected' : ''; ?>>
                                            <?php echo html_escape($category['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Supplier</label>
                                <select class="form-select" name="supplier_id">
                                    <option value="">— Select Supplier —</option>
                                    <?php foreach ($suppliers as $supplier): ?>
                                        <option value="<?php echo $supplier['id']; ?>" <?php echo (($_POST['supplier_id'] ?? $product['supplier_id']) == $supplier['id']) ? 'selected' : ''; ?>>
                                            <?php echo html_escape($supplier['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-semibold">Expiry Date</label>
                                <input type="date" class="form-control" name="expiry_date" value="<?php echo html_escape($_POST['expiry_date'] ?? $product['expiry_date'] ?? ''); ?>">
                                <small class="text-muted">Optional</small>
                            </div>
                            
                            <div class="col-md-3">
                                <label class="form-label fw-semibold">
                                    Buying Price
                                    <small class="text-muted">(Cost)</small>
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text">UGX</span>
                                    <input type="number" step="0.01" min="0" class="form-control" id="cost_price" name="cost_price" value="<?php echo html_escape($_POST['cost_price'] ?? $product['cost_price']); ?>" oninput="calculatePrices()">
                                </div>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-semibold">
                                    Retail Price
                                    <small class="text-success">(+30% auto)</small>
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text">UGX</span>
                                    <input type="number" step="0.01" min="0" class="form-control" id="sale_price" name="sale_price" value="<?php echo html_escape($_POST['sale_price'] ?? $product['sale_price']); ?>">
                                </div>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-semibold">
                                    Wholesale Price
                                    <small class="text-info">(80% of retail)</small>
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text">UGX</span>
                                    <input type="number" step="0.01" min="0" class="form-control" id="wholesale_price" name="wholesale_price" value="<?php echo html_escape($_POST['wholesale_price'] ?? $product['wholesale_price']); ?>">
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Currency</label>
                                <select class="form-select" name="currency">
                                    <?php
                                    $curr = $_POST['currency'] ?? $product['currency'] ?? 'UGX';
                                    $currencies = [
                                        'UGX' => 'UGX - Ugandan Shilling',
                                        'USD' => 'USD - US Dollar ($)',
                                        'EUR' => 'EUR - Euro (€)',
                                        'GBP' => 'GBP - British Pound (£)',
                                        'JPY' => 'JPY - Japanese Yen (¥)',
                                        'CAD' => 'CAD - Canadian Dollar (C$)',
                                        'AUD' => 'AUD - Australian Dollar (A$)',
                                        'INR' => 'INR - Indian Rupee (₹)',
                                    ];
                                    foreach ($currencies as $code => $label): ?>
                                        <option value="<?php echo $code; ?>" <?php echo $curr === $code ? 'selected' : ''; ?>><?php echo $label; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Current Stock</label>
                                <input type="number" class="form-control" name="quantity_on_hand" value="<?php echo html_escape($_POST['quantity_on_hand'] ?? $product['quantity_on_hand']); ?>">
                                <div class="form-text">Adjust quantity directly if needed (e.g., initial stock, corrections).</div>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold">Description</label>
                                <textarea class="form-control" rows="4" name="description"><?php echo html_escape($_POST['description'] ?? $product['description'] ?? ''); ?></textarea>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2 mt-5 pt-3 border-top">
                            <a href="products.php" class="btn btn-light btn-lg px-4">Cancel</a>
                            <button type="submit" class="btn btn-primary btn-lg px-5">
                                <i class="bi bi-save me-1"></i> Update Product
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Automatic Price Calculation
function calculatePrices() {
    const costPrice = parseFloat(document.getElementById('cost_price').value) || 0;
    const retailMarkup = 1.30; // 30% markup
    const wholesaleDiscount = 0.80; // 20% off retail
    
    // Calculate retail price (cost + 30%)
    const retailPrice = costPrice * retailMarkup;
    document.getElementById('sale_price').value = retailPrice.toFixed(2);
    
    // Calculate wholesale price (retail - 20%)
    const wholesalePrice = retailPrice * wholesaleDiscount;
    document.getElementById('wholesale_price').value = wholesalePrice.toFixed(2);
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
