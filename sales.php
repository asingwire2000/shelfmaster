<?php
/**
 * Sales Point of Sale (POS) Page
 * 
 * This is the main interface for recording sales.
 * Features:
 * - Product Search & visual grid
 * - Shopping Cart functionality (Add, Remove, Update Qty/Price)
 * - Support for Retail and Wholesale pricing modes
 * - Checkout handling with transaction logging
 * - Inventory deduction and Stock Movement recording
 */
require __DIR__ . '/bootstrap.php';
require_staff(); // Access Control: Staff and above
$user = current_user();


$errors = [];
$success = '';

// Fetch all products with positive stock for the POS interface
// We optimize this query to select only needed fields for the frontend JS
$products = $pdo->query("
    SELECT id, product_code, name, cost_price, sale_price, wholesale_price, quantity_on_hand 
    FROM products 
    WHERE quantity_on_hand > 0 
    ORDER BY name
")->fetchAll();

// Process sale submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_sale') {
    verify_csrf();
    
    $customerName = trim($_POST['customer_name'] ?? '');
    $customerContact = trim($_POST['customer_contact'] ?? '');
    $paymentMethod = $_POST['payment_method'] ?? 'cash';
    $saleType = $_POST['sale_type'] ?? 'retail';
    $cart = json_decode($_POST['cart_data'] ?? '[]', true);
    
    if (empty($cart)) {
        $errors[] = 'Cart is empty. Please add products to sell.';
    } else {
        try {
            $pdo->beginTransaction();
            
            // Calculate total
            $totalAmount = 0;
            foreach ($cart as $item) {
                $totalAmount += $item['subtotal'];
            }
            
            // Generate sale number
            $saleNumber = 'SALE-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
            
            // Insert sale
            $stmt = $pdo->prepare("
                INSERT INTO sales (sale_number, customer_name, customer_contact, total_amount, payment_method, sale_type, user_id)
                VALUES (:sale_number, :customer_name, :customer_contact, :total_amount, :payment_method, :sale_type, :user_id)
            ");
            $stmt->execute([
                'sale_number' => $saleNumber,
                'customer_name' => $customerName ?: null,
                'customer_contact' => $customerContact ?: null,
                'total_amount' => $totalAmount,
                'payment_method' => $paymentMethod,
                'sale_type' => $saleType,
                'user_id' => $user['id']
            ]);
            
            $saleId = $pdo->lastInsertId();
            
            // Insert sale items and update inventory
            $itemStmt = $pdo->prepare("
                INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, cost_price, subtotal)
                VALUES (:sale_id, :product_id, :quantity, :unit_price, :cost_price, :subtotal)
            ");
            
            $updateStmt = $pdo->prepare("
                UPDATE products 
                SET quantity_on_hand = quantity_on_hand - :quantity 
                WHERE id = :product_id
            ");
            
            $movementStmt = $pdo->prepare("
                INSERT INTO stock_movements (product_id, quantity, movement_type, reference, created_by)
                VALUES (:product_id, :quantity, 'sale', :reference, :created_by)
            ");
            
            foreach ($cart as $item) {
                // Insert sale item
                $itemStmt->execute([
                    'sale_id' => $saleId,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'cost_price' => $item['cost_price'] ?? 0,
                    'subtotal' => $item['subtotal']
                ]);
                
                // Update inventory
                $updateStmt->execute([
                    'quantity' => $item['quantity'],
                    'product_id' => $item['product_id']
                ]);
                
                // Record stock movement
                $movementStmt->execute([
                    'product_id' => $item['product_id'],
                    'quantity' => -$item['quantity'],
                    'reference' => $saleNumber,
                    'created_by' => $user['id']
                ]);
            }
            
            $pdo->commit();
            
            // Log activity
            log_activity('New Sale', "Created Sale #$saleNumber for UGX " . number_format($totalAmount));
            
            // Redirect to print receipt
            header("Location: print_receipt.php?sale_id=$saleId");
            exit;
            
        } catch (Throwable $e) {
            $pdo->rollBack();
            $errors[] = 'Failed to process sale: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0">Sales (POS)</h1>
        <p class="text-muted">Create retail and wholesale sales with receipt printing.</p>
    </div>
    <div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#cartModal">
            <i class="bi bi-plus-circle me-1"></i> New Sale <span id="cartBadge" class="badge bg-danger ms-1" style="display: none;">0</span>
        </button>
    </div>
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

<!-- Product Grid (Full Width) -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">
        <h5 class="mb-0"><i class="bi bi-grid me-2"></i>Products</h5>
    </div>
    <div class="card-body">
        <input type="text" id="productSearch" class="form-control mb-3" placeholder="Search products...">
        <div id="productGrid" class="row g-3">
            <?php foreach ($products as $product): ?>
                <div class="col-6 col-md-4 col-lg-3 product-item" data-name="<?php echo html_escape(strtolower($product['name'])); ?>">
                    <div class="card border product-card h-100" style="cursor: pointer;" 
                         onclick="addToCart(<?php echo $product['id']; ?>, '<?php echo html_escape($product['name']); ?>', <?php echo $product['cost_price']; ?>, <?php echo $product['sale_price']; ?>, <?php echo $product['wholesale_price']; ?>, <?php echo $product['quantity_on_hand']; ?>)">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div class="flex-grow-1">
                                    <h6 class="mb-1"><?php echo html_escape($product['name']); ?></h6>
                                    <small class="text-muted"><?php echo html_escape($product['product_code']); ?></small>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <span class="badge text-bg-success">Retail: UGX <?php echo number_format($product['sale_price'], 0); ?></span>
                                    <br><span class="badge text-bg-info">Wholesale: UGX <?php echo number_format($product['wholesale_price'], 0); ?></span>
                                </div>
                                <small class="text-muted">Stock: <?php echo $product['quantity_on_hand']; ?></small>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Shopping Cart Modal -->
<div class="modal fade" id="cartModal" tabindex="-1" aria-labelledby="cartModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="cartModalLabel"><i class="bi bi-cart me-2"></i>Shopping Cart</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form method="post" id="saleForm">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="create_sale">
                    <input type="hidden" name="cart_data" id="cartData">
                    
                    <div class="row mb-3">
                        <div class="col-md-6">
                            <label class="form-label small">Customer Name (Optional)</label>
                            <input type="text" class="form-control" name="customer_name" placeholder="Enter customer name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small">Contact (Optional)</label>
                            <input type="tel" class="form-control" name="customer_contact" placeholder="0700000000">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label small">Payment Method</label>
                        <select class="form-select" name="payment_method" required>
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="mobile_money">Mobile Money</option>
                        </select>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label small">Sale Type</label>
                        <input type="hidden" name="sale_type" id="saleTypeInput" value="retail">
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-success flex-fill sale-type-btn active" data-type="retail" onclick="setSaleType('retail')">
                                <i class="bi bi-shop me-1"></i> Retail Sale
                            </button>
                            <button type="button" class="btn btn-outline-info flex-fill sale-type-btn" data-type="wholesale" onclick="setSaleType('wholesale')">
                                <i class="bi bi-box-seam me-1"></i> Wholesale Sale
                            </button>
                        </div>
                        <small class="text-muted d-block mt-1">Retail uses standard pricing, Wholesale uses bulk pricing</small>
                    </div>
                    
                    <hr>

                    <!-- Product Search & Add Section -->
                    <div class="bg-light p-3 rounded mb-3">
                        <label class="form-label small fw-bold">Add Item to Sale</label>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <input type="text" id="modalProductSearch" class="form-control" list="productOptions" placeholder="Type product name or code...">
                                <datalist id="productOptions">
                                    <?php foreach ($products as $p): ?>
                                        <option value="<?php echo html_escape($p['name']); ?>"><?php echo html_escape($p['product_code']); ?> - Stock: <?php echo $p['quantity_on_hand']; ?></option>
                                    <?php endforeach; ?>
                                </datalist>
                            </div>
                            <div class="col-md-3">
                                <input type="number" id="modalProductQty" class="form-control" placeholder="Qty" value="1" min="1">
                            </div>
                            <div class="col-md-3">
                                <button type="button" class="btn btn-primary w-100" onclick="addItemFromForm()">
                                    <i class="bi bi-plus-lg"></i> Add
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <div id="cartItems" style="max-height: 400px; overflow-y: auto;">
                        <p class="text-muted text-center py-3">Cart is empty. Add products above.</p>
                    </div>
                    
                    <hr>
                    
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0">Total:</h5>
                        <h4 class="mb-0 text-primary">UGX <span id="cartTotal">0</span></h4>
                    </div>
                    
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-success btn-lg" id="checkoutBtn" disabled>
                            <i class="bi bi-check-circle me-1"></i> Complete Sale & Print Receipt
                        </button>
                        <button type="button" class="btn btn-outline-danger" onclick="clearCart()">
                            <i class="bi bi-trash me-1"></i> Clear Cart
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
const allProducts = <?php echo json_encode($products); ?>;
let cart = [];
let currentSaleType = 'retail'; // Track current sale type

function addItemFromForm() {
    const input = document.getElementById('modalProductSearch');
    const qtyInput = document.getElementById('modalProductQty');
    const name = input.value.trim();
    const qty = parseInt(qtyInput.value) || 1;
    
    if (!name) return;
    
    const product = allProducts.find(p => p.name === name || p.product_code === name);
    
    if (product) {
        addToCart(product.id, product.name, product.cost_price, product.sale_price, product.wholesale_price, product.quantity_on_hand, qty);
        input.value = '';
        qtyInput.value = '1';
        input.focus();
    } else {
        alert('Product not found in system. Please select a valid product.');
    }
}

function setSaleType(type) {
    currentSaleType = type;
    document.getElementById('saleTypeInput').value = type;
    
    // Update button states
    document.querySelectorAll('.sale-type-btn').forEach(btn => {
        if (btn.dataset.type === type) {
            btn.classList.remove('btn-outline-success', 'btn-outline-info');
            btn.classList.add(type === 'retail' ? 'btn-success' : 'btn-info', 'active');
        } else {
            btn.classList.remove('btn-success', 'btn-info', 'active');
            btn.classList.add(type === 'retail' ? 'btn-outline-info' : 'btn-outline-success');
        }
    });
    
    // Update all items in cart to use new pricing
    cart.forEach(item => {
        const product = allProducts.find(p => p.id === item.product_id);
        if (product) {
            const newPrice = type === 'retail' ? product.sale_price : product.wholesale_price;
            item.unit_price = newPrice;
            item.subtotal = item.quantity * newPrice;
        }
    });
    
    updateCartDisplay();
}

function addToCart(productId, productName, costPrice, retailPrice, wholesalePrice, maxStock, quantityToAdd = 1) {
    // Determine which price to use based on sale type
    const salePrice = currentSaleType === 'retail' ? retailPrice : wholesalePrice;
    
    if (currentSaleType === 'wholesale' && wholesalePrice === 0) {
        alert('Wholesale price not set for this product. Please use retail pricing or contact administrator.');
        return;
    }
    const existing = cart.find(item => item.product_id === productId);
    const wasEmpty = cart.length === 0;
    
    if (existing) {
        if (existing.quantity + quantityToAdd <= maxStock) {
            existing.quantity += quantityToAdd;
            existing.subtotal = existing.quantity * existing.unit_price;
        } else {
            alert('Cannot add more. Maximum stock reached for this product');
            return;
        }
    } else {
        if (quantityToAdd > maxStock) {
            alert('Insufficient stock available.');
            return;
        }
        cart.push({
            product_id: productId,
            product_name: productName,
            cost_price: costPrice,
            retail_price: retailPrice,
            wholesale_price: wholesalePrice,
            quantity: quantityToAdd,
            unit_price: salePrice,
            subtotal: salePrice * quantityToAdd,
            max_stock: maxStock
        });
    }
    
    updateCartDisplay();
    
    // Auto-open modal only if added from grid
    if (document.getElementById('cartModal').style.display === 'none' || !document.body.classList.contains('modal-open')) {
         const cartModal = new bootstrap.Modal(document.getElementById('cartModal'));
         cartModal.show();
    }
}

function removeFromCart(productId) {
    cart = cart.filter(item => item.product_id !== productId);
    updateCartDisplay();
}

function updateQuantity(productId, change) {
    const item = cart.find(item => item.product_id === productId);
    if (item) {
        item.quantity += change;
        if (item.quantity <= 0) {
            removeFromCart(productId);
        } else if (item.quantity > item.max_stock) {
            item.quantity = item.max_stock;
        } else {
            item.subtotal = item.quantity * item.unit_price;
        }
        updateCartDisplay();
    }
}

function updatePrice(productId, newPrice) {
    const item = cart.find(item => item.product_id === productId);
    if (item) {
        const price = parseFloat(newPrice) || 0;
        if (price < item.cost_price) {
            if (!confirm(`Warning: Price (${price.toLocaleString()}) is below cost (${item.cost_price.toLocaleString()}). Continue?`)) {
                return false;
            }
        }
        item.unit_price = price;
        item.subtotal = item.quantity * price;
        updateCartDisplay();
        return true;
    }
    return false;
}

function updateCartDisplay() {
    const cartItems = document.getElementById('cartItems');
    const cartTotal = document.getElementById('cartTotal');
    const checkoutBtn = document.getElementById('checkoutBtn');
    const cartData = document.getElementById('cartData');
    const cartBadge = document.getElementById('cartBadge');
    
    // Update badge
    if (cart.length > 0) {
        cartBadge.textContent = cart.length;
        cartBadge.style.display = 'inline-block';
    } else {
        cartBadge.style.display = 'none';
    }
    
    if (cart.length === 0) {
        cartItems.innerHTML = '<p class="text-muted text-center py-3">Cart is empty. Click products to add them.</p>';
        cartTotal.textContent = '0';
        checkoutBtn.disabled = true;
        cartData.value = '';
        return;
    }
    
    let html = '';
    let total = 0;
    
    cart.forEach(item => {
        total += item.subtotal;
        const profit = item.unit_price - item.cost_price;
        const profitPercent = item.cost_price > 0 ? ((profit / item.cost_price) * 100).toFixed(1) : 0;
        const profitClass = profit >= 0 ? 'text-success' : 'text-danger';
        
        html += `
            <div class="mb-3 p-2 bg-light rounded">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div class="flex-grow-1">
                        <div class="small fw-semibold">${item.product_name}</div>
                        <div class="small text-muted">Buying Price: UGX ${item.cost_price.toLocaleString()}</div>
                        <div class="small ${profitClass}">Profit: UGX ${profit.toLocaleString()} (${profitPercent}%)</div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeFromCart(${item.product_id})">
                        <i class="bi bi-x"></i>
                    </button>
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label small mb-1">Quantity</label>
                        <div class="input-group input-group-sm">
                            <button type="button" class="btn btn-outline-secondary" onclick="updateQuantity(${item.product_id}, -1)">-</button>
                            <input type="number" class="form-control text-center" value="${item.quantity}" readonly>
                            <button type="button" class="btn btn-outline-secondary" onclick="updateQuantity(${item.product_id}, 1)">+</button>
                        </div>
                    </div>
                    <div class="col-6">
                        <label class="form-label small mb-1">Selling Price</label>
                        <input type="number" class="form-control form-control-sm" id="price_${item.product_id}" value="${item.unit_price}" 
                               onchange="updatePrice(${item.product_id}, this.value)" min="0" step="100">
                    </div>
                </div>
                <div class="text-end mt-2">
                    <strong>Subtotal: UGX ${item.subtotal.toLocaleString()}</strong>
                </div>
            </div>
        `;
    });
    
    cartItems.innerHTML = html;
    cartTotal.textContent = total.toLocaleString();
    checkoutBtn.disabled = false;
    cartData.value = JSON.stringify(cart);
}

function clearCart() {
    if (confirm('Are you sure you want to clear the cart?')) {
        cart = [];
        updateCartDisplay();
    }
}

// Product search
document.getElementById('productSearch').addEventListener('input', function(e) {
    const search = e.target.value.toLowerCase();
    document.querySelectorAll('.product-item').forEach(item => {
        const name = item.dataset.name;
        item.style.display = name.includes(search) ? '' : 'none';
    });
});
</script>

<style>
.product-card:hover {
    border-color: #0d6efd !important;
    transform: translateY(-2px);
    transition: all 0.2s;
}

.sale-type-btn {
    transition: all 0.3s ease;
    font-weight: 500;
}

.sale-type-btn.active {
    box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.25);
}

.sale-type-btn:not(.active):hover {
    transform: translateY(-1px);
}
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>
