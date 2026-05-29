<?php
require __DIR__ . '/bootstrap.php';
require_staff();
$user = current_user();

$errors = [];
$success = '';

// Handle form submission for updating user profile
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    verify_csrf();
    
    if ($_POST['action'] === 'update_profile') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $contact = trim($_POST['contact'] ?? '');
        
        if (!$name) {
            $errors[] = 'Name is required.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Valid email is required.';
        }
        if ($contact && !preg_match('/^[0-9]{10}$/', $contact)) {
            $errors[] = 'Contact must be 10 digits.';
        }
        
        // Handle profile image upload
        $profileImage = $user['profile_image'] ?? null;
        if (isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === UPLOAD_ERR_OK) {
            $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
            $fileType = $_FILES['profile_image']['type'];
            $fileSize = $_FILES['profile_image']['size'];
            
            if (!in_array($fileType, $allowedTypes)) {
                $errors[] = 'Only JPG, PNG, and GIF images are allowed.';
            } elseif ($fileSize > 2 * 1024 * 1024) { // 2MB limit
                $errors[] = 'Image size must be less than 2MB.';
            } else {
                $extension = pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION);
                $filename = 'profile_' . $user['id'] . '_' . time() . '.' . $extension;
                $uploadPath = __DIR__ . '/uploads/profiles/' . $filename;
                
                if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $uploadPath)) {
                    // Delete old profile image if exists
                    if ($profileImage && file_exists(__DIR__ . '/' . $profileImage)) {
                        unlink(__DIR__ . '/' . $profileImage);
                    }
                    $profileImage = 'uploads/profiles/' . $filename;
                } else {
                    $errors[] = 'Failed to upload image.';
                }
            }
        }
        
        if (!$errors) {
            try {
                $stmt = $pdo->prepare('UPDATE users SET name = :name, email = :email, contact = :contact, profile_image = :profile_image WHERE id = :id');
                $stmt->execute([
                    'name' => $name,
                    'email' => $email,
                    'contact' => $contact ?: null,
                    'profile_image' => $profileImage,
                    'id' => $user['id']
                ]);
                
                // Update session
                $_SESSION['user']['name'] = $name;
                $_SESSION['user']['email'] = $email;
                $_SESSION['user']['contact'] = $contact;
                $_SESSION['user']['profile_image'] = $profileImage;
                $user = $_SESSION['user'];
                
                $success = 'Profile updated successfully.';
            } catch (Throwable $e) {
                $errors[] = 'Failed to update profile: ' . $e->getMessage();
            }
        }
    } elseif ($_POST['action'] === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        if (!$currentPassword || !$newPassword || !$confirmPassword) {
            $errors[] = 'All password fields are required.';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'New passwords do not match.';
        } elseif (strlen($newPassword) < 8) {
            $errors[] = 'New password must be at least 8 characters.';
        } else {
            // Verify current password
            $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = :id');
            $stmt->execute(['id' => $user['id']]);
            $userData = $stmt->fetch();
            
            if (!password_verify($currentPassword, $userData['password_hash'])) {
                $errors[] = 'Current password is incorrect.';
            } else {
                try {
                    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
                    $stmt->execute([
                        'password_hash' => $newHash,
                        'id' => $user['id']
                    ]);
                    
                    $success = 'Password changed successfully.';
                } catch (Throwable $e) {
                    $errors[] = 'Failed to change password: ' . $e->getMessage();
                }
            }
        }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h3 mb-0">Settings</h1>
        <p class="text-muted">Manage your account and system preferences.</p>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $error): ?>
                <li><?php echo html_escape($error); ?></li>
            <?php endforeach; ?>
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($success): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <?php echo html_escape($success); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Profile Settings -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-person-circle me-2"></i>Profile Settings</h5>
            </div>
            <div class="card-body">
                <form method="post" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="update_profile">
                    
                    <!-- Profile Image -->
                    <div class="mb-4 text-center">
                        <div class="position-relative d-inline-block">
                            <img id="profileImagePreview" 
                                 src="<?php echo $user['profile_image'] ?? 'https://ui-avatars.com/api/?name=' . urlencode($user['name']) . '&size=128&background=3b82f6&color=fff'; ?>" 
                                 alt="Profile" 
                                 class="rounded-circle border border-3 border-light shadow" 
                                 style="width: 128px; height: 128px; object-fit: cover;">
                            <label for="profileImageInput" class="position-absolute bottom-0 end-0 btn btn-primary btn-sm rounded-circle p-2" style="cursor: pointer;">
                                <i class="bi bi-camera"></i>
                            </label>
                            <input type="file" id="profileImageInput" name="profile_image" accept="image/*" class="d-none" onchange="previewImage(this)">
                        </div>
                        <p class="text-muted small mt-2 mb-0">Click camera icon to upload new image</p>
                        <p class="text-muted small">Max 2MB (JPG, PNG, GIF)</p>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" class="form-control" name="name" value="<?php echo html_escape($user['name']); ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Email Address</label>
                        <input type="email" class="form-control" name="email" value="<?php echo html_escape($user['email']); ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Contact Number</label>
                        <input type="tel" class="form-control" name="contact" value="<?php echo html_escape($user['contact'] ?? ''); ?>" placeholder="0700000000" pattern="[0-9]{10}" maxlength="10">
                        <small class="text-muted">10 digits (optional)</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <input type="text" class="form-control" value="<?php echo ucfirst(str_replace('_', ' ', $user['role'])); ?>" disabled>
                        <small class="text-muted">Contact your administrator to change your role.</small>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-circle me-1"></i> Update Profile
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Change Password -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-shield-lock me-2"></i>Change Password</h5>
            </div>
            <div class="card-body">
                <form method="post">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="change_password">
                    
                    <div class="mb-3">
                        <label class="form-label">Current Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="currentPassword" name="current_password" required>
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordField('currentPassword', this)">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">New Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="newPassword" name="new_password" required>
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordField('newPassword', this)">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <small class="text-muted">Minimum 8 characters</small>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Confirm New Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="confirmPassword" name="confirm_password" required>
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePasswordField('confirmPassword', this)">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-key me-1"></i> Change Password
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- API Access -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-key-fill me-2"></i>API Access</h5>
            </div>
            <div class="card-body">
                <p class="text-muted">Use your API key to integrate with external systems.</p>
                
                <div class="mb-3">
                    <label class="form-label">Access Key</label>
                    <div class="input-group">
                        <input type="text" class="form-control font-monospace" value="<?php echo html_escape($user['access_key'] ?? 'Not generated'); ?>" readonly>
                        <button class="btn btn-outline-secondary" type="button" onclick="copyToClipboard(this, '<?php echo html_escape($user['access_key'] ?? ''); ?>')">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">API Key</label>
                    <div class="input-group">
                        <input type="password" class="form-control font-monospace" id="apiKey" value="<?php echo html_escape($user['api_key'] ?? 'Not generated'); ?>" readonly>
                        <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('apiKey')">
                            <i class="bi bi-eye"></i>
                        </button>
                        <button class="btn btn-outline-secondary" type="button" onclick="copyToClipboard(this, '<?php echo html_escape($user['api_key'] ?? ''); ?>')">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>
                
                <div class="alert alert-warning mb-0">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    <strong>Keep your API key secure!</strong> Do not share it publicly.
                </div>
            </div>
        </div>
    </div>

    <!-- System Information -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i>System Information</h5>
            </div>
            <div class="card-body">
                <table class="table table-sm mb-0">
                    <tbody>
                        <tr>
                            <td class="text-muted">Application</td>
                            <td class="fw-bold">ShelfMaster</td>
                        </tr>
                        <tr>
                            <td class="text-muted">Version</td>
                            <td>1.0.0</td>
                        </tr>
                        <tr>
                            <td class="text-muted">User ID</td>
                            <td><?php echo html_escape($user['id']); ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Last Login</td>
                            <td><?php echo ($user['last_login'] ?? null) ? html_escape($user['last_login']) : 'N/A'; ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Account Created</td>
                            <td><?php echo html_escape($user['created_at'] ?? 'N/A'); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card border-0 shadow-sm border-danger border-2 mt-3">
            <div class="card-header bg-danger bg-opacity-10">
                <h5 class="mb-0 text-danger"><i class="bi bi-exclamation-octagon me-2"></i>Danger Zone</h5>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3">Need help or want to report an issue?</p>
                <a href="support.php" class="btn btn-outline-primary">
                    <i class="bi bi-headset me-1"></i> Contact Support
                </a>
            </div>
        </div>
    </div>
</div>

<script>
function previewImage(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('profileImagePreview').src = e.target.result;
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function togglePassword(inputId) {
    const input = document.getElementById(inputId);
    const icon = event.target.closest('button').querySelector('i');
    
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'bi bi-eye-slash';
    } else {
        input.type = 'password';
        icon.className = 'bi bi-eye';
    }
}

function togglePasswordField(inputId, button) {
    const input = document.getElementById(inputId);
    const icon = button.querySelector('i');
    
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'bi bi-eye-slash';
    } else {
        input.type = 'password';
        icon.className = 'bi bi-eye';
    }
}

function copyToClipboard(button, text) {
    navigator.clipboard.writeText(text).then(() => {
        const originalHtml = button.innerHTML;
        button.innerHTML = '<i class="bi bi-check"></i>';
        button.classList.add('btn-success');
        button.classList.remove('btn-outline-secondary');
        
        setTimeout(() => {
            button.innerHTML = originalHtml;
            button.classList.remove('btn-success');
            button.classList.add('btn-outline-secondary');
        }, 2000);
    });
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
