<?php
require __DIR__ . '/bootstrap.php';
$stmt = $pdo->query("DESCRIBE products");
print_r($stmt->fetchAll(PDO::FETCH_ASSOC));

$stmt2 = $pdo->query("DESCRIBE users");
print_r($stmt2->fetchAll(PDO::FETCH_ASSOC));
