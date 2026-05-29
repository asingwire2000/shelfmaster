<?php
require __DIR__ . '/bootstrap.php';

try {
    echo "Checking 'products' table columns:\n";
    $stmt = $pdo->query("DESCRIBE products");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    print_r($columns);



} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
