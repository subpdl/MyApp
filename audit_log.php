<?php
include 'includes/header.php';
require_once 'includes/AuditLogRepository.php';

// --- Security Check ---
if ($_SESSION['role'] !== 'admin') {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$auditRepo = new AuditLogRepository($conn);

// --- Filtering and Pagination ---
$limit = $APP_SETTINGS['pagination_limit'] ?? 25; // Records per page
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;

$filters = [
    'user' => $_GET['user'] ?? '',
    'action' => $_GET['action'] ?? '',
    'start_date' => $_GET['start_date'] ?? '',
    'end_date' => $_GET['end_date'] ?? ''
];

// Fetch log data
$log_data = $auditRepo->findAllPaginated($filters, $page, $limit);
$logs_result = $log_data['logs'];
$total_pages = $log_data['total_pages'];

// Fetch distinct actions for the filter dropdown
$actions_result = $conn->query("SELECT DISTINCT action FROM audit_log ORDER BY action ASC");

?>

<div class="card">
    <h2>Settings & Administration</h2>
    <?php include 'includes/settings_nav.php'; ?>
</div>

<div class="card">
    <h2>Audit Log</h2>
    <form action="audit_log.php" method="get" class="form-grid" style="grid-template-columns: repeat(4, 1fr) auto; align-items: end; gap: 15px;">
        <div class="form-group"><label for="user">Username</label><input type="text" name="user" id="user" value="<?php echo htmlspecialchars($filters['user']); ?>"></div>
        <div class="form-group"><label for="action">Action</label>
            <select name="action" id="action">
                <option value="">All Actions</option>
                <?php while($action = $actions_result->fetch_assoc()): ?>
                    <option value="<?php echo htmlspecialchars($action['action']); ?>" <?php echo ($filters['action'] == $action['action']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($action['action']); ?></option>
                <?php endwhile; ?>
            </select>
        </div>
        <div class="form-group">
            <label for="start_date_bs">Start Date</label>
            <input type="hidden" name="start_date" id="start_date_ad" value="<?php echo htmlspecialchars($filters['start_date']); ?>"><input type="text" id="start_date_bs" class="nepali-datepicker-input" data-hidden-input="start_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
        </div>
        <div class="form-group">
            <label for="end_date_bs">End Date</label>
            <input type="hidden" name="end_date" id="end_date_ad" value="<?php echo htmlspecialchars($filters['end_date']); ?>"><input type="text" id="end_date_bs" class="nepali-datepicker-input" data-hidden-input="end_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
        </div>
        <div class="form-actions" style="margin-top: 0;"><button type="submit" class="btn">Filter</button><a href="audit_log.php" class="btn btn-secondary">Clear</a></div>
    </form>
</div>

<div class="card">
    <table class="styled-table">
        <thead>
            <tr>
                <th>Timestamp</th>
                <th>User</th>
                <th>Action</th>
                <th>Details</th>
                <th>IP Address</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($logs_result as $log): ?>
            <tr>
                <td><?php echo date("Y-m-d H:i:s", strtotime($log['timestamp'])); ?></td>
                <td><?php echo htmlspecialchars($log['username'] ?? 'System'); ?></td>
                <td><?php echo htmlspecialchars($log['action']); ?></td>
                <td><?php echo htmlspecialchars($log['details']); ?></td>
                <td><?php echo htmlspecialchars($log['ip_address']); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div id="product-pagination">
        <?php for ($i = 1; $i <= $total_pages; $i++):
            $query_params = http_build_query(array_merge($filters, ['page' => $i])); ?>
            <a href="?<?php echo $query_params; ?>" class="pagination-link <?php echo $i == $page ? 'active' : ''; ?>"><?php echo $i; ?></a>
        <?php endfor; ?>
    </div>
</div>

<?php
$conn->close();
include 'includes/footer.php';
?>