<?php
require __DIR__ . '/bootstrap.php';
require_staff();

$saleId = $_GET['sale_id'] ?? 0;

// Get sale details
$stmt = $pdo->prepare("
    SELECT s.*, u.name as cashier_name
    FROM sales s
    JOIN users u ON s.user_id = u.id
    WHERE s.id = :id
");
$stmt->execute(['id' => $saleId]);
$sale = $stmt->fetch();

if (!$sale) {
    die('Sale not found');
}

// Get sale items
$items = $pdo->prepare("
    SELECT si.*, p.name as product_name, p.product_code
    FROM sale_items si
    JOIN products p ON si.product_id = p.id
    WHERE si.sale_id = :sale_id
");
$items->execute(['sale_id' => $saleId]);
$saleItems = $items->fetchAll();

$config = require __DIR__ . '/config/config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receipt - <?php echo html_escape($sale['sale_number']); ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        @media print {
            .no-print { display: none !important; }
            body { margin: 0; padding: 20px; }
            .receipt { box-shadow: none !important; }
        }
        
        .receipt {
            max-width: 400px;
            margin: 0 auto;
            padding: 20px;
            font-family: 'Courier New', monospace;
        }
        
        .receipt-header {
            text-align: center;
            border-bottom: 2px dashed #000;
            padding-bottom: 15px;
            margin-bottom: 15px;
        }
        
        .receipt-footer {
            text-align: center;
            border-top: 2px dashed #000;
            padding-top: 15px;
            margin-top: 15px;
        }
        
        .item-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 5px;
        }
        
        .total-row {
            font-weight: bold;
            font-size: 1.2em;
            border-top: 2px solid #000;
            padding-top: 10px;
            margin-top: 10px;
        }
    </style>
</head>
<body class="bg-light">

<div class="container py-4">
    <div class="receipt bg-white shadow-sm">
        <!-- Header -->
        <div class="receipt-header">
            <img src="logos/shelfmaster logo.svg" alt="ShelfMaster" style="height: 40px; margin-bottom: 10px;">
            <h4 class="mb-1">ShelfMaster</h4>
            <p class="mb-0 small">Your Shelf. Your Success.</p>
            <p class="mb-0 small">Tel: +256-XXX-XXXXXX</p>
            <p class="mb-0 small">Email: info@shelfmaster.com</p>
        </div>
        
        <!-- Sale Info -->
        <div class="mb-3">
            <div class="d-flex justify-content-between small">
                <span>Receipt No:</span>
                <strong><?php echo html_escape($sale['sale_number']); ?></strong>
            </div>
            <div class="d-flex justify-content-between small">
                <span>Date:</span>
                <strong><?php echo date('d/m/Y H:i', strtotime($sale['created_at'])); ?></strong>
            </div>
            <div class="d-flex justify-content-between small">
                <span>Cashier:</span>
                <strong><?php echo html_escape($sale['cashier_name']); ?></strong>
            </div>
            <?php if ($sale['customer_name']): ?>
                <div class="d-flex justify-content-between small">
                    <span>Customer:</span>
                    <strong><?php echo html_escape($sale['customer_name']); ?></strong>
                </div>
            <?php endif; ?>
            <?php if ($sale['customer_contact']): ?>
                <div class="d-flex justify-content-between small">
                    <span>Contact:</span>
                    <strong><?php echo html_escape($sale['customer_contact']); ?></strong>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Items -->
        <div style="border-top: 1px dashed #000; border-bottom: 1px dashed #000; padding: 10px 0; margin: 15px 0;">
            <table class="table table-sm mb-0" style="font-size: 0.9em;">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th class="text-center">Qty</th>
                        <th class="text-end">Price</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($saleItems as $item): ?>
                        <tr>
                            <td>
                                <?php echo html_escape($item['product_name']); ?>
                                <br><small class="text-muted"><?php echo html_escape($item['product_code']); ?></small>
                            </td>
                            <td class="text-center"><?php echo $item['quantity']; ?></td>
                            <td class="text-end"><?php echo number_format($item['unit_price'], 0); ?></td>
                            <td class="text-end"><?php echo number_format($item['subtotal'], 0); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Total -->
        <div class="total-row">
            <div class="d-flex justify-content-between">
                <span>TOTAL:</span>
                <span>UGX <?php echo number_format($sale['total_amount'], 0); ?></span>
            </div>
            <div class="d-flex justify-content-between small mt-2">
                <span>Payment Method:</span>
                <span><?php echo ucwords(str_replace('_', ' ', $sale['payment_method'])); ?></span>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="receipt-footer">
            <p class="mb-1 small">Thank you for your business!</p>
            <p class="mb-0 small">Please keep this receipt for your records</p>
            <p class="mb-0 small mt-2">Goods sold are not returnable</p>
        </div>
    </div>
    
    <!-- Action Buttons -->
    <div class="text-center mt-4 no-print">
        <button onclick="window.print()" class="btn btn-primary">
            <i class="bi bi-printer me-1"></i> Print Receipt
        </button>
        <a href="sales.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to Sales
        </a>
    </div>
</div>

<script>
// Auto-print on load (optional)
// window.onload = function() { window.print(); }
</script>

</body>
</html>
