<?php
require __DIR__ . '/bootstrap.php';
echo "Checking 'sales' table columns:\n";
$stmt = $pdo->query("DESCRIBE sales");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));
