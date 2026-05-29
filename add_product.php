<?php
/**
 * Add New Product Page
 * 
 * Allows authorized users to create new products.
 * Features:
 * - Form validation
 * - Dynamic category and supplier selection specific to product creation
 * - Auto-calc suggestions for retail/wholesale prices via JS
 * - Form processing with stock initialization
 */
require __DIR__ . '/bootstrap.php';
require_admin(); // Access Control: Admin and above

$errors = [];
$categories = $pdo->query('SELECT id, name FROM categories WHERE is_active = 1 ORDER BY name')->fetchAll();
$suppliers = $pdo->query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    
    // Collect form data with basic sanitization
    $data = [
        'name' => trim($_POST['name'] ?? ''),
        'category_id' => $_POST['category_id'] ?: null,
        'supplier_id' => $_POST['supplier_id'] ?: null,
        'description' => trim($_POST['description'] ?? ''),
        'cost_price' => (float) ($_POST['cost_price'] ?? 0),
        'sale_price' => (float) ($_POST['sale_price'] ?? 0),
        'wholesale_price' => (float) ($_POST['wholesale_price'] ?? 0),
        'currency' => $_POST['currency'] ?? 'UGX',
        'quantity' => (int) ($_POST['quantity'] ?? 0),
    ];

    $requiredErrors = validate_required([
        'name' => 'Name',
    ], $data);
    $errors = array_merge($errors, $requiredErrors);

    if ($data['cost_price'] < 0 || $data['sale_price'] < 0) {
        $errors[] = 'Prices must be zero or greater.';
    }

    if (!$errors) {
        // Auto-generate product code
        $product_code = 'PROD-' . strtoupper(bin2hex(random_bytes(4)));
        
        $stmt = $pdo->prepare('INSERT INTO products (product_code, name, category_id, supplier_id, description, cost_price, sale_price, wholesale_price, currency, quantity_on_hand, expiry_date) VALUES (:product_code, :name, :category_id, :supplier_id, :description, :cost_price, :sale_price, :wholesale_price, :currency, :quantity_on_hand, :expiry_date)');
        $stmt->execute([
            'product_code' => $product_code,
            'name' => $data['name'],
            'category_id' => $data['category_id'] ?: null,
            'supplier_id' => $data['supplier_id'] ?: null,
            'description' => $data['description'] ?: null,
            'cost_price' => $data['cost_price'],
            'sale_price' => $data['sale_price'],
            'wholesale_price' => $data['wholesale_price'],
            'currency' => $data['currency'],
            'quantity_on_hand' => $data['quantity'],
        ]);
        
        log_activity('Create Product', "Added product: {$data['name']} ({$product_code})");
        
        set_flash('success', 'Product created successfully.');
        redirect('products.php');
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold mb-0">Add New Product</h2>
            <p class="text-muted small">Create a new product in your stock inventory</p>
        </div>
        <a href="products.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Stock
        </a>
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

                    <form method="post">
                        <?php echo csrf_field(); ?>
                        
                        <div class="row g-3">
                            <div class="col-md-12">
                                <label class="form-label fw-semibold">Product Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="name" value="<?php echo html_escape($_POST['name'] ?? ''); ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Category</label>
                                <div class="input-group">
                                    <select class="form-select" name="category_id" id="category_id">
                                        <option value="">— Select Category —</option>
                                        <?php foreach ($categories as $category): ?>
                                            <option value="<?php echo $category['id']; ?>" <?php echo (($_POST['category_id'] ?? '') == $category['id']) ? 'selected' : ''; ?>>
                                                <?php echo html_escape($category['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">Supplier</label>
                                <div class="input-group">
                                    <select class="form-select" name="supplier_id" id="supplier_id">
                                        <option value="">— Select Supplier —</option>
                                        <?php foreach ($suppliers as $supplier): ?>
                                            <option value="<?php echo $supplier['id']; ?>" <?php echo (($_POST['supplier_id'] ?? '') == $supplier['id']) ? 'selected' : ''; ?>>
                                                <?php echo html_escape($supplier['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#addSupplierModal">
                                        <i class="bi bi-plus-lg"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-semibold">
                                    Buying Price 
                                    <small class="text-muted">(Cost)</small>
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text">UGX</span>
                                    <input type="number" step="0.01" min="0" class="form-control" id="cost_price" name="cost_price" value="<?php echo html_escape($_POST['cost_price'] ?? '0'); ?>" oninput="calculatePrices()">
                                </div>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-semibold">
                                    Retail Price
                                    <small class="text-success">(+30% auto)</small>
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text">UGX</span>
                                    <input type="number" step="0.01" min="0" class="form-control" id="sale_price" name="sale_price" value="<?php echo html_escape($_POST['sale_price'] ?? '0'); ?>">
                                </div>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-semibold">
                                    Wholesale Price
                                    <small class="text-info">(80% of retail)</small>
                                </label>
                                <div class="input-group">
                                    <span class="input-group-text">UGX</span>
                                    <input type="number" step="0.01" min="0" class="form-control" id="wholesale_price" name="wholesale_price" value="<?php echo html_escape($_POST['wholesale_price'] ?? '0'); ?>">
                                </div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label fw-semibold">Currency</label>
                                <select class="form-select" name="currency">
                                    <option value="UGX" <?php echo (($_POST['currency'] ?? 'UGX') === 'UGX') ? 'selected' : ''; ?>>UGX - Ugandan Shilling</option>
                                    <option value="USD" <?php echo (($_POST['currency'] ?? '') === 'USD') ? 'selected' : ''; ?>>USD - US Dollar ($)</option>
                                    <option value="EUR" <?php echo (($_POST['currency'] ?? '') === 'EUR') ? 'selected' : ''; ?>>EUR - Euro (€)</option>
                                    <option value="GBP" <?php echo (($_POST['currency'] ?? '') === 'GBP') ? 'selected' : ''; ?>>GBP - British Pound (£)</option>
                                    <option value="JPY" <?php echo (($_POST['currency'] ?? '') === 'JPY') ? 'selected' : ''; ?>>JPY - Japanese Yen (¥)</option>
                                    <option value="CAD" <?php echo (($_POST['currency'] ?? '') === 'CAD') ? 'selected' : ''; ?>>CAD - Canadian Dollar (C$)</option>
                                    <option value="AUD" <?php echo (($_POST['currency'] ?? '') === 'AUD') ? 'selected' : ''; ?>>AUD - Australian Dollar (A$)</option>
                                    <option value="INR" <?php echo (($_POST['currency'] ?? '') === 'INR') ? 'selected' : ''; ?>>INR - Indian Rupee (₹)</option>
                                </select>
                            </div>

                            <div class="col-md-12">
                                <label class="form-label fw-semibold">Initial Quantity</label>
                                <input type="number" min="0" class="form-control" name="quantity" value="<?php echo html_escape($_POST['quantity'] ?? '0'); ?>">
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold">Description</label>
                                <textarea class="form-control" rows="4" name="description"><?php echo html_escape($_POST['description'] ?? ''); ?></textarea>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2 mt-4">
                            <a href="products.php" class="btn btn-light px-4">Cancel</a>
                            <button type="submit" class="btn btn-primary px-4">
                                <i class="bi bi-check-lg me-1"></i> Create Product
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Category Modal -->
<div class="modal fade" id="addCategoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="addCategoryForm">
                    <div class="mb-3">
                        <label class="form-label">Category Name</label>
                        <input type="text" class="form-control" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="2"></textarea>
                    </div>
                    <div id="categoryAlert" class="alert alert-danger d-none"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="saveCategory()">Save Category</button>
            </div>
        </div>
    </div>
</div>

<!-- Add Supplier Modal -->
<div class="modal fade" id="addSupplierModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="addSupplierForm">
                    <div class="mb-3">
                        <label class="form-label">Supplier Name</label>
                        <input type="text" class="form-control" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone</label>
                        <input type="text" class="form-control" name="phone">
                    </div>
                    <div id="supplierAlert" class="alert alert-danger d-none"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="saveSupplier()">Save Supplier</button>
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

async function saveCategory() {
    const form = document.getElementById('addCategoryForm');
    const alert = document.getElementById('categoryAlert');
    const modal = bootstrap.Modal.getInstance(document.getElementById('addCategoryModal'));
    
    // Basic validation
    const formData = new FormData(form);
    const data = Object.fromEntries(formData.entries());
    
    if (!data.name) {
        alert.textContent = 'Name is required';
        alert.classList.remove('d-none');
        return;
    }

    try {
        const response = await fetch('api/categories.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });
        
        const result = await response.json();
        
        if (response.ok && result.success) {
            // Add to dropdown and select it
            const select = document.getElementById('category_id');
            const option = new Option(result.category.name, result.category.id, true, true);
            select.add(option);
            
            // Close modal and reset form
            modal.hide();
            form.reset();
            alert.classList.add('d-none');
        } else {
            alert.textContent = result.error || 'Failed to create category';
            alert.classList.remove('d-none');
        }
    } catch (e) {
        alert.textContent = 'An error occurred. Please try again.';
        alert.classList.remove('d-none');
    }
}

async function saveSupplier() {
    const form = document.getElementById('addSupplierForm');
    const alert = document.getElementById('supplierAlert');
    const modal = bootstrap.Modal.getInstance(document.getElementById('addSupplierModal'));
    
    // Basic validation
    const formData = new FormData(form);
    const data = Object.fromEntries(formData.entries());
    
    if (!data.name) {
        alert.textContent = 'Name is required';
        alert.classList.remove('d-none');
        return;
    }

    try {
        const response = await fetch('api/suppliers.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
        });
        
        const result = await response.json();
        
        if (response.ok && result.success) {
            // Add to dropdown and select it
            const select = document.getElementById('supplier_id');
            const option = new Option(result.supplier.name, result.supplier.id, true, true);
            select.add(option);
            
            // Close modal and reset form
            modal.hide();
            form.reset();
            alert.classList.add('d-none');
        } else {
            alert.textContent = result.error || 'Failed to create supplier';
            alert.classList.remove('d-none');
        }
    } catch (e) {
        alert.textContent = 'An error occurred. Please try again.';
        alert.classList.remove('d-none');
    }
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
