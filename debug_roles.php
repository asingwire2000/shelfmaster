<?php
require __DIR__ . '/bootstrap.php';
$roles = $pdo->query('SELECT DISTINCT role FROM users')->fetchAll(PDO::FETCH_COLUMN);
echo "Roles in DB: " . implode(', ', $roles) . "\n";
$user = current_user();
echo "Current User Role: " . $user['role'] . "\n";
