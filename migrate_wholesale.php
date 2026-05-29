<?php
require __DIR__ . '/bootstrap.php';

try {
    echo "Starting database migration...\n";

    // 1. Add wholesale_price to products
    try {
        $check = $pdo->query("SHOW COLUMNS FROM products LIKE 'wholesale_price'")->fetch();
        if (!$check) {
            $pdo->exec("ALTER TABLE products ADD COLUMN wholesale_price DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER sale_price");
            echo "Added 'wholesale_price' to products.\n";
        } else {
            echo "'wholesale_price' already exists in products.\n";
        }
    } catch (PDOException $e) {
        echo "Error altering products: " . $e->getMessage() . "\n";
    }

    // 2. Add sale_type to sales
    try {
        $check = $pdo->query("SHOW COLUMNS FROM sales LIKE 'sale_type'")->fetch();
        if (!$check) {
            $pdo->exec("ALTER TABLE sales ADD COLUMN sale_type ENUM('retail', 'wholesale') NOT NULL DEFAULT 'retail' AFTER sale_number");
            echo "Added 'sale_type' to sales.\n";
        } else {
            echo "'sale_type' already exists in sales.\n";
        }
    } catch (PDOException $e) {
        echo "Error altering sales: " . $e->getMessage() . "\n";
    }

    echo "Migration completed.\n";

} catch (Throwable $e) {
    echo "Fatal Error: " . $e->getMessage() . "\n";
}
