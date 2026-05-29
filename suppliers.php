<?php
require __DIR__ . '/bootstrap.php';
require_admin();

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'create';

    if ($action === 'create') {
        $data = [
            'name' => trim($_POST['name'] ?? ''),
            'contact_name' => trim($_POST['contact_name'] ?? ''),
            'email' => trim($_POST['email'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'address' => trim($_POST['address'] ?? ''),
        ];

        $errors = validate_required(['name' => 'Name'], $data);

        if ($data['email'] && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email is invalid.';
        }

        if (!$errors) {
            $stmt = $pdo->prepare('INSERT INTO suppliers (name, contact_name, email, phone, address) VALUES (:name, :contact_name, :email, :phone, :address)');
            $stmt->execute([
                'name' => $data['name'],
                'contact_name' => $data['contact_name'] ?: null,
                'email' => $data['email'] ?: null,
                'phone' => $data['phone'] ?: null,
                'address' => $data['address'] ?: null,
            ]);
            set_flash('success', 'Supplier created successfully.');
            redirect('suppliers.php');
        }
    } elseif ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id) {
            $stmt = $pdo->prepare('DELETE FROM suppliers WHERE id = :id');
            $stmt->execute(['id' => $id]);
            set_flash('success', 'Supplier deleted.');
            redirect('suppliers.php');
        }
    } elseif ($action === 'update') {
        $id = (int) ($_POST['id'] ?? 0);
        $data = [
            'name' => trim($_POST['name'] ?? ''),
            'contact_name' => trim($_POST['contact_name'] ?? ''),
            'email' => trim($_POST['email'] ?? ''),
            'phone' => trim($_POST['phone'] ?? ''),
            'address' => trim($_POST['address'] ?? ''),
        ];

        $errors = validate_required(['name' => 'Name'], $data);

        if ($data['email'] && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email is invalid.';
        }

        if (!$errors && $id) {
            $stmt = $pdo->prepare('UPDATE suppliers SET name = :name, contact_name = :contact_name, email = :email, phone = :phone, address = :address WHERE id = :id');
            $stmt->execute([
                'name' => $data['name'],
                'contact_name' => $data['contact_name'] ?: null,
                'email' => $data['email'] ?: null,
                'phone' => $data['phone'] ?: null,
                'address' => $data['address'] ?: null,
                'id' => $id,
            ]);
            set_flash('success', 'Supplier updated successfully.');
            redirect('suppliers.php');
        }
    }
}

$suppliers = $pdo->query('SELECT * FROM suppliers ORDER BY created_at DESC')->fetchAll();
include __DIR__ . '/includes/header.php';
?>

<div class="row mb-4 align-items-center">
    <div class="col">
        <h1 class="h3 mb-0">Suppliers</h1>
        <p class="text-muted">Manage vendor information.</p>
    </div>
    <div class="col-auto">
        <button type="button" class="btn btn-primary" onclick="openAddModal()">
            <i class="bi bi-plus-lg me-1"></i> Add Supplier
        </button>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $error): ?>
                <li><?php echo html_escape($error); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">All Suppliers</div>
    <div class="table-responsive">
        <table class="table table-striped align-middle mb-0">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Contact</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$suppliers): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No suppliers yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($suppliers as $supplier): ?>
                        <tr>
                            <td><?php echo html_escape($supplier['name']); ?></td>
                            <td><?php echo html_escape($supplier['contact_name'] ?? '-'); ?></td>
                            <td><?php echo html_escape($supplier['email'] ?? '-'); ?></td>
                            <td><?php echo html_escape($supplier['phone'] ?? '-'); ?></td>
                            <td class="text-end">
                                <button class="btn btn-sm btn-outline-primary me-1" 
                                    data-id="<?php echo $supplier['id']; ?>"
                                    data-name="<?php echo html_escape($supplier['name']); ?>"
                                    data-contact="<?php echo html_escape($supplier['contact_name'] ?? ''); ?>"
                                    data-email="<?php echo html_escape($supplier['email'] ?? ''); ?>"
                                    data-phone="<?php echo html_escape($supplier['phone'] ?? ''); ?>"
                                    data-address="<?php echo html_escape($supplier['address'] ?? ''); ?>"
                                    onclick="editSupplier(this)">
                                    Edit
                                </button>
                                <form method="post" class="d-inline" onsubmit="return confirm('Delete this supplier?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo $supplier['id']; ?>">
                                    <button class="btn btn-sm btn-outline-danger">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add/Edit Supplier Modal -->
<div class="modal fade" id="supplierModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Add New Supplier</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form method="post" id="supplierForm">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" id="formAction" value="create">
                    <input type="hidden" name="id" id="supplierId">
                    
                    <div class="mb-3">
                        <label class="form-label">Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="name" id="name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Contact Person</label>
                        <input type="text" class="form-control" name="contact_name" id="contact_name">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" name="email" id="email">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone</label>
                        <input type="text" class="form-control" name="phone" id="phone">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Address</label>
                        <textarea class="form-control" rows="3" name="address" id="address"></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" form="supplierForm" class="btn btn-primary" id="saveButton">Save Supplier</button>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

<script>
    var supplierModal;
    document.addEventListener('DOMContentLoaded', function() {
        supplierModal = new bootstrap.Modal(document.getElementById('supplierModal'));
        
        <?php if ($errors): ?>
            supplierModal.show();
        <?php endif; ?>
    });

    function openAddModal() {
        document.getElementById('supplierForm').reset();
        document.getElementById('formAction').value = 'create';
        document.getElementById('supplierId').value = '';
        document.getElementById('modalTitle').textContent = 'Add New Supplier';
        document.getElementById('saveButton').textContent = 'Save Supplier';
        supplierModal.show();
    }

    function editSupplier(btn) {
        var data = btn.dataset;
        document.getElementById('formAction').value = 'update';
        document.getElementById('supplierId').value = data.id;
        document.getElementById('name').value = data.name;
        document.getElementById('contact_name').value = data.contact;
        document.getElementById('email').value = data.email;
        document.getElementById('phone').value = data.phone;
        document.getElementById('address').value = data.address;
        
        document.getElementById('modalTitle').textContent = 'Edit Supplier';
        document.getElementById('saveButton').textContent = 'Update Supplier';
        
        supplierModal.show();
    }
</script>
