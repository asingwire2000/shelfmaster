<?php
require __DIR__ . '/bootstrap.php';
require_staff();

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0">Support & Help</h1>
        <p class="text-muted">Get help with ShelfMaster inventory management.</p>
    </div>
</div>

<div class="row g-4">
    <!-- Quick Start Guide -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-rocket-takeoff me-2"></i>Quick Start Guide</h5>
            </div>
            <div class="card-body">
                <h6 class="fw-bold">Getting Started</h6>
                <ol class="mb-3">
                    <li class="mb-2">Add your <strong>Categories</strong> and <strong>Suppliers</strong> first</li>
                    <li class="mb-2">Create <strong>Products</strong> with SKU codes and pricing</li>
                    <li class="mb-2">Set reorder levels to get low stock alerts</li>
                    <li class="mb-2">Record stock movements for inventory tracking</li>
                    <li class="mb-2">Create purchase orders to restock items</li>
                </ol>
                <div class="alert alert-info mb-0">
                    <i class="bi bi-info-circle me-2"></i>
                    <strong>Tip:</strong> Use the Reports page to monitor your inventory performance and identify trends.
                </div>
            </div>
        </div>
    </div>

    <!-- Common Tasks -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-success text-white">
                <h5 class="mb-0"><i class="bi bi-list-check me-2"></i>Common Tasks</h5>
            </div>
            <div class="card-body">
                <div class="list-group list-group-flush">
                    <a href="products.php" class="list-group-item list-group-item-action">
                        <i class="bi bi-box-seam text-primary me-2"></i>
                        <strong>Manage Products</strong>
                        <p class="mb-0 small text-muted">Add, edit, or view product inventory</p>
                    </a>
                    <a href="stock.php" class="list-group-item list-group-item-action">
                        <i class="bi bi-arrow-left-right text-success me-2"></i>
                        <strong>Record Stock Movement</strong>
                        <p class="mb-0 small text-muted">Adjust inventory levels and track changes</p>
                    </a>
                    <a href="purchase_orders.php" class="list-group-item list-group-item-action">
                        <i class="bi bi-bag text-info me-2"></i>
                        <strong>Create Purchase Order</strong>
                        <p class="mb-0 small text-muted">Order stock from suppliers</p>
                    </a>
                    <a href="reports.php" class="list-group-item list-group-item-action">
                        <i class="bi bi-bar-chart text-warning me-2"></i>
                        <strong>View Reports</strong>
                        <p class="mb-0 small text-muted">Analyze inventory performance</p>
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- FAQs -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-question-circle me-2"></i>Frequently Asked Questions</h5>
            </div>
            <div class="card-body">
                <div class="accordion" id="faqAccordion">
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#faq1">
                                How do I add a new product?
                            </button>
                        </h2>
                        <div id="faq1" class="accordion-collapse collapse show" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                Go to <strong>Stock</strong> page and click the <strong>"Add Product"</strong> button. Fill in the product details including name, category, supplier, pricing, and reorder level. The SKU code is auto-generated.
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq2">
                                What is a reorder level?
                            </button>
                        </h2>
                        <div id="faq2" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                The reorder level is the minimum quantity threshold. When stock falls to or below this level, the product appears in the low stock alerts on the Reports page, reminding you to reorder.
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq3">
                                How do I record stock adjustments?
                            </button>
                        </h2>
                        <div id="faq3" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                Navigate to <strong>Orders</strong> (Stock Movements) and click <strong>"Record Movement"</strong>. Select the product, enter the quantity change (use negative values for deductions), choose the movement type, and add any reference notes.
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq4">
                                What's the difference between cost price and sale price?
                            </button>
                        </h2>
                        <div id="faq4" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                <strong>Cost Price</strong> is what you pay to acquire the product from suppliers. <strong>Sale Price</strong> is what you charge customers. The difference is your profit margin.
                            </div>
                        </div>
                    </div>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#faq5">
                                How do I manage user access?
                            </button>
                        </h2>
                        <div id="faq5" class="accordion-collapse collapse" data-bs-parent="#faqAccordion">
                            <div class="accordion-body">
                                Only <strong>Super Admins</strong> can manage users. Go to the <strong>Users</strong> page to add, edit, or remove user accounts and assign roles (Super Admin, Director, Admin, or Staff).
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Contact Support -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm border-primary border-2">
            <div class="card-header bg-primary bg-opacity-10">
                <h5 class="mb-0 text-primary"><i class="bi bi-headset me-2"></i>Need More Help?</h5>
            </div>
            <div class="card-body">
                <p class="mb-3">Our support team is here to assist you with any questions or issues.</p>
                
                <div class="d-grid gap-2">
                    <a href="mailto:support@shelfmasterapp.com" class="btn btn-primary">
                        <i class="bi bi-envelope me-2"></i>Email Support
                    </a>
                    <a href="tel:+256-XXX-XXXXXX" class="btn btn-outline-primary">
                        <i class="bi bi-telephone me-2"></i>Call Support
                    </a>
                </div>

                <hr>

                <div class="small text-muted">
                    <p class="mb-2"><strong>Support Hours:</strong></p>
                    <p class="mb-1">Monday - Friday: 8:00 AM - 6:00 PM</p>
                    <p class="mb-0">Saturday: 9:00 AM - 1:00 PM</p>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm mt-3">
            <div class="card-body text-center">
                <i class="bi bi-info-circle text-muted fs-1 mb-2"></i>
                <h6 class="fw-bold">System Information</h6>
                <p class="small text-muted mb-2">ShelfMaster v1.0</p>
                <p class="small text-muted mb-0">
                    <strong>Your Role:</strong> 
                    <span class="badge text-bg-primary"><?php echo ucfirst(str_replace('_', ' ', $user['role'] ?? 'Staff')); ?></span>
                </p>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
