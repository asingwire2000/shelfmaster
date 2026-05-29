<?php
/**
 * Automatic Database Backup Script
 * Creates daily backups and maintains last 7 days of backups
 */

require __DIR__ . '/bootstrap.php';

// Backup directory
$backupDir = __DIR__ . '/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0755, true);
}

// Database credentials
$config = require __DIR__ . '/config/config.php';
$db = $config['db'];

// Backup filename with date
$date = date('Y-m-d');
$backupFile = $backupDir . '/shelfmaster_backup_' . $date . '.sql';

echo "[" . date('Y-m-d H:i:s') . "] Starting database backup...\n";

try {
    // Get all tables
    $tables = [];
    $result = $pdo->query("SHOW TABLES");
    while ($row = $result->fetch(PDO::FETCH_NUM)) {
        $tables[] = $row[0];
    }
    
    // Start building backup file content
    $backup = "-- ShelfMaster Database Backup\n";
    $backup .= "-- Date: " . date('Y-m-d H:i:s') . "\n";
    $backup .= "-- Database: " . $db['name'] . "\n\n";
    $backup .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
    
    // Loop through tables
    foreach ($tables as $table) {
        // Drop table statement
        $backup .= "-- Table: $table\n";
        $backup .= "DROP TABLE IF EXISTS `$table`;\n\n";
        

        
        // Insert data
        $rows = $pdo->query("SELECT * FROM `$table`");
        $rowCount = 0;
        
        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            if ($rowCount == 0) {
                $columnNames = array_keys($row);
                $backup .= "INSERT INTO `$table` (`" . implode('`, `', $columnNames) . "`) VALUES \n";
            }
            
            $values = array_map(function($value) use ($pdo) {
                return $value === null ? 'NULL' : $pdo->quote($value);
            }, array_values($row));
            
            $backup .= "(" . implode(', ', $values) . ")";
            $backup .= ($rowCount < $rows->rowCount() - 1) ? ",\n" : ";\n\n";
            $rowCount++;
        }
    }
    
    $backup .= "SET FOREIGN_KEY_CHECKS=1;\n";
    
    // Write to file
    file_put_contents($backupFile, $backup);
    
    $fileSize = filesize($backupFile);
    echo "[" . date('Y-m-d H:i:s') . "] Backup created successfully!\n";
    echo "  File: " . basename($backupFile) . "\n";
    echo "  Size: " . number_format($fileSize / 1024, 2) . " KB\n";
    echo "  Tables: " . count($tables) . "\n";
    
    // Clean up old backups (keep last 7 days)
    $files = glob($backupDir . '/shelfmaster_backup_*.sql');
    if (count($files) > 7) {
        sort($files);
        $filesToDelete = array_slice($files, 0, count($files) - 7);
        foreach ($filesToDelete as $oldFile) {
            if (unlink($oldFile)) {
                echo "[" . date('Y-m-d H:i:s') . "] Deleted old backup: " . basename($oldFile) . "\n";
            }
        }
    }
    
    echo "[" . date('Y-m-d H:i:s') . "] Backup process completed!\n";
    
} catch (Exception $e) {
    echo "[" . date('Y-m-d H:i:s') . "] ERROR: " . $e->getMessage() . "\n";
    exit(1);
}
