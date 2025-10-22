<?php
include 'includes/header.php';

// --- Security Check ---
if (!has_permission('manage_settings') || $_SESSION['role'] !== 'admin') {
    echo "<div class='card error-message'>You do not have permission to access this page.</div>";
    include 'includes/footer.php';
    exit();
}

$toast_message = null;
$plugins_dir = __DIR__ . '/plugins';

// --- Handle Plugin Upload and Installation ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['plugin_zip'])) {
    if ($_FILES['plugin_zip']['error'] === UPLOAD_ERR_OK) {
        $zip_file = $_FILES['plugin_zip']['tmp_name'];
        
        $zip = new ZipArchive;
        if ($zip->open($zip_file) === TRUE) {
            // Extract to a temporary directory first to inspect it
            $temp_extract_path = $plugins_dir . '/temp_' . time();
            $zip->extractTo($temp_extract_path);
            
            // Find the actual plugin directory inside the temp folder
            $extracted_files = scandir($temp_extract_path);
            $plugin_folder_name = '';
            foreach($extracted_files as $file) {
                if ($file !== '.' && $file !== '..' && is_dir($temp_extract_path . '/' . $file)) {
                    $plugin_folder_name = $file;
                    break;
                }
            }

            if (!empty($plugin_folder_name)) {
                $final_plugin_path = $plugins_dir . '/' . $plugin_folder_name;
                if (!is_dir($final_plugin_path)) {
                    rename($temp_extract_path . '/' . $plugin_folder_name, $final_plugin_path);
                    rmdir($temp_extract_path); // Clean up temp folder
                    $toast_message = ['message' => "Plugin '{$plugin_folder_name}' installed successfully!"];
                } else {
                    $toast_message = ['message' => "Error: A plugin with the folder name '{$plugin_folder_name}' already exists.", 'error' => true];
                }
            } else {
                 $toast_message = ['message' => 'Error: The ZIP file does not seem to contain a valid plugin directory.', 'error' => true];
            }
            $zip->close();
        } else {
            $toast_message = ['message' => 'Error: Failed to open the ZIP file.', 'error' => true];
        }
    } else {
        $toast_message = ['message' => 'Error uploading file. Code: ' . $_FILES['plugin_zip']['error'], 'error' => true];
    }
}

// Fetch all installed plugins by reading their metadata
$installed_plugins = PluginManager::getInstance()->get_all_plugin_data();

?>

<div class="card">
    <h2>Settings & Administration</h2>
    <?php include 'includes/settings_nav.php'; ?>
</div>

<div class="card">
    <h2><i class="fa-solid fa-puzzle-piece"></i> Install New Plugin</h2>
    <p>Upload a plugin in .zip format to add new functionality to the system.</p>
    <form action="plugins.php" method="post" enctype="multipart/form-data">
        <div class="form-group" style="max-width: 500px;">
            <label for="plugin_zip">Plugin ZIP File</label>
            <input type="file" name="plugin_zip" id="plugin_zip" accept=".zip" required>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn">Upload & Install</button>
        </div>
    </form>
</div>

<div class="card">
    <h2>Installed Plugins</h2>
    <table class="styled-table">
        <thead>
            <tr>
                <th>Plugin Name</th>
                <th>Description</th>
                <th>Version</th>
                <th>Author</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
        <?php if (count($installed_plugins) > 0): ?>
            <?php foreach($installed_plugins as $plugin): ?>
                <tr>
                    <td><strong><?php echo htmlspecialchars($plugin['Plugin Name']); ?></strong></td>
                    <td><?php echo htmlspecialchars($plugin['Description']); ?></td>
                    <td><?php echo htmlspecialchars($plugin['Version']); ?></td>
                    <td><?php echo htmlspecialchars($plugin['Author']); ?></td>
                    <td>
                        <label class="switch">
                            <input type="checkbox" class="plugin-toggle" data-plugin="<?php echo key($installed_plugins); ?>" <?php echo PluginManager::getInstance()->is_plugin_active(key($installed_plugins)) ? 'checked' : ''; ?>>
                            <span class="slider round"></span>
                        </label>
                    </td>
                </tr>
            <?php next($installed_plugins); ?>
            <?php endforeach; ?>
        <?php else: ?>
            <tr><td colspan="5" style="text-align: center;">No plugins are currently installed.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php
$conn->close();
include 'includes/footer.php';

if ($toast_message) {
    $is_error = isset($toast_message['error']) && $toast_message['error'];
    echo "<script>showToast('" . addslashes($toast_message['message']) . "', " . ($is_error ? 'true' : 'false') . ");</script>";
}
?>

<style>
/* The switch - the box around the slider */
.switch { position: relative; display: inline-block; width: 50px; height: 28px; }
.switch input { opacity: 0; width: 0; height: 0; }
.slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background-color: #ccc; transition: .4s; }
.slider:before { position: absolute; content: ""; height: 20px; width: 20px; left: 4px; bottom: 4px; background-color: white; transition: .4s; }
input:checked + .slider { background-color: var(--success-color); }
input:focus + .slider { box-shadow: 0 0 1px var(--success-color); }
input:checked + .slider:before { transform: translateX(22px); }
.slider.round { border-radius: 34px; }
.slider.round:before { border-radius: 50%; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.plugin-toggle').forEach(toggle => {
        toggle.addEventListener('change', function() {
            const pluginDirName = this.dataset.plugin;
            const isActive = this.checked;

            // Disable the toggle temporarily to prevent rapid clicking
            this.disabled = true;

            fetch('ajax_toggle_plugin.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    plugin: pluginDirName,
                    active: isActive
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(`Plugin '${pluginDirName}' ${isActive ? 'activated' : 'deactivated'}. Page will reload.`);
                    // Reload the page after a short delay to see the effect (e.g., menu item appearing/disappearing)
                    setTimeout(() => {
                        location.reload();
                    }, 1500);
                } else {
                    showToast(data.message || 'An error occurred.', true);
                    // Revert the toggle on failure
                    this.checked = !isActive;
                }
            })
            .catch(error => {
                showToast('A network error occurred. Please try again.', true);
                this.checked = !isActive;
            })
            .finally(() => {
                // Re-enable the toggle after the operation is complete
                this.disabled = false;
            });
        });
    });
});
</script>