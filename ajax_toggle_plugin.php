<?php
require_once 'includes/db.php'; // For session and security checks
require_once 'includes/permissions.php';
require_once 'includes/PluginManager.php';

header('Content-Type: application/json');

// --- Security Checks ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}
if (!has_permission('manage_settings') || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Permission denied.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
$plugin_dir_name = $data['plugin'] ?? null;
$is_active = $data['active'] ?? false;

if (empty($plugin_dir_name)) {
    echo json_encode(['success' => false, 'message' => 'Invalid plugin specified.']);
    exit;
}

$pluginManager = PluginManager::getInstance();

try {
    if ($is_active) {
        $pluginManager->activate_plugin($plugin_dir_name);
    } else {
        $pluginManager->deactivate_plugin($plugin_dir_name);
    }
    echo json_encode(['success' => true, 'message' => "Plugin status updated."]);
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>