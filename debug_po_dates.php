<?php
require __DIR__ . '/bootstrap.php';
$pos = $pdo->query("SELECT id, created_at, status FROM purchase_orders ORDER BY created_at DESC")->fetchAll();
echo "Total POs: " . count($pos) . "\n";
foreach ($pos as $po) {
    echo "ID: {$po['id']} - Created: {$po['created_at']} - Status: {$po['status']}\n";
}
