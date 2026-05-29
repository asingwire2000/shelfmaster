<?php
/**
 * User Management Page
 * 
 * Admins use this page to manage system users and roles.
 * Features:
 * - List all users
 * - Add/Edit/Delete users (Super Admin only typically)
 * - View available roles
 * - Role-Based Access Control (RBAC) checks
 */
require_once __DIR__ . '/bootstrap.php';

// Enforce login check
if (!is_logged_in()) {
    redirect('index.php');
}

// Fetch users for Server-Side Rendering (SSR)
$users = $pdo->query("SELECT * FROM users ORDER BY created_at DESC")->fetchAll();

// Fetch all available roles for the dropdown
$roles = $pdo->query("SELECT * FROM roles ORDER BY level DESC")->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<style>
    .avatar-sm {
        width: 42px;
        height: 42px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 600;
        font-size: 1rem;
    }
</style>

<div class="container py-4">

    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold mb-0">User Management</h2>
            <small class="text-muted">Manage system users, roles & permissions.</small>
        </div>

        <?php if (is_super_admin()): ?>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-primary shadow-sm" onclick="openRoleModal()">
                <i class="bi bi-shield-check me-1"></i> View Roles
            </button>
            <button class="btn btn-primary shadow-sm" onclick="openUserModal()">
                <i class="bi bi-person-plus me-1"></i> Add User
            </button>
        </div>
        <?php endif; ?>
    </div>

    <!-- Users Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-4 py-3 fw-semibold text-uppercase small text-muted">User</th>
                            <th class="py-3 fw-semibold text-uppercase small text-muted">Email</th>
                            <th class="py-3 fw-semibold text-uppercase small text-muted">Contact</th>
                            <th class="py-3 fw-semibold text-uppercase small text-muted">Role</th>
                            <th class="py-3 fw-semibold text-uppercase small text-muted">Last Login</th>
                            <th class="text-end pe-4 py-3 fw-semibold text-uppercase small text-muted">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                            <tr><td colspan="6" class="text-center py-5 text-muted">No users found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($users as $u): ?>
                                <tr class="border-bottom">
                                    <td class="ps-4 py-3">
                                        <div class="d-flex align-items-center">
                                            <div class="avatar-sm bg-primary bg-opacity-10 text-primary me-3 rounded-circle d-flex align-items-center justify-content-center" style="min-width: 42px; font-weight: 600;">
                                                <?php echo strtoupper(substr($u['name'] ?? 'U', 0, 1)); ?>
                                            </div>
                                            <div>
                                                <div class="fw-semibold text-dark"><?php echo html_escape($u['name']); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3">
                                        <span class="text-muted"><?php echo html_escape($u['email']); ?></span>
                                    </td>
                                    <td class="py-3">
                                        <?php if ($u['contact']): ?>
                                            <span class="text-dark"><?php echo html_escape($u['contact']); ?></span>
                                        <?php else: ?>
                                            <span class="text-muted fst-italic">Not set</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3">
                                        <span class="fw-semibold text-dark">
                                            <?php echo html_escape(str_replace('_', ' ', ucwords($u['role'], '_'))); ?>
                                        </span>
                                    </td>
                                    <td class="py-3">
                                        <?php if ($u['last_login']): ?>
                                            <small class="text-muted">
                                                <i class="bi bi-clock me-1"></i>
                                                <?php echo date('M d, Y', strtotime($u['last_login'])); ?>
                                            </small>
                                        <?php else: ?>
                                            <small class="text-muted fst-italic">Never</small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end pe-4 py-3">
                                        <?php if (is_super_admin()): ?>
                                            <div class="btn-group" role="group">
                                                <button class="btn btn-sm btn-outline-primary" 
                                                    onclick='editUser(<?php echo json_encode([
                                                        "id" => $u["id"],
                                                        "name" => $u["name"],
                                                        "email" => $u["email"],
                                                        "contact" => $u["contact"] ?? "",
                                                        "role" => $u["role"]
                                                    ]); ?>)'>
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <button class="btn btn-sm btn-outline-danger" onclick="deleteUser(<?php echo $u['id']; ?>)">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </div>
                                        <?php else: ?>
                                            <span class="text-muted small">View Only</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<!-- Add / Edit User Modal -->
<div class="modal fade" id="userModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold" id="modalTitle">Add User</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="userForm">
                    <input type="hidden" id="user_id">

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Name</label>
                        <input type="text" class="form-control" id="name" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email</label>
                        <input type="email" class="form-control" id="email" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Contact</label>
                        <input type="text" class="form-control" id="contact" placeholder="e.g., 0700123456" pattern="[0-9]{10}" maxlength="10" title="Please enter exactly 10 digits">
                        <small class="text-muted">10 digits only</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Role</label>
                        <select id="role" class="form-select" required>
                            <?php foreach ($roles as $role): ?>
                                <option value="<?php echo html_escape($role['name']); ?>">
                                    <?php echo html_escape($role['display_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3" id="passwordGroup">
                        <label class="form-label fw-semibold">Password</label>
                        <input type="password" class="form-control" id="password">
                        <small class="text-muted">Leave blank to keep current password when editing</small>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary px-4">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Role Management Modal -->
<div class="modal fade" id="roleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Available Roles</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <!-- Existing Roles List -->
                <div class="alert alert-info">
                    <i class="bi bi-info-circle me-2"></i>
                    Select from these predefined roles when creating users.
                </div>
                
                <div class="list-group" id="rolesList">
                    <?php foreach ($roles as $r): ?>
                        <div class="list-group-item">
                            <div>
                                <strong><?php echo html_escape($r['display_name']); ?></strong>
                                <small class="text-muted d-block"><?php echo html_escape($r['description'] ?? 'No description'); ?></small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let userModal;

function getUserModal() {
    if (!userModal) {
        userModal = new bootstrap.Modal(document.getElementById("userModal"));
    }
    return userModal;
}

function openUserModal() {
    document.getElementById("modalTitle").innerText = "Add User";
    document.getElementById("userForm").reset();
    document.getElementById("user_id").value = "";
    document.getElementById("passwordGroup").style.display = "block";
    document.getElementById("password").required = true; // Required for new users
    getUserModal().show();
}

function editUser(user) {
    console.log("Edit user called with:", user);
    try {
        document.getElementById("modalTitle").innerText = "Edit User";
        document.getElementById("user_id").value = user.id;
        document.getElementById("name").value = user.name;
        document.getElementById("email").value = user.email;
        document.getElementById("contact").value = user.contact || "";
        document.getElementById("role").value = user.role;
        document.getElementById("password").value = ""; // Clear password field

        // Show password field but make it optional when editing
        document.getElementById("passwordGroup").style.display = "block";
        document.getElementById("password").required = false;

        getUserModal().show();
    } catch (error) {
        console.error("Error in editUser:", error);
        alert("Error opening edit modal: " + error.message);
    }
}

function deleteUser(id) {
    if (!confirm("Delete this user?")) return;

    fetch("api/users.php?id=" + id, { method: "DELETE" })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                window.location.reload();
            } else {
                alert(res.message || "Error deleting user");
            }
        });
}

document.getElementById("userForm").addEventListener("submit", e => {
    e.preventDefault();

    let id = document.getElementById("user_id").value;
    let payload = {
        name: document.getElementById("name").value,
        email: document.getElementById("email").value,
        contact: document.getElementById("contact").value,
        role: document.getElementById("role").value
    };

    // Only include password if it has a value
    let password = document.getElementById("password").value;
    if (password) {
        payload.password = password;
    }

    let url = "api/users.php" + (id ? `?id=${id}` : "");
    let method = id ? "PUT" : "POST";

    fetch(url, {
        method: method,
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify(payload)
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            getUserModal().hide();
            window.location.reload();
        } else {
            alert(res.message || "Error saving user");
        }
    });
});

// Role Management Functions
let roleModal;

function getRoleModal() {
    if (!roleModal) {
        roleModal = new bootstrap.Modal(document.getElementById("roleModal"));
    }
    return roleModal;
}

function openRoleModal() {
    getRoleModal().show();
}

// Contact field validation - only allow numbers and max 10 digits
document.getElementById("contact").addEventListener("input", function(e) {
    this.value = this.value.replace(/[^0-9]/g, '').slice(0, 10);
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
