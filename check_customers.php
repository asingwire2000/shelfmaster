<?php
require 'bootstrap.php';
$stmt = $pdo->query("SHOW TABLES LIKE 'customers'");
$exists = $stmt->fetch();
echo $exists ? "Table exists" : "Table does not exist";
