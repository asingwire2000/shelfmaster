<?php
/**
 * Bootstrap File
 * 
 * This file initializes the application environment. It sets up error reporting,
 * loads configuration settings, establishes the database connection, and includes
 * essential helper functions. It is required at the top of every page.
 */
// Security headers - must be first
require_once __DIR__ . '/includes/security_headers.php';

$config = require __DIR__ . '/config/config.php';

// Include security helper functions
require_once __DIR__ . '/includes/security.php';

if (session_status() === PHP_SESSION_NONE) {
    session_name($config['session_name']);
    session_start();
}

// Session setup
if (session_status() === PHP_SESSION_NONE) {
    session_name($config['session_name']);
    session_start();
}

// NOTE: Session timeout logic is now handled in config/auth.php to ensure consistency.
// Previously, there was a 3-minute timeout here which conflicted with the 5-minute requirement.


$pdo = require __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/seed.php';
ensure_default_users($pdo);
ensure_sample_data($pdo);

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/flash.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/includes/inventory.php';

// Automatic Backup
require_once __DIR__ . '/includes/backup.php';
run_automatic_backup($pdo);
