<?php
require __DIR__ . '/bootstrap.php';
$stmt = $pdo->query("SHOW COLUMNS FROM products LIKE 'reorder_level'");
print_r($stmt->fetch(PDO::FETCH_ASSOC));
