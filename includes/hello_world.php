<?php
/**
 * Plugin Name: Hello World
 * Description: A simple plugin to demonstrate the plugin system.
 * Version: 1.0
 * Author: Gemini Code Assist
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__FILE__) . '/');
}

// Get the instance of our Plugin Manager
$pluginManager = PluginManager::getInstance();

// Add a function to our sidebar hook
$pluginManager->add_hook('render_sidebar_menu_item', function($current_page) {
    // This is the HTML for our new menu item
    $is_active = ($current_page == 'hello_world_page.php') ? 'active' : '';
    echo "<li class='{$is_active}'><a href='plugins/hello_world/hello_world_page.php'><i class='fa-solid fa-globe'></i><span>Hello World</span></a></li>";
});