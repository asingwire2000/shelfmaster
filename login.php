<?php
require __DIR__ . '/bootstrap.php';

if (is_logged_in()) {
    redirect('index.php');
}

// Check for timeout parameter
$timeout_message = '';
if (isset($_GET['timeout']) && $_GET['timeout'] == '1') {
    $timeout_message = 'Your session has expired due to inactivity. Please log in again.';
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Verify user credentials against the database
    // We check if the email exists and if the password matches the hash
    if ($email === '' || $password === '') {
        $errors[] = 'Email and password are required.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();
        
        if (!$user) {
             // Security best practice: Don't reveal if user exists vs wrong password, though here we are explicit.
            $errors[] = 'User not found.';
        } elseif (!password_verify($password, $user['password_hash'])) {
            $errors[] = 'Invalid credentials.';
        } else {
            // Login Successful
            
            // Update last_login timestamp in database
            $updateStmt = $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = :id');
            $updateStmt->execute(['id' => $user['id']]);
            
            // Populate Session
            $_SESSION['user'] = [
                'id' => $user['id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role'],
            ];
            
            // Initialize 'last_activity' for auto-logout logic (5-minute timer)
            $_SESSION['last_activity'] = time(); 
            
            // Log successful login activity
            log_activity('Login', 'User logged in');
            
            redirect('index.php');
        }
    }
}

$config = require __DIR__ . '/config/config.php';
$tokenField = csrf_field();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | <?php echo html_escape($config['app_name']); ?></title>
    <link rel="icon" href="logos/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/styles.css">
</head>
<body class="bg-light">

    <div class="container d-flex flex-column align-items-center justify-content-center min-vh-100">
        <div class="card border-0 shadow-lg p-4 p-md-5" style="max-width: 450px; width: 100%; border-radius: 1rem;">
            <div class="text-center mb-4">
                <img src="logos/shelfmaster%20logo.svg" alt="ShelfMaster" style="height: 50px; width: auto; object-fit: contain;">
            </div>
            
            <h4 class="text-center fw-bold mb-1 text-dark">Welcome Back</h4>
            <p class="text-center text-muted mb-4 small">Sign in to your account to manage inventory</p>

            <?php if ($timeout_message): ?>
                <div class="alert alert-warning py-2 mb-4 text-center small rounded-3 border-0 bg-warning bg-opacity-10 text-warning">
                    <i class="bi bi-clock-history me-1"></i>
                    <?php echo html_escape($timeout_message); ?>
                </div>
            <?php endif; ?>

            <?php if ($errors): ?>
                <div class="alert alert-danger py-2 mb-4 text-center small rounded-3 border-0 bg-danger bg-opacity-10 text-danger">
                    <?php echo html_escape($errors[0]); ?>
                </div>
            <?php endif; ?>

            <form method="post" novalidate>
                <?php echo $tokenField; ?>
                
                <div class="form-floating mb-3">
                    <input type="email" class="form-control bg-light border-0" id="email" name="email" placeholder="name@example.com" required autofocus>
                    <label for="email" class="text-muted">Email address</label>
                </div>
                
                <div class="form-floating mb-4 position-relative">
                    <input type="password" class="form-control bg-light border-0" id="password" name="password" placeholder="Password" required>
                    <label for="password" class="text-muted">Password</label>
                    <button type="button" class="btn btn-link text-muted position-absolute top-50 end-0 translate-middle-y me-2 text-decoration-none" id="togglePassword" style="z-index: 10;">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" value="" id="remember">
                        <label class="form-check-label small text-muted" for="remember">
                            Remember me
                        </label>
                    </div>
                    <a href="forgot_password.php" class="text-decoration-none small text-primary fw-medium">Forgot password?</a>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 fs-6 fw-bold shadow-sm mb-3">
                    Sign In
                </button>
            </form>
        </div>
        
        <div class="mt-4 text-center text-muted small">
            &copy; <?php echo date('Y'); ?> ShelfMaster. All rights reserved.
        </div>
    </div>

    <script>
        const togglePassword = document.getElementById('togglePassword');
        const passwordInput = document.getElementById('password');
        
        togglePassword.addEventListener('click', function () {
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            
            // Toggle the eye icon
            const icon = this.querySelector('i');
            icon.classList.toggle('bi-eye');
            icon.classList.toggle('bi-eye-slash');
        });
    </script>

</body>
</html>
