<?php
include 'includes/header.php';
require_once 'includes/ExpenseRepository.php';

// --- Security Check ---
if (!has_permission('manage_expenses')) { // We'll add this permission
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$expenseRepo = new ExpenseRepository($conn);
$converter = new DateConverter();
$toast_message = null;

// Check for a toast message from a redirect (e.g., after an update)
if (isset($_SESSION['toast_message'])) {
    $toast_message = $_SESSION['toast_message'];
    unset($_SESSION['toast_message']);
}

// Handle form submission for adding a new expense
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_expense'])) {
    $date = $_POST['expense_date'];
    $category = $_POST['category'];
    $amount = (float)$_POST['amount'];
    $description = $_POST['description'] ?? null;
    $user_id = $_SESSION['user_id'];

    try {
        if ($expenseRepo->create($date, $category, $amount, $description, $user_id)) {
            log_action('Expense Added', "Category: {$category}, Amount: {$amount}");
            $toast_message = ['message' => 'Expense added successfully!'];
        }
    } catch (Exception $e) {
        $toast_message = ['message' => 'Error adding expense: ' . $e->getMessage(), 'error' => true];
    }
}

// Handle deletion
if (isset($_GET['delete'])) {
    $id_to_delete = (int)$_GET['delete'];
    try {
        if ($expenseRepo->delete($id_to_delete)) {
            log_action('Expense Deleted', "Expense ID: {$id_to_delete} was deleted.");
            $toast_message = ['message' => 'Expense deleted successfully!'];
        }
    } catch (Exception $e) {
        $toast_message = ['message' => 'Error deleting expense: ' . $e->getMessage(), 'error' => true];
    }
}

// --- Filtering and Pagination ---
$limit = $APP_SETTINGS['pagination_limit'] ?? 15;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;

$filters = [
    'start_date' => $_GET['start_date'] ?? '',
    'end_date' => $_GET['end_date'] ?? '',
    'category' => $_GET['category'] ?? '',
    'status' => 'approved' // Default to show only approved expenses
];

$expense_categories = $expenseRepo->getExpenseCategories();
$result = $expenseRepo->findAllPaginated($filters, $page, $limit);
$expenses = $result['expenses'];
$total_pages = $result['total_pages'];

?>

<div class="card">
    <h2>Add New Expense</h2>
    <form action="expenses.php" method="post">
        <div class="form-grid" style="grid-template-columns: 1fr 1fr 1fr 2fr;">
            <div class="form-group">
                <label for="expense_date">Date</label>
                <input type="hidden" name="expense_date" id="expense_date_ad" value="<?php echo date('Y-m-d'); ?>">
                <input type="text" id="expense_date_bs" class="nepali-datepicker-input" data-hidden-input="expense_date_ad" placeholder="YYYY-MM-DD" autocomplete="off" required>
            </div>
            <div class="form-group">
                <label for="category">Category</label>
                <select id="category" name="category" required>
                    <option value="">-- Select Category --</option>
                    <?php foreach ($expense_categories as $cat): ?>
                        <option value="<?php echo $cat; ?>"><?php echo $cat; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="amount">Amount (Rs.)</label>
                <input type="number" id="amount" name="amount" step="0.01" min="0" required>
            </div>
            <div class="form-group">
                <label for="description">Description (Optional)</label>
                <input type="text" id="description" name="description" placeholder="e.g., Office rent for June">
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" name="add_expense" class="btn">Add Expense</button>
        </div>
    </form>
</div>

<div class="card">
    <h2>All Expenses</h2>
    <form action="expenses.php" method="get" class="form-grid" style="grid-template-columns: 1fr 1fr 1fr auto; align-items: end; gap: 15px;">
        <div class="form-group">
            <label for="start_date">Start Date</label>
            <input type="hidden" name="start_date" id="start_date_ad" value="<?php echo htmlspecialchars($filters['start_date']); ?>"><input type="text" id="start_date_bs" class="nepali-datepicker-input" data-hidden-input="start_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
        </div>
        <div class="form-group">
            <label for="end_date">End Date</label>
            <input type="hidden" name="end_date" id="end_date_ad" value="<?php echo htmlspecialchars($filters['end_date']); ?>"><input type="text" id="end_date_bs" class="nepali-datepicker-input" data-hidden-input="end_date_ad" placeholder="YYYY-MM-DD" autocomplete="off">
        </div>
        <div class="form-group">
            <label for="filter_category">Category</label>
            <select id="filter_category" name="category">
                <option value="">All</option>
                <?php foreach ($expense_categories as $cat): ?>
                    <option value="<?php echo $cat; ?>" <?php echo ($filters['category'] == $cat) ? 'selected' : ''; ?>><?php echo $cat; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-actions" style="margin-top: 0;">
            <button type="submit" class="btn">Filter</button>
            <a href="expenses.php" class="btn btn-secondary">Clear</a>
        </div>
    </form>

    <table class="styled-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Category</th>
                <th>Description</th>
                <th>Recorded By</th>
                <th style="text-align: right;">Amount</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (count($expenses) > 0): ?>
                <?php foreach ($expenses as $expense): ?>
                    <tr>
                        <td>
                            <?php 
                                echo date("Y-m-d", strtotime($expense['expense_date'])); 
                                $entry_timestamp = strtotime($expense['expense_date']);
                                $nepali_date_str = $converter->getFormattedBsDate(date('Y', $entry_timestamp), date('m', $entry_timestamp), date('d', $entry_timestamp));
                            ?>
                            <br>
                            <small style="color: #555;">(<?php echo $nepali_date_str; ?>)</small>
                        </td>
                        <td><?php echo htmlspecialchars($expense['category']); ?></td>
                        <td><?php echo htmlspecialchars($expense['description']); ?></td>
                        <td><?php echo htmlspecialchars($expense['user_name']); ?></td>
                        <td style="text-align: right;">Rs. <?php echo format_nepali_currency($expense['amount']); ?></td>
                        <td class="action-links">
                            <a href="edit_expense.php?id=<?php echo $expense['id']; ?>" class="btn btn-small">Edit</a>
                            <button class="btn btn-small btn-danger delete-expense-btn" data-id="<?php echo $expense['id']; ?>">Delete</button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="6" style="text-align: center;">No expenses found for the selected criteria.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
    <!-- Pagination would go here if needed -->
</div>

<!-- Deletion Modal -->
<div class="modal-overlay" id="delete-expense-modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="delete-expense-modal-title">Request Expense Deletion</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <form id="delete-expense-form">
            <input type="hidden" id="delete-expense-id" name="expense_id">
            <div class="modal-body">
                <p>Please provide a reason for deleting this expense. This will be sent for admin approval.</p>
                <div class="form-group">
                    <label for="delete_remarks">Reason for Deletion <span style="color:red;">*</span></label>
                    <textarea id="delete_remarks" name="remarks" rows="3" required placeholder="e.g., Duplicate entry, incorrect record, etc."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary close-modal-btn">Cancel</button>
                <button type="submit" class="btn btn-danger">Request Deletion</button>
            </div>
        </form>
    </div>
</div>

<?php
$conn->close();
include 'includes/footer.php';

if ($toast_message) {
    $is_error = isset($toast_message['error']) && $toast_message['error'];
    echo "<script>showToast('" . addslashes($toast_message['message']) . "', " . ($is_error ? 'true' : 'false') . ");</script>";
}

// We need to initialize the new datepicker and set its initial BS value
$today_ad = date('Y-m-d');
echo "<script>
document.addEventListener('DOMContentLoaded', function() {
    // Initialize the new date picker for adding an expense
    var expenseDatePicker = document.getElementById('expense_date_bs');
    if (expenseDatePicker) {
        // Convert today's AD date to BS to display it
        var today_bs = NepaliFunctions.AD2BS({ year: " . date('Y') . ", month: " . date('n') . ", day: " . date('j') . " });
        expenseDatePicker.value = NepaliFunctions.ConvertToDateFormat(today_bs, 'YYYY-MM-DD');
    }
});
</script>";

?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const deleteModal = document.getElementById('delete-expense-modal');
    const deleteForm = document.getElementById('delete-expense-form');

    document.querySelectorAll('.delete-expense-btn').forEach(button => {
        button.addEventListener('click', function() {
            const expenseId = this.dataset.id;
            document.getElementById('delete-expense-modal-title').textContent = `Request Deletion for Expense #${expenseId}`;
            document.getElementById('delete-expense-id').value = expenseId;
            deleteForm.reset();
            deleteModal.classList.add('active');
        });
    });

    deleteForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(deleteForm);
        const data = Object.fromEntries(formData.entries());

        fetch('ajax_request_expense_change.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...data, type: 'delete' })
        })
        .then(response => response.json())
        .then(result => {
            if (result.success) {
                showToast(result.message);
                deleteModal.classList.remove('active');
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast(result.message, true);
            }
        }).catch(() => showToast('An error occurred.', true));
    });
});
</script>
?>