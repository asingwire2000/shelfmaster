<?php
require_once __DIR__ . '/bootstrap.php';

try {
    // Check if column exists
    $stmt = $pdo->query("SHOW COLUMNS FROM products LIKE 'expiry_date'");
    if (!$stmt->fetch()) {
        echo "Adding expiry_date column...\n";
        $pdo->exec("ALTER TABLE products ADD COLUMN expiry_date DATE DEFAULT NULL AFTER quantity_on_hand");
        echo "Column added successfully.\n";
    } else {
        echo "Column already exists.\n";
    }
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
