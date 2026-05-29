<?php
require __DIR__ . '/bootstrap.php';
require_staff();

$orderId = $_GET['order_id'] ?? 0;

// Get purchase order details
$stmt = $pdo->prepare("
    SELECT po.*, s.name as supplier_name, s.phone as supplier_contact, s.email as supplier_email
    FROM purchase_orders po
    JOIN suppliers s ON po.supplier_id = s.id
    WHERE po.id = :id
");
$stmt->execute(['id' => $orderId]);
$order = $stmt->fetch();

if (!$order) {
    die('Purchase order not found');
}

// Get order items
$items = $pdo->prepare("
    SELECT poi.*, p.name as product_name, p.product_code
    FROM purchase_order_items poi
    JOIN products p ON poi.product_id = p.id
    WHERE poi.purchase_order_id = :order_id
");
$items->execute(['order_id' => $orderId]);
$orderItems = $items->fetchAll();

$config = require __DIR__ . '/config/config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Order Invoice - PO #<?php echo $order['id']; ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        @media print {
            .no-print { display: none !important; }
            body { margin: 0; padding: 20px; }
        }
        
        .invoice {
            max-width: 800px;
            margin: 0 auto;
            padding: 40px;
            background: white;
        }
        
        .invoice-header {
            border-bottom: 3px solid #0d6efd;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        
        .invoice-footer {
            border-top: 2px solid #dee2e6;
            padding-top: 20px;
            margin-top: 30px;
        }
    </style>
</head>
<body class="bg-light">

<div class="container py-4">
    <div class="invoice shadow-sm">
        <!-- Header -->
        <div class="invoice-header">
            <div class="row">
                <div class="col-6">
                    <img src="logos/shelfmaster logo.svg" alt="ShelfMaster" style="height: 50px; margin-bottom: 15px;">
                    <h2 class="mb-3">PURCHASE ORDER</h2>
                    <p class="mb-1"><strong>ShelfMaster</strong></p>
                    <p class="mb-1">Tel: +256-XXX-XXXXXX</p>
                    <p class="mb-0">Email: info@shelfmaster.com</p>
                </div>
                <div class="col-6 text-end">
                    <h4 class="text-primary mb-3">PO #<?php echo $order['id']; ?></h4>
                    <?php if (!empty($order['reference'])): ?>
                        <p class="mb-1 text-muted small">Ref: <?php echo html_escape($order['reference']); ?></p>
                    <?php endif; ?>
                    <p class="mb-1"><strong>Date:</strong> <?php echo date('d/m/Y', strtotime($order['created_at'])); ?></p>
                    <p class="mb-1"><strong>Status:</strong> 
                        <span class="badge text-bg-<?php echo $order['status'] === 'completed' ? 'success' : ($order['status'] === 'pending' ? 'warning' : 'secondary'); ?>">
                            <?php echo ucfirst($order['status']); ?>
                        </span>
                    </p>
                </div>
            </div>
        </div>
        
        <!-- Supplier Info -->
        <div class="row mb-4">
            <div class="col-6">
                <h5 class="mb-3">Supplier Information</h5>
                <p class="mb-1"><strong><?php echo html_escape($order['supplier_name']); ?></strong></p>
                <?php if ($order['supplier_contact']): ?>
                    <p class="mb-1">Tel: <?php echo html_escape($order['supplier_contact']); ?></p>
                <?php endif; ?>
                <?php if ($order['supplier_email']): ?>
                    <p class="mb-0">Email: <?php echo html_escape($order['supplier_email']); ?></p>
                <?php endif; ?>
            </div>
            <div class="col-6">
                <h5 class="mb-3">Delivery Information</h5>
                <p class="mb-1">Expected Date: <?php echo $order['expected_date'] ? date('d/m/Y', strtotime($order['expected_date'])) : 'Not specified'; ?></p>
            </div>
        </div>
        
        <!-- Items Table -->
        <table class="table table-bordered">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Product Code</th>
                    <th>Product Name</th>
                    <th class="text-center">Quantity</th>
                    <th class="text-end">Unit Price</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $subtotal = 0;
                $itemNumber = 1;
                foreach ($orderItems as $item): 
                    $itemTotal = $item['ordered_qty'] * $item['unit_cost'];
                    $subtotal += $itemTotal;
                ?>
                    <tr>
                        <td><?php echo $itemNumber++; ?></td>
                        <td><?php echo html_escape($item['product_code']); ?></td>
                        <td><?php echo html_escape($item['product_name']); ?></td>
                        <td class="text-center"><?php echo $item['ordered_qty']; ?></td>
                        <td class="text-end">UGX <?php echo number_format($item['unit_cost'], 0); ?></td>
                        <td class="text-end">UGX <?php echo number_format($itemTotal, 0); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="5" class="text-end"><strong>TOTAL:</strong></td>
                    <td class="text-end"><strong>UGX <?php echo number_format($subtotal, 0); ?></strong></td>
                </tr>
            </tfoot>
        </table>
        
        <!-- Notes -->
        <?php if ($order['notes']): ?>
            <div class="mt-4">
                <h6>Notes:</h6>
                <p class="text-muted"><?php echo nl2br(html_escape($order['notes'])); ?></p>
            </div>
        <?php endif; ?>
        
        <!-- Footer -->
        <div class="invoice-footer">
            <div class="row">
                <div class="col-6">
                    <p class="mb-1"><strong>Terms & Conditions:</strong></p>
                    <p class="small text-muted mb-0">
                        - Payment due within 30 days<br>
                        - Goods must match specifications<br>
                        - Delivery as per agreed schedule
                    </p>
                </div>
                <div class="col-6 text-end">
                    <p class="mb-1"><strong>Authorized Signature:</strong></p>
                    <div style="height: 50px; border-bottom: 1px solid #000; width: 200px; margin-left: auto;"></div>
                    <p class="small text-muted mt-2">Date: _______________</p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Action Buttons -->
    <div class="text-center mt-4 no-print">
        <button onclick="window.print()" class="btn btn-primary">
            <i class="bi bi-printer me-1"></i> Print Invoice
        </button>
        <a href="purchase_orders.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Purchase Orders
        </a>
    </div>
</div>

</body>
</html>
