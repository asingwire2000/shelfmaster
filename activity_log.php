<?php
require __DIR__ . '/bootstrap.php';
require_staff();
$user = current_user();

// Get filter parameters
$startDate = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$endDate = $_GET['end_date'] ?? date('Y-m-d');
$actionFilter = $_GET['action'] ?? '';
$userFilter = $_GET['user'] ?? '';

// Build query
$sql = 'SELECT al.*, u.name 
        FROM audit_logs al
        LEFT JOIN users u ON al.user_id = u.id
        WHERE DATE(al.created_at) BETWEEN :start_date AND :end_date';

$params = [
    'start_date' => $startDate,
    'end_date' => $endDate
];

if ($actionFilter) {
    $sql .= ' AND al.action LIKE :action';
    $params['action'] = "%$actionFilter%";
}

if ($userFilter) {
    $sql .= ' AND u.name LIKE :user';
    $params['user'] = "%$userFilter%";
}

$sql .= ' ORDER BY al.created_at DESC LIMIT 500';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$activities = $stmt->fetchAll();

// Get unique actions for filter dropdown
$actionsStmt = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action');
$uniqueActions = $actionsStmt->fetchAll(PDO::FETCH_COLUMN);

include __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h2 class="fw-bold mb-0">Activity Log</h2>
            <p class="text-muted small">View and filter all system activities</p>
        </div>
        <div>
            <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2">
                <?php echo count($activities); ?> Activities
            </span>
        </div>
    </div>

    <!-- Filters -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-4">
            <form method="get" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Start Date</label>
                    <input type="date" 
                           name="start_date" 
                           class="form-control" 
                           value="<?php echo html_escape($startDate); ?>"
                           max="<?php echo date('Y-m-d'); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">End Date</label>
                    <input type="date" 
                           name="end_date" 
                           class="form-control" 
                           value="<?php echo html_escape($endDate); ?>"
                           max="<?php echo date('Y-m-d'); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">Action Type</label>
                    <select name="action" class="form-select">
                        <option value="">All Actions</option>
                        <?php foreach ($uniqueActions as $action): ?>
                            <option value="<?php echo html_escape($action); ?>" 
                                    <?php echo $actionFilter === $action ? 'selected' : ''; ?>>
                                <?php echo html_escape($action); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold small">User</label>
                    <input type="text" 
                           name="user" 
                           class="form-control" 
                           placeholder="Search by user name..."
                           value="<?php echo html_escape($userFilter); ?>">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-funnel me-1"></i> Apply Filters
                    </button>
                    <a href="activity_log.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-clockwise me-1"></i> Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Activity Table -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead style="background-color: #f8fafc; border-bottom: 2px solid #e2e8f0;">
                        <tr>
                            <th class="ps-4 py-3 text-muted fw-semibold">User</th>
                            <th class="py-3 text-muted fw-semibold">Action</th>
                            <th class="py-3 text-muted fw-semibold">Details</th>
                            <th class="py-3 text-muted fw-semibold">IP Address</th>
                            <th class="text-end pe-4 py-3 text-muted fw-semibold">Date & Time</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($activities)): ?>
                            <tr>
                                <td colspan="5" class="text-center py-5">
                                    <i class="bi bi-inbox fs-1 d-block mb-3 text-muted opacity-50"></i>
                                    <p class="text-muted mb-0">No activities found for the selected filters</p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($activities as $act): ?>
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td class="ps-4 py-3">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="avatar-circle bg-primary text-white d-flex align-items-center justify-content-center rounded-circle" 
                                                 style="width: 36px; height: 36px; font-size: 0.85rem; font-weight: 600;">
                                                <?php echo strtoupper(substr($act['name'] ?? 'U', 0, 1)); ?>
                                            </div>
                                            <div>
                                                <div class="fw-semibold text-dark"><?php echo html_escape($act['name'] ?? 'Unknown'); ?></div>
                                                <small class="text-muted"><?php echo html_escape($act['user_id'] ?? 'N/A'); ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3">
                                        <span class="badge bg-light text-dark border fw-normal text-uppercase" 
                                              style="font-size: 0.75rem; letter-spacing: 0.05em;">
                                            <?php echo html_escape($act['action']); ?>
                                        </span>
                                    </td>
                                    <td class="py-3">
                                        <span class="text-muted small"><?php echo html_escape($act['description']); ?></span>
                                    </td>
                                    <td class="py-3">
                                        <code class="text-muted small bg-light px-2 py-1 rounded">
                                            <?php echo html_escape($act['ip_address'] ?? 'N/A'); ?>
                                        </code>
                                    </td>
                                    <td class="text-end pe-4 py-3">
                                        <div class="text-dark small fw-medium">
                                            <?php echo date('M d, Y', strtotime($act['created_at'])); ?>
                                        </div>
                                        <div class="text-muted" style="font-size: 0.75rem;">
                                            <?php echo date('h:i A', strtotime($act['created_at'])); ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php if (count($activities) >= 500): ?>
            <div class="card-footer bg-light border-0 text-center py-3">
                <small class="text-muted">
                    <i class="bi bi-info-circle me-1"></i>
                    Showing first 500 results. Please refine your filters to see more specific data.
                </small>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
