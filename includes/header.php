<?php
// /path/to/your/project/computer_shop/includes/header.php

// Include Composer's autoloader (good practice to keep it)
require_once __DIR__ . '/../vendor/autoload.php';

require_once 'db.php';
require_once 'logger.php';
require_once 'permissions.php';
require_once 'DateConverter.php'; // Include your new DateConverter class

// Check if the user is logged in, otherwise redirect to login page
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// --- CSRF Protection ---
// Generate a token if one doesn't exist
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$current_page = basename($_SERVER['PHP_SELF']);

// --- Fetch Application Settings ---
$settings_result = $conn->query("SELECT setting_key, setting_value FROM settings");
$APP_SETTINGS = [];
while ($row = $settings_result->fetch_assoc()) {
    $APP_SETTINGS[$row['setting_key']] = $row['setting_value'];
}

/**
 * Formats a number in the Nepali (lakh/crore) currency style.
 * e.g., 100000 becomes 1,00,000.00
 * @param float $number The number to format.
 * @return string The formatted number string.
 */
function format_nepali_currency(float $number): string
{
    global $APP_SETTINGS;
    if (($APP_SETTINGS['use_nepali_currency_format'] ?? 'no') !== 'yes') {
        return number_format($number, 2);
    }

    $decimal = null;
    // Ensure we have two decimal places
    $number_str = sprintf("%.2f", $number);
    list($integer_part, $decimal_part) = explode('.', $number_str);

    $len = strlen($integer_part);
    if ($len <= 3) {
        return $integer_part . '.' . $decimal_part;
    }

    $last_three = substr($integer_part, -3);
    $other_numbers = substr($integer_part, 0, -3);
    if ($other_numbers != '') {
        $other_numbers = preg_replace("/\B(?=(\d{2})+(?!\d))/", ",", $other_numbers);
    }
    return $other_numbers . ',' . $last_three . '.' . $decimal_part;
}

/**
 * Converts a number into words (English).
 * @param float $number The number to convert.
 * @return string The number in words.
 */
function numberToWords(float $number): string {
    $hyphen      = '-';
    $conjunction = ' and ';
    $separator   = ', ';
    $negative    = 'negative ';
    $decimal     = ' point ';
    $dictionary  = array(
        0                   => 'zero',
        1                   => 'one',
        2                   => 'two',
        3                   => 'three',
        4                   => 'four',
        5                   => 'five',
        6                   => 'six',
        7                   => 'seven',
        8                   => 'eight',
        9                   => 'nine',
        10                  => 'ten',
        11                  => 'eleven',
        12                  => 'twelve',
        13                  => 'thirteen',
        14                  => 'fourteen',
        15                  => 'fifteen',
        16                  => 'sixteen',
        17                  => 'seventeen',
        18                  => 'eighteen',
        19                  => 'nineteen',
        20                  => 'twenty',
        30                  => 'thirty',
        40                  => 'forty',
        50                  => 'fifty',
        60                  => 'sixty',
        70                  => 'seventy',
        80                  => 'eighty',
        90                  => 'ninety',
        100                 => 'hundred',
        1000                => 'thousand',
        1000000             => 'million',
        1000000000          => 'billion',
        1000000000000       => 'trillion',
        1000000000000000    => 'quadrillion',
        1000000000000000000 => 'quintillion'
    );

    if (!is_numeric($number)) {
        return false;
    }

    if (($number >= 0 && (int) $number < 0) || (int) $number < 0 - PHP_INT_MAX) {
        // overflow
        trigger_error(
            'numberToWords only accepts numbers between -' . PHP_INT_MAX . ' and ' . PHP_INT_MAX,
            E_USER_WARNING
        );
        return false;
    }

    if ($number < 0) {
        return $negative . numberToWords(abs($number));
    }

    $string = $fraction = null;

    if (strpos($number, '.') !== false) {
        list($number, $fraction) = explode('.', $number);
    }

    switch (true) {
        case $number < 21:
            $string = $dictionary[$number];
            break;
        case $number < 100:
            $tens   = ((int) ($number / 10)) * 10;
            $units  = $number % 10;
            $string = $dictionary[$tens];
            if ($units) {
                $string .= $hyphen . $dictionary[$units];
            }
            break;
        case $number < 1000:
            $hundreds  = $number / 100;
            $remainder = $number % 100;
            $string = $dictionary[$hundreds] . ' ' . $dictionary[100];
            if ($remainder) {
                $string .= $conjunction . numberToWords($remainder);
            }
            break;
        default:
            $baseUnit = pow(1000, floor(log($number, 1000)));
            $numBaseUnits = (int) ($number / $baseUnit);
            $remainder = $number % $baseUnit;
            $string = numberToWords($numBaseUnits) . ' ' . $dictionary[$baseUnit];
            if ($remainder) {
                $string .= $remainder < 100 ? $conjunction : $separator;
                $string .= numberToWords($remainder);
            }
            break;
    }

    if (null !== $fraction && is_numeric($fraction)) {
        $string .= $decimal;
        $words = array();
        foreach (str_split((string) $fraction) as $number) {
            $words[] = $dictionary[$number];
        }
        $string .= implode(' ', $words);
    }

    return ucwords($string);
}

// --- Low Stock Notification Check ---
$low_stock_threshold = $APP_SETTINGS['low_stock_threshold'] ?? 5; // Default to 5 if not set
$low_stock_sql = "
    SELECT id, name, quantity
    FROM products
    WHERE quantity <= ?
    ORDER BY quantity ASC
    LIMIT 5
";

$low_stock_stmt = $conn->prepare($low_stock_sql);
$low_stock_stmt->bind_param("i", $low_stock_threshold);
$low_stock_stmt->execute();
$low_stock_items_result = $low_stock_stmt->get_result();
$low_stock_count = $low_stock_items_result->num_rows;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($APP_SETTINGS['shop_title'] ?? 'Shop Management'); ?></title>
    <link rel="stylesheet" href="css/style.css?v=<?php echo time(); ?>"> 
    <?php
        // Dynamically build Google Fonts URL from settings
        $font_body = urlencode($APP_SETTINGS['font_body'] ?? 'Inter');
        $font_heading = urlencode($APP_SETTINGS['font_heading'] ?? 'Montserrat'); 
        // Request a wide range of weights to support various font styles
        $google_fonts_url = "https://fonts.googleapis.com/css2";
        $google_fonts_url .= "?family={$font_body}:ital,wght@0,300;0,400;0,500;0,600;0,700;1,400";
        $google_fonts_url .= "&family={$font_heading}:ital,wght@0,400;0,700;0,900;1,400;1,700";
        $google_fonts_url .= "&display=swap";
    ?>
    <!-- Google Fonts -->
    <link href="<?php echo $google_fonts_url; ?>" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Include Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Include Select2 for searchable dropdowns -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <!-- Nepali Datepicker v5 -->
    <link href="Library/nepali.datepicker.v5.0.6.min.css" rel="stylesheet" type="text/css"/>
    <script src="Library/nepali.datepicker.v5.0.6.min.js" type="text/javascript"></script>

    <style>
        <?php
            // Define all available themes
            $themes = [
                'Default Blue' => ['primary' => '#3498db', 'sidebar_bg' => '#2c3e50', 'sidebar_font' => '#ecf0f1', 'header_bg' => '#ffffff'],
                'Forest Green' => ['primary' => '#27ae60', 'sidebar_bg' => '#2d3436', 'sidebar_font' => '#dfe6e9', 'header_bg' => '#ffffff'],
                'Royal Purple' => ['primary' => '#8e44ad', 'sidebar_bg' => '#341f4e', 'sidebar_font' => '#f1eef6', 'header_bg' => '#ffffff'],
                'Graphite & Orange' => ['primary' => '#f39c12', 'sidebar_bg' => '#2c3e50', 'sidebar_font' => '#ecf0f1', 'header_bg' => '#ffffff'],
                'Crimson Red' => ['primary' => '#c0392b', 'sidebar_bg' => '#2c3e50', 'sidebar_font' => '#ecf0f1', 'header_bg' => '#ffffff'],
                'Oceanic Teal' => ['primary' => '#16a085', 'sidebar_bg' => '#2c3e50', 'sidebar_font' => '#ecf0f1', 'header_bg' => '#ffffff'],
                'Light Pro' => ['primary' => '#2980b9', 'sidebar_bg' => '#ecf0f1', 'sidebar_font' => '#2c3e50', 'header_bg' => '#ffffff'],
                'Midnight Slate' => ['primary' => '#3498db', 'sidebar_bg' => '#1e272e', 'sidebar_font' => '#d2dae2', 'header_bg' => '#2c3e50'],
                'Coffee & Cream' => ['primary' => '#d35400', 'sidebar_bg' => '#4b3832', 'sidebar_font' => '#fff4e6', 'header_bg' => '#ffffff'],
                'Minimalist Grey' => ['primary' => '#7f8c8d', 'sidebar_bg' => '#f5f6fa', 'sidebar_font' => '#353b48', 'header_bg' => '#ffffff'],
            ];

            // Get the current theme from settings, default to 'Default Blue'
            $current_theme_name = $APP_SETTINGS['application_theme'] ?? 'Default Blue';
            $current_theme = $themes[$current_theme_name] ?? $themes['Default Blue'];

            $primary_color = $current_theme['primary'];
            $sidebar_bg = $current_theme['sidebar_bg'];
            $sidebar_font_color = $current_theme['sidebar_font'];
            $header_bg = $current_theme['header_bg'];
        ?>

        /* Dynamically generate color scheme from selected theme */
        :root {
            --font-body: '<?php echo $APP_SETTINGS['font_body'] ?? 'Inter'; ?>', sans-serif;
            --font-heading: '<?php echo $APP_SETTINGS['font_heading'] ?? 'Montserrat'; ?>', sans-serif;
            
            --primary-color: <?php echo $primary_color; ?>;
            --sidebar-bg: <?php echo $sidebar_bg; ?>;
            --sidebar-font-color: <?php echo $sidebar_font_color; ?>;
            --header-bg: <?php echo $header_bg; ?>;

            /* These are derived from the sidebar color to ensure consistency */
            <?php
                // Determine if the sidebar is light or dark to decide on hover/active color mix
                // Simple brightness check (YIQ formula)
                $r = hexdec(substr($sidebar_bg, 1, 2));
                $g = hexdec(substr($sidebar_bg, 3, 2));
                $b = hexdec(substr($sidebar_bg, 5, 2));
                $brightness = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
                $mix_color = ($brightness > 128) ? '#000000' : '#ffffff'; // mix with black for light bg, white for dark bg
            ?>
            --sidebar-hover-bg: color-mix(in srgb, var(--sidebar-bg), <?php echo $mix_color; ?> 8%);
            --sidebar-active-bg: color-mix(in srgb, var(--sidebar-bg), <?php echo $mix_color; ?> 15%);
        }

        /* Print-specific styles */
        @media print {
            body {
                background-color: #fff;
                font-size: 12pt;
            }
            .main-header, .sidebar, .form-actions, .stats-container, .card form, #product-pagination, .action-links, .btn, .notification-container, .header-actions .btn-quick-action {
                display: none !important;
            }
            .app-container {
                display: block; /* Override flexbox for printing */
            }
            .main-content {
                width: 100%;
                margin: 0;
                padding: 0;
            }
            .card {
                border: none;
                box-shadow: none;
            }
        }

        /* Add a calendar icon to the date inputs */
        .nepali-datepicker-input {
            background-image: url('data:image/svg+xml;utf8,<svg fill="%23718096" height="24" viewBox="0 0 24 24" width="24" xmlns="http://www.w3.org/2000/svg"><path d="M17 12h-5v5h5v-5zM16 1v2H8V1H6v2H5c-1.11 0-1.99.9-1.99 2L3 19c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2h-1V1h-2zm3 18H5V8h14v11z"/><path d="M0 0h24v24H0z" fill="none"/></svg>');
            background-repeat: no-repeat;
            background-position: right 10px center;
            background-size: 20px;
            cursor: pointer;
        }
        .notification-badge {
            background-color: var(--danger-color, #e74c3c);
            color: white;
            border-radius: 10px;
            padding: 2px 7px;
            font-size: 0.75em;
            font-weight: bold;
            margin-left: auto; /* Pushes the badge to the right */
            line-height: 1;
        }

        /* Styles for the dashboard revenue comparison */
        .stat-comparison {
            font-size: 0.9em;
            margin-top: 8px;
            font-weight: 500;
        }
        .stat-comparison.positive { color: var(--success-color); }
        .stat-comparison.negative { color: var(--danger-color); }
        .stat-comparison .comparison-text {
            font-size: 0.9em;
            color: var(--text-secondary);
            font-weight: 400;
            margin-left: 5px;
        }

    </style>
    <?php
        // Convert layout name to a CSS class format
        $layout_class = 'layout-' . strtolower(str_replace(' ', '-', $APP_SETTINGS['application_layout'] ?? 'Standard'));
    ?>
</head>
<body class="<?php echo $layout_class; ?>">
    <div class="main-header">
        <button class="mobile-menu-toggle" id="mobile-menu-toggle"><i class="fa-solid fa-bars"></i></button>
        <div class="header-title">
            <?php if (($APP_SETTINGS['application_layout'] ?? 'Standard') === 'Collapsible Sidebar'): ?>
                <button id="sidebar-toggle" class="btn-icon" title="Toggle Sidebar"><i class="fa-solid fa-bars"></i></button>
            <?php endif; ?>
            <i class="fa-solid fa-store"></i>
            <h1><?php echo htmlspecialchars($APP_SETTINGS['shop_name'] ?? 'PC Shop'); ?></h1>
        </div>
        <div class="header-welcome-message">
            <?php if (isset($_SESSION['full_name']) && isset($_SESSION['username'])): ?>
                Welcome, <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong> (<?php echo htmlspecialchars($_SESSION['username']); ?>)
            <?php endif; ?>
        </div>
        <div class="header-actions">
            <div class="header-date-time">
                <div class="english-date">
                    <?php echo date("F j, Y"); ?>
                </div>
                <div class="nepali-date-container">
                    <?php
                        // The DateConverter is already included
                        $converter = new DateConverter(); // This is already instantiated earlier
                        $nepali_date = $converter->getFormattedBsDate(date('Y'), date('m'), date('d'));
                        echo $nepali_date;
                    ?>
                </div>
            </div>
            <a href="sales.php" class="btn btn-primary btn-quick-action"><i class="fa-solid fa-plus"></i> New Sale</a>
            <div class="notification-container">
                <a href="#" class="notification-bell" id="notification-bell">
                    <i class="fa-solid fa-bell"></i>
                    <?php if ($low_stock_count > 0): ?>
                        <span class="notification-dot"></span>
                    <?php endif; ?>
                </a>
                <div class="notification-dropdown" id="notification-dropdown">
                    <div class="notification-header">Low Stock Items</div>
                    <?php if ($low_stock_count > 0): ?>
                        <?php while($item = $low_stock_items_result->fetch_assoc()): ?>
                            <a href="edit_product.php?id=<?php echo $item['id']; ?>" class="notification-item">
                                <span class="item-name"><?php echo htmlspecialchars($item['name']); ?></span>
                                <span class="item-qty">Qty: <?php echo $item['quantity']; ?></span>
                            </a>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="notification-item-empty">No low stock items.</div>
                    <?php endif; ?>
                    <div class="notification-footer">
                        <a href="inventory.php">View All Inventory</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="mobile-sidebar-overlay" id="mobile-sidebar-overlay" style="display:none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1999; transition: opacity 0.3s;"></div>
    <div class="app-container">
        <div class="toast-container" id="toast-container"></div>
        <script>
            function showToast(message, isError = false) {
                const container = document.getElementById('toast-container');
                const toast = document.createElement('div');
                toast.className = 'toast';
                toast.textContent = message;
                if (isError) {
                    toast.style.backgroundColor = '#e74c3c';
                }
                container.appendChild(toast);

                setTimeout(() => {
                    toast.style.animation = 'slideOut 0.5s forwards';
                    setTimeout(() => toast.remove(), 500);
                }, 4000);
            }

            /**
             * Converts a string containing Arabic numerals (0-9) to Nepali numerals (०-९).
             * @param {string | number} str The string or number to convert.
             * @returns {string} The converted string with Nepali numerals.
             */
            function toNepaliDigits(str) {
                if (str === null || typeof str === 'undefined') return '';
                const nepaliDigits = ['०', '१', '२', '३', '४', '५', '६', '७', '८', '९'];
                return String(str).replace(/[0-9]/g, (w) => nepaliDigits[parseInt(w)]);
            }

            /**
             * Converts only the date part (YYYY-MM-DD) of a datetime string to Nepali numerals,
             * leaving the time part (HH:MM) in English numerals.
             * @param {string} dateTimeStr The datetime string to convert (e.g., "2023-10-27 14:30").
             * @returns {string} The converted string.
             */
            function toNepaliDateNumerals(dateTimeStr) {
                if (!dateTimeStr || typeof dateTimeStr !== 'string') return '';
                const parts = dateTimeStr.split(' ');
                const datePart = toNepaliDigits(parts[0]);
                const timePart = parts.length > 1 ? ` ${parts[1]}` : '';
                return datePart + timePart;
            }
        </script>

        <div class="sidebar">
            <div class="sidebar-header">
            </div>
            <ul class="sidebar-menu">
                <li class="<?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>">
                    <a href="dashboard.php"><i class="fa-solid fa-tachometer-alt"></i><span>Dashboard</span></a>
                </li>
                <li class="<?php echo (in_array($current_page, ['sales.php', 'invoice.php'])) ? 'active' : ''; ?>">
                    <a href="sales.php"><i class="fa-solid fa-cash-register"></i><span>Sales</span></a>
                </li>
                <li class="<?php echo ($current_page == 'invoices.php') ? 'active' : ''; ?>">
                    <a href="invoices.php"><i class="fa-solid fa-file-invoice"></i><span>Past Invoices</span></a>
                </li>
                <?php if (has_permission('manage_payments')): ?>
                    <li class="<?php echo ($current_page == 'payments.php') ? 'active' : ''; ?>">
                        <a href="payments.php"><i class="fa-solid fa-hand-holding-dollar"></i><span>Payments</span></a>
                    </li>
                <?php endif; ?>
                <?php if (has_permission('manage_settings')): ?>
                    <li class="<?php echo ($current_page == 'requests.php') ? 'active' : ''; ?>"><a href="requests.php"><i class="fa-solid fa-file-circle-question"></i><span>Admin Requests</span></a></li>
                <?php endif; ?>
                <li class="<?php echo in_array($current_page, ['customers.php', 'customer_profile.php', 'edit_customer.php']) ? 'active' : ''; ?>">
                    <a href="customers.php"><i class="fa-solid fa-users"></i><span>Customers</span></a>
                </li>
                <li class="<?php echo in_array($current_page, ['inventory.php', 'add_product.php', 'edit_product.php', 'categories.php', 'brands.php']) ? 'active' : ''; ?>">
                    <a href="inventory.php"><i class="fa-solid fa-boxes-stacked"></i><span>Inventory</span></a>
                </li>
                <?php if (has_permission('manage_expenses')): ?>
                    <li class="<?php echo ($current_page == 'expenses.php') ? 'active' : ''; ?>">
                        <a href="expenses.php"><i class="fa-solid fa-wallet"></i><span>Manage Expenses</span></a>
                    </li>
                <?php endif; ?>
                <?php if (has_permission('view_financial_reports')): ?>
                    <li class="<?php echo in_array($current_page, ['ledger.php', 'customer_balances.php', 'customer_profile.php']) ? 'active' : ''; ?>">
                        <a href="ledger.php"><i class="fa-solid fa-book"></i><span>Ledgers</span></a>
                    </li>
                    <li class="<?php echo in_array($current_page, ['analytics.php', 'reports_by_category_brand.php']) ? 'active' : ''; ?>">
                        <a href="analytics.php"><i class="fa-solid fa-chart-line"></i><span>Analytics</span></a>
                    </li>
                    <li class="<?php echo ($current_page == 'eod_report.php') ? 'active' : ''; ?>">
                        <a href="eod_report.php"><i class="fa-solid fa-sun"></i><span>EOD Report</span></a>
                    </li>
                <?php endif; ?>
                <?php if (has_permission('manage_settings')): ?>
                <li class="<?php echo in_array($current_page, ['settings.php', 'users.php', 'edit_user.php', 'audit_log.php', 'system_reset.php', 'role_management.php', 'manage_roles.php']) ? 'active' : ''; ?>" style="margin-top: auto;">
                    <a href="settings.php"><i class="fa-solid fa-cog"></i><span>Settings</span></a>
                </li>
                <?php endif; ?>

            </ul>
            <div class="sidebar-footer">
                <a href="logout.php" style="display: flex; align-items: center; justify-content: center; gap: 10px;">
                    <i class="fa-solid fa-right-from-bracket"></i><span>Logout</span>
                </a>
            </div>
        </div>
        <div class="main-content">

<!-- Generic Confirmation Modal -->
<div class="modal-overlay" id="confirmation-modal-generic">
    <div class="modal-content" style="max-width: 450px;">
        <div class="modal-header">
            <h2 id="confirmation-modal-title">Confirm Action</h2>
            <button type="button" class="close-modal-btn" style="background:none; border:none; font-size: 1.5em; cursor:pointer;">&times;</button>
        </div>
        <div class="modal-body">
            <p id="confirmation-modal-text">Are you sure you want to proceed?</p>
        </div>
        <div class="modal-footer">
            <button type="button" id="confirmation-modal-cancel-btn" class="btn btn-secondary">Cancel</button>
            <button type="button" id="confirmation-modal-confirm-btn" class="btn">Confirm</button>
        </div>
    </div>
</div>

<script>
function showConfirmationModal(title, text, confirmCallback) {
    const modal = document.getElementById('confirmation-modal-generic');
    const confirmBtn = document.getElementById('confirmation-modal-confirm-btn');
    const newConfirmBtn = confirmBtn.cloneNode(true); // Clone to remove old listeners
    confirmBtn.parentNode.replaceChild(newConfirmBtn, confirmBtn);

    document.getElementById('confirmation-modal-title').textContent = title;
    document.getElementById('confirmation-modal-text').innerHTML = text;

    const hideModal = () => modal.classList.remove('active');

    newConfirmBtn.onclick = () => { confirmCallback(); hideModal(); };
    modal.querySelector('#confirmation-modal-cancel-btn').onclick = hideModal;
    modal.querySelector('.close-modal-btn').onclick = hideModal;

    modal.classList.add('active');
}
</script>