<?php
require __DIR__ . '/bootstrap.php';

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email = trim($_POST['email'] ?? '');
    
    if (!$email) {
        $error = 'Please enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email address format.';
    } else {
        // Check if user exists
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email');
        $stmt->execute(['email' => $email]);
        
        if ($stmt->fetch()) {
            // In a real app, we would generate a token, save it to DB, and email it.
            // For now, we'll simulate the success message.
            $message = 'We have sent password reset instructions to your email address.';
            // log_activity('Password Reset Request', "Reset requested for $email");
        } else {
            // User revealed that email does not exist (as requested)
            $error = 'We can\'t find a user with that email address.';
        }
    }
}

$config = require __DIR__ . '/config/config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | <?php echo html_escape($config['app_name']); ?></title>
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
            
            <h4 class="text-center fw-bold mb-1 text-dark">Forgot Password?</h4>
            <p class="text-center text-muted mb-4 small">Enter your email to receive reset instructions</p>

            <?php if ($message): ?>
                <div class="alert alert-success py-2 mb-4 text-center small rounded-3 border-0 bg-success bg-opacity-10 text-success">
                    <?php echo html_escape($message); ?>
                </div>
                
                <div class="d-grid gap-2">
                     <form method="post">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="email" value="<?php echo html_escape($_POST['email'] ?? ''); ?>">
                        <button type="submit" class="btn btn-outline-primary w-100 mb-2">
                            <i class="bi bi-arrow-repeat me-1"></i> Resend Link
                        </button>
                    </form>
                    <a href="login.php" class="btn btn-light w-100">Return to Login</a>
                </div>
            <?php else: ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger py-2 mb-4 text-center small rounded-3 border-0 bg-danger bg-opacity-10 text-danger">
                        <?php echo html_escape($error); ?>
                    </div>
                <?php endif; ?>

                <form method="post">
                    <?php echo csrf_field(); ?>
                    
                    <div class="form-floating mb-4">
                        <input type="email" class="form-control bg-light border-0" id="email" name="email" placeholder="name@example.com" value="<?php echo html_escape($_POST['email'] ?? ''); ?>" required autofocus>
                        <label for="email" class="text-muted">Email address</label>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fs-6 fw-bold shadow-sm mb-3">
                        Send Reset Link
                    </button>
                    
                    <div class="text-center">
                        <a href="login.php" class="text-decoration-none small text-muted">Back to Login</a>
                    </div>
                </form>
            <?php endif; ?>
        </div>
        
        <div class="mt-4 text-center text-muted small">
            &copy; <?php echo date('Y'); ?> ShelfMaster. All rights reserved.
        </div>
    </div>

</body>
</html>
