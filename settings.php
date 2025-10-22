<?php
// This file needs to handle POST logic before any HTML is sent.
// So we include the necessary files manually first.
require_once 'includes/db.php';
require_once 'includes/logger.php';
require_once 'includes/permissions.php';
require_once 'includes/SettingsRepository.php';

// --- Security Check ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}
if (!has_permission('manage_settings')) {
    // We can't show a pretty error message because the header isn't included yet.
    die('You do not have permission to access this page.');
}

$settingsRepo = new SettingsRepository($conn);

// Handle form submission for updating settings
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_settings'])) {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $toast_message = ['message' => 'Invalid CSRF token. Action blocked.', 'error' => true];
    } else {
        try {
            if ($settingsRepo->save($_POST['settings'])) {
                log_action('Settings Updated', 'Application settings were updated.');
                // Set a success message in the session and redirect to refresh the page
                $_SESSION['toast_message'] = ['message' => 'Settings updated successfully!'];
                header("Location: settings.php");
                exit();
            }
        } catch (Exception $e) {
            $toast_message = ['message' => 'An error occurred while updating settings: ' . $e->getMessage(), 'error' => true];
        }
    }
}

// Now that all PHP logic is done, we can include the header which outputs HTML.
include 'includes/header.php';

// Check for a toast message from a redirect
if (isset($_SESSION['toast_message'])) {
    $toast_message = $_SESSION['toast_message'];
    unset($_SESSION['toast_message']);
}


// Fetch all settings to display in the form
$settings_data = $settingsRepo->findAll();

?>

<style>
    .settings-tabs {
        display: flex;
        border-bottom: 1px solid var(--border-color);
        margin-bottom: 20px;
    }
    .settings-tab-button {
        padding: 10px 20px;
        cursor: pointer;
        border: none;
        background-color: transparent;
        border-bottom: 3px solid transparent;
        font-size: 1em;
        color: var(--text-secondary);
    }
    .settings-tab-button.active {
        color: var(--primary-color);
        border-bottom-color: var(--primary-color);
        font-weight: 600;
    }
    .settings-tab-content {
        display: none;
    }
    .settings-tab-content.active {
        display: block;
    }
</style>

<div class="card">
    <h2>Settings & Administration</h2>
    <?php include 'includes/settings_nav.php'; ?>
</div>

<form action="settings.php" method="post">
    <div class="card">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

        <div class="settings-tabs">
            <button type="button" class="settings-tab-button active" data-tab="general"><i class="fa-solid fa-store"></i> General</button>
            <button type="button" class="settings-tab-button" data-tab="financial"><i class="fa-solid fa-dollar-sign"></i> Financial</button>
            <button type="button" class="settings-tab-button" data-tab="appearance"><i class="fa-solid fa-palette"></i> Appearance</button>
            <button type="button" class="settings-tab-button" data-tab="localization"><i class="fa-solid fa-globe"></i> Localization</button>
            <button type="button" class="settings-tab-button" data-tab="advanced"><i class="fa-solid fa-cogs"></i> Advanced</button>
        </div>

        <!-- General Settings Tab -->
        <div id="tab-general" class="settings-tab-content active">
            <h3>Shop Information</h3>
            <p>This information appears on invoices and other official documents.</p>
            <div class="form-grid">
                <?php render_settings_fields($settings_data, ['shop_name', 'shop_address', 'shop_pan', 'shop_contact', 'shop_email']); ?>
            </div>
            <hr style="margin: 20px 0;">
            <h3>Application Defaults</h3>
            <p>Basic operational settings for the application.</p>
            <div class="form-grid">
                <?php render_settings_fields($settings_data, ['shop_title', 'pagination_limit', 'low_stock_threshold', 'default_customer_id']); ?>
            </div>
        </div>

        <!-- Financial Settings Tab -->
        <div id="tab-financial" class="settings-tab-content">
            <h3>Financial & Tax</h3>
            <p>Controls how currency, discounts, and taxes are handled.</p>
            <div class="form-grid">
                <?php render_settings_fields($settings_data, ['currency_symbol', 'default_tax_rate', 'max_discount_percentage']); ?>
            </div>
            <hr style="margin: 20px 0;">
            <h3>Invoice Settings</h3>
            <p>Customize the appearance and content of PDF invoices.</p>
            <div class="form-grid">
                <?php render_settings_fields($settings_data, ['invoice_footer_text', 'include_logo_on_invoice']); ?>
            </div>
        </div>

        <!-- Appearance Settings Tab -->
        <div id="tab-appearance" class="settings-tab-content">
            <h3>Theme & Layout</h3>
            <p>Customize the look and feel of the application.</p>
            <div class="form-grid">
                <?php render_settings_fields($settings_data, ['application_theme', 'application_layout', 'font_body', 'font_heading']); ?>
            </div>
        </div>

        <!-- Localization Settings Tab -->
        <div id="tab-localization" class="settings-tab-content">
            <h3>Localization</h3>
            <p>Settings related to language and regional formats.</p>
            <div class="form-grid">
                <?php render_settings_fields($settings_data, ['use_nepali_numerals', 'use_nepali_currency_format']); ?>
            </div>
        </div>

        <!-- Advanced Settings Tab -->
        <div id="tab-advanced" class="settings-tab-content">
            <h3>Security</h3>
            <p>Settings related to user sessions and security.</p>
            <div class="form-grid">
                <?php render_settings_fields($settings_data, ['session_timeout']); ?>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" name="update_settings" class="btn">Save All Settings</button>
        </div>
    </div>
</form>

<?php
/**
 * Helper function to render form fields for settings.
 * This avoids repeating the same HTML structure.
 */
function render_settings_fields(array $all_settings, array $keys_to_render) {
    global $APP_SETTINGS; // Make global settings available for context

    foreach ($all_settings as $setting) {
        if (in_array($setting['setting_key'], $keys_to_render)) {
            echo '<div class="form-group">';
            echo '<label for="setting-' . $setting['setting_key'] . '">' . htmlspecialchars($setting['setting_name']) . '</label>';

            // Determine input type based on key or value
            if (in_array($setting['setting_key'], ['use_nepali_numerals', 'use_nepali_currency_format', 'include_logo_on_invoice'])) {
                echo '<select id="setting-' . $setting['setting_key'] . '" name="settings[' . $setting['setting_key'] . ']">';
                echo '<option value="yes" ' . ($setting['setting_value'] === 'yes' ? 'selected' : '') . '>Yes</option>';
                echo '<option value="no" ' . ($setting['setting_value'] === 'no' ? 'selected' : '') . '>No</option>';
                echo '</select>';
            } elseif ($setting['setting_key'] === 'application_theme') {
                $themes = ['Default Blue', 'Forest Green', 'Royal Purple', 'Graphite & Orange', 'Crimson Red', 'Oceanic Teal', 'Light Pro', 'Midnight Slate', 'Coffee & Cream', 'Minimalist Grey'];
                echo '<select id="setting-' . $setting['setting_key'] . '" name="settings[' . $setting['setting_key'] . ']">';
                foreach ($themes as $theme) echo '<option value="' . $theme . '" ' . ($setting['setting_value'] === $theme ? 'selected' : '') . '>' . $theme . '</option>';
                echo '</select>';
            } elseif ($setting['setting_key'] === 'application_layout') {
                $layouts = ['Standard', 'Compact', 'Wide Content', 'Collapsible Sidebar'];
                echo '<select id="setting-' . $setting['setting_key'] . '" name="settings[' . $setting['setting_key'] . ']">';
                foreach ($layouts as $layout) echo '<option value="' . $layout . '" ' . ($setting['setting_value'] === $layout ? 'selected' : '') . '>' . $layout . '</option>';
                echo '</select>';
            } elseif ($setting['setting_key'] === 'font_body') {
                $fonts = ['Inter', 'Poppins', 'Roboto', 'Open Sans', 'Lato', 'Noto Sans', 'Source Sans Pro'];
                echo '<select id="setting-' . $setting['setting_key'] . '" name="settings[' . $setting['setting_key'] . ']">';
                foreach ($fonts as $font) echo '<option value="' . $font . '" ' . ($setting['setting_value'] === $font ? 'selected' : '') . '>' . $font . '</option>';
                echo '</select>';
            } elseif ($setting['setting_key'] === 'font_heading') {
                $fonts = ['Montserrat', 'Poppins', 'Oswald', 'Playfair Display', 'Roboto Mono', 'Bebas Neue', 'Raleway'];
                echo '<select id="setting-' . $setting['setting_key'] . '" name="settings[' . $setting['setting_key'] . ']">';
                foreach ($fonts as $font) echo '<option value="' . $font . '" ' . ($setting['setting_value'] === $font ? 'selected' : '') . '>' . $font . '</option>';
                echo '</select>';
            } elseif (in_array($setting['setting_key'], ['shop_address', 'invoice_footer_text'])) {
                echo '<textarea id="setting-' . $setting['setting_key'] . '" name="settings[' . $setting['setting_key'] . ']" rows="3">' . htmlspecialchars($setting['setting_value']) . '</textarea>';
            } elseif (str_contains($setting['setting_key'], 'rate') || str_contains($setting['setting_key'], 'percentage')) {
                echo '<input type="number" id="setting-' . $setting['setting_key'] . '" name="settings[' . $setting['setting_key'] . ']" value="' . htmlspecialchars($setting['setting_value']) . '" step="0.01" min="0">';
            } elseif (str_contains($setting['setting_key'], 'id') || str_contains($setting['setting_key'], 'limit') || str_contains($setting['setting_key'], 'threshold') || str_contains($setting['setting_key'], 'timeout')) {
                echo '<input type="number" id="setting-' . $setting['setting_key'] . '" name="settings[' . $setting['setting_key'] . ']" value="' . htmlspecialchars($setting['setting_value']) . '" step="1" min="0">';
            } else {
                echo '<input type="text" id="setting-' . $setting['setting_key'] . '" name="settings[' . $setting['setting_key'] . ']" value="' . htmlspecialchars($setting['setting_value']) . '">';
            }

            echo '<small style="color: var(--text-secondary); margin-top: 5px;">' . htmlspecialchars($setting['description']) . '</small>';
            echo '</div>';
        }
    }
}

$conn->close();
include 'includes/footer.php';

if (isset($toast_message)) {
    $is_error = isset($toast_message['error']) && $toast_message['error'];
    echo "<script>showToast('" . addslashes($toast_message['message']) . "', " . ($is_error ? 'true' : 'false') . ");</script>";
}
?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const tabs = document.querySelectorAll('.settings-tab-button');
    const contents = document.querySelectorAll('.settings-tab-content');

    tabs.forEach(tab => {
        tab.addEventListener('click', function() {
            tabs.forEach(t => t.classList.remove('active'));
            contents.forEach(c => c.classList.remove('active'));

            this.classList.add('active');
            document.getElementById('tab-' + this.dataset.tab).classList.add('active');
        });
    });
});
</script>