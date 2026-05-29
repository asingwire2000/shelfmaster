<?php
require __DIR__ . '/bootstrap.php';
require_login();

// Filename
$filename = 'products_stock_' . date('Y-m-d_H-i') . '.csv';

// Set Headers for Download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

// Open output stream
$output = fopen('php://output', 'w');

// Add BOM for correct UTF-8 display in Excel
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Column Headers
fputcsv($output, [
    'Product Code',
    'Name',
    'Category',
    'Supplier',
    'Buying Price',
    'Retail Price',
    'Wholesale Price',
    'Currency',
    'Quantity On Hand',
    'Total Cost Value',
    'Total Retail Value'
]);

// Fetch Data
$sql = "
    SELECT 
        p.product_code,
        p.name,
        c.name as category_name,
        s.name as supplier_name,
        p.cost_price,
        p.sale_price,
        p.wholesale_price,
        p.currency,
        p.quantity_on_hand
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    LEFT JOIN suppliers s ON p.supplier_id = s.id
    ORDER BY p.name ASC
";
$products = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

// Output Rows
foreach ($products as $row) {
    $qty = (int)$row['quantity_on_hand'];
    $cost = (float)$row['cost_price'];
    $price = (float)$row['sale_price'];
    
    // Calculate total values
    $totalCost = $qty * $cost;
    $totalValue = $qty * $price;
    
    fputcsv($output, [
        $row['product_code'],
        $row['name'],
        $row['category_name'] ?? 'N/A',
        $row['supplier_name'] ?? 'N/A',
        $row['cost_price'],
        $row['sale_price'],
        $row['wholesale_price'],
        $row['currency'],
        $row['quantity_on_hand'],
        $totalCost,
        $totalValue
    ]);
}

fclose($output);
exit;
