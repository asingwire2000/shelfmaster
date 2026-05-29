<?php
require __DIR__ . '/bootstrap.php';
require_login();

$user = current_user();

// Handle Add Expense
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    verify_csrf();
    
    $description = trim($_POST['description'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $amount = (float) ($_POST['amount'] ?? 0);
    $expense_date = $_POST['expense_date'] ?? date('Y-m-d');
    
    $errors = [];
    if (!$description) $errors[] = 'Description is required.';
    if (!$category) $errors[] = 'Category is required.';
    if ($amount <= 0) $errors[] = 'Amount must be greater than 0.';
    
    if (empty($errors)) {
        $stmt = $pdo->prepare("INSERT INTO expenses (description, category, amount, expense_date, created_by) VALUES (:desc, :cat, :amt, :date, :user)");
        $stmt->execute([
            'desc' => $description,
            'cat' => $category,
            'amt' => $amount,
            'date' => $expense_date,
            'user' => $user['id']
        ]);
        
        log_activity('Expense', "Added expense: $description (UGX $amount)");
        set_flash('success', 'Expense added successfully.');
        redirect('expenses.php');
    } else {
        set_flash('error', $errors[0]); // Simple first error
    }
}

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    verify_csrf();
    // Only admins can delete? Let's say yes for safety
    if (in_array($user['role'], ['super_admin', 'director', 'admin'])) {
        $id = (int) $_POST['id'];
        $pdo->prepare("DELETE FROM expenses WHERE id = ?")->execute([$id]);
        log_activity('Expense', "Deleted expense ID: $id");
        set_flash('success', 'Expense deleted.');
    } else {
        set_flash('error', 'Unauthorized action.');
    }
    redirect('expenses.php');
}

// Fetch Expenses
if (in_array($user['role'], ['super_admin', 'director', 'admin'])) {
    // Admins see all expenses
    $stmt = $pdo->query("SELECT e.*, u.name as user_name FROM expenses e JOIN users u ON e.created_by = u.id ORDER BY e.expense_date DESC, e.created_at DESC");
    $expenses = $stmt->fetchAll();
} else {
    // Regular users see only their own expenses
    $stmt = $pdo->prepare("SELECT e.*, u.name as user_name FROM expenses e JOIN users u ON e.created_by = u.id WHERE e.created_by = ? ORDER BY e.expense_date DESC, e.created_at DESC");
    $stmt->execute([$user['id']]);
    $expenses = $stmt->fetchAll();
}

include __DIR__ . '/includes/header.php';
?>

<div class="p-4 px-5">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h5 class="fw-bold text-dark mb-1">Expenses</h5>
            <p class="text-muted small mb-0">Track and manage business operational costs.</p>
        </div>
        <button class="btn btn-primary d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
            <i class="bi bi-plus-lg"></i>
            <span>Add Expense</span>
        </button>
    </div>

    <!-- Expenses Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="ps-4">Date</th>
                            <th>Description</th>
                            <th>Category</th>
                            <th>Amount</th>
                            <th>Recorded By</th>
                            <?php if (in_array($user['role'], ['super_admin', 'director', 'admin'])): ?>
                            <th class="text-end pe-4">Actions</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($expenses)): ?>
                            <tr><td colspan="6" class="text-center py-5 text-muted">No expenses recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($expenses as $expense): ?>
                                <tr>
                                    <td class="ps-4 text-nowrap"><?php echo date('M d, Y', strtotime($expense['expense_date'])); ?></td>
                                    <td class="fw-medium text-dark"><?php echo html_escape($expense['description']); ?></td>
                                    <td>
                                        <span class="badge bg-light text-dark border fw-normal"><?php echo html_escape($expense['category']); ?></span>
                                    </td>
                                    <td class="fw-bold">UGX <?php echo number_format($expense['amount']); ?></td>
                                    <td class="small text-muted"><?php echo html_escape($expense['user_name']); ?></td>
                                    <?php if (in_array($user['role'], ['super_admin', 'director', 'admin'])): ?>
                                    <td class="text-end pe-4">
                                        <form method="post" onsubmit="return confirm('Are you sure you want to delete this expense?');" class="d-inline">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo $expense['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-light text-danger"><i class="bi bi-trash"></i></button>
                                        </form>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add Expense Modal -->
<div class="modal fade" id="addExpenseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Record New Expense</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="addExpenseForm" method="post">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="add">
                    
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <input type="text" class="form-control" name="description" placeholder="e.g. Office Rent, Utility Bill" required>
                    </div>
                    
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Category</label>
                            <select class="form-select" name="category" required>
                                <option value="">Select...</option>
                                <option value="Operational">Operational</option>
                                <option value="Salaries">Salaries</option>
                                <option value="Utilities">Utilities</option>
                                <option value="Maintenance">Maintenance</option>
                                <option value="Marketing">Marketing</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Date</label>
                            <input type="date" class="form-control" name="expense_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Amount (UGX)</label>
                        <input type="number" class="form-control" name="amount" min="0" step="100" required>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save Expense</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php 
// Re-open modal if there are errors (basic implementation)
if (isset($errors) && !empty($errors)) {
    echo "<script>
        document.addEventListener('DOMContentLoaded', function() {
            var myModal = new bootstrap.Modal(document.getElementById('addExpenseModal'));
            myModal.show();
        });
    </script>";
}
?>

<?php include __DIR__ . '/includes/footer.php'; ?>
