<?php
require __DIR__ . '/bootstrap.php';

try {
    echo "Adding missing columns to 'users' table...\n";
    
    $pdo->exec("ALTER TABLE users ADD COLUMN access_key VARCHAR(50) NULL AFTER role");
    echo "Added 'access_key'.\n";
    
    $pdo->exec("ALTER TABLE users ADD COLUMN api_key VARCHAR(255) NULL AFTER access_key");
    echo "Added 'api_key'.\n";
    
    $pdo->exec("ALTER TABLE users ADD COLUMN last_login DATETIME NULL AFTER api_key");
    echo "Added 'last_login'.\n";

    echo "Migration complete.\n";

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
