<?php
// This file needs to handle POST logic before any HTML is sent.
// So we include the necessary files manually first.
require_once 'includes/db.php';
require_once 'includes/logger.php';
require_once 'includes/ExpenseRepository.php';
require_once 'includes/permissions.php';

// --- Security & Initialization ---
if (!has_permission('manage_expenses')) {
    // We can't show a pretty error message because the header isn't included yet.
    die('You do not have permission to access this page.');
}

$expenseRepo = new ExpenseRepository($conn);
$toast_message = null;
$expense_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($expense_id <= 0) {
    header("Location: expenses.php");
    exit();
}

// --- Handle Form Submission for Update ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_expense'])) {
    $date = $_POST['expense_date'];
    $category = $_POST['category'];
    $amount = (float)$_POST['amount'];
    $description = $_POST['description'] ?? null;
    $remarks = $_POST['edit_remarks'] ?? '';

    if (empty($remarks)) {
        $toast_message = ['message' => 'A reason for the edit is required.', 'error' => true];
    } else {
        $edit_data = json_encode(['expense_date' => $date, 'category' => $category, 'amount' => $amount, 'description' => $description]);

        try {
            if ($expenseRepo->requestEdit($expense_id, $edit_data, $remarks)) {
                log_action('Expense Edit Requested', "Expense ID: {$expense_id}");
                $_SESSION['toast_message'] = ['message' => 'Expense edit request submitted for approval.'];
                header("Location: expenses.php");
                exit();
            }
        } catch (Exception $e) {
            $toast_message = ['message' => 'Error requesting edit: ' . $e->getMessage(), 'error' => true];
        }
    }
}

// Now that all PHP logic is done, we can include the header which outputs HTML.
include 'includes/header.php';

// --- Fetch Expense Details ---
$expense = $expenseRepo->find($expense_id);
if (!$expense) {
    echo "<div class='card error-message'>Expense not found.</div>";
    include 'includes/footer.php';
    exit();
}

$expense_categories = $expenseRepo->getExpenseCategories();
?>

<div class="card">
    <h2>Edit Expense</h2>
    <form action="edit_expense.php?id=<?php echo $expense_id; ?>" method="post">
        <div class="form-grid" style="grid-template-columns: 1fr 1fr 1fr 2fr;">
            <div class="form-group">
                <label for="expense_date">Date</label>
                <input type="date" id="expense_date" name="expense_date" value="<?php echo htmlspecialchars($expense['expense_date']); ?>" required>
            </div>
            <div class="form-group">
                <label for="category">Category</label>
                <select id="category" name="category" required>
                    <?php foreach ($expense_categories as $cat): ?>
                        <option value="<?php echo $cat; ?>" <?php echo ($expense['category'] == $cat) ? 'selected' : ''; ?>><?php echo $cat; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="amount">Amount (Rs.)</label>
                <input type="number" id="amount" name="amount" value="<?php echo htmlspecialchars($expense['amount']); ?>" step="0.01" min="0" required>
            </div>
            <div class="form-group">
                <label for="description">Description (Optional)</label>
                <input type="text" id="description" name="description" value="<?php echo htmlspecialchars($expense['description']); ?>" placeholder="e.g., Office rent for June">
            </div>
            <div class="form-group full-width">
                <label for="edit_remarks">Reason for Edit <span style="color:red;">*</span></label>
                <textarea id="edit_remarks" name="edit_remarks" rows="3" required placeholder="e.g., Corrected typo in amount, changed category, etc."></textarea>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" name="update_expense" class="btn">Update Expense</button>
            <a href="expenses.php" class="btn btn-cancel">Cancel</a>
        </div>
    </form>
</div>

<?php
$conn->close();
include 'includes/footer.php';

if ($toast_message) {
    $is_error = isset($toast_message['error']) && $toast_message['error'];
    echo "<script>showToast('" . addslashes($toast_message['message']) . "', " . ($is_error ? 'true' : 'false') . ");</script>";
}
?>