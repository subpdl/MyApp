<?php
include 'includes/header.php';

$test_date = $_GET['test_date'] ?? date('Y-m-d');
?>

<div class="card">
    <h2>Date Picker Test Page</h2>
    <p>This page is for testing the Nepali date picker in isolation. If the calendar appears here, the core functionality is working.</p>
    
    <form action="test_datepicker.php" method="get" style="max-width: 400px;">
        <div class="form-group">
            <label for="test_date_bs">Test Date</label>
            <input type="hidden" name="test_date" id="test_date_ad" value="<?php echo htmlspecialchars($test_date); ?>">
            <input type="text" id="test_date_bs" class="nepali-datepicker-input" data-hidden-input="test_date_ad" placeholder="YYYY-MM-DD" value="" autocomplete="off">
        </div>
        <div class="form-actions">
            <button type="submit" class="btn">Submit</button>
        </div>
    </form>
</div>

<?php include 'includes/footer.php'; ?>