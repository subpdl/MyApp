<?php

class PluginManager {
    private static $instance;
    private $hooks = [];
    private $styles = [];
    private $scripts = [];
    private $active_plugins = [];

    private function __construct() {
        // Private constructor to prevent direct instantiation
    }

    public static function getInstance(): PluginManager {
        if (self::$instance === null) {
            self::$instance = new PluginManager();
        }
        return self::$instance;
    }

    /**
     * Registers a callback function for a specific hook.
     * @param string $hook_name The name of the hook (e.g., 'render_sidebar_menu').
     * @param callable $callback The function to call when the hook is triggered.
     * @param int $priority The execution order (lower numbers run first).
     */
    public function add_hook(string $hook_name, callable $callback, int $priority = 10): void {
        $this->hooks[$hook_name][$priority][] = $callback;
        ksort($this->hooks[$hook_name]);
    }

    /**
     * Triggers a hook, executing all registered callbacks.
     * @param string $hook_name The name of the hook to trigger.
     * @param mixed ...$args Arguments to pass to the callback functions.
     */
    public function do_hook(string $hook_name, ...$args): void {
        if (isset($this->hooks[$hook_name])) {
            foreach ($this->hooks[$hook_name] as $priority => $callbacks) {
                foreach ($callbacks as $callback) {
                    call_user_func_array($callback, $args);
                }
            }
        }
    }

    /**
     * Adds a CSS file to the queue to be rendered in the header.
     * @param string $handle A unique name for the style.
     * @param string $src The URL to the CSS file.
     */
    public function enqueue_style(string $handle, string $src): void {
        $this->styles[$handle] = $src;
    }

    /**
     * Adds a JS file to the queue to be rendered in the footer.
     * @param string $handle A unique name for the script.
     * @param string $src The URL to the JS file.
     */
    public function enqueue_script(string $handle, string $src): void {
        $this->scripts[$handle] = $src;
    }

    /**
     * Renders all enqueued <link> tags for styles.
     */
    public function render_styles(): void {
        foreach ($this->styles as $handle => $src) {
            echo "<link rel='stylesheet' id='{$handle}-css' href='{$src}' type='text/css' media='all' />\n";
        }
    }

    /**
     * Renders all enqueued <script> tags.
     */
    public function render_scripts(): void {
        foreach ($this->scripts as $handle => $src) {
            echo "<script src='{$src}' id='{$handle}-js'></script>\n";
        }
    }

    /**
     * Scans the 'plugins' directory and includes the main file for each plugin.
     */
    public function load_plugins(): void {
        $this->active_plugins = $this->get_active_plugins();
        $plugins_dir = __DIR__ . '/../plugins';

        if (is_dir($plugins_dir)) {
            foreach (scandir($plugins_dir) as $plugin_dir) {
                if ($plugin_dir[0] === '.') continue; // Skip '.', '..', and hidden files
                
                // Only load the plugin if it's in our active list
                if (!in_array($plugin_dir, $this->active_plugins)) continue;

                $plugin_file = "{$plugins_dir}/{$plugin_dir}/{$plugin_dir}.php";
                if (file_exists($plugin_file)) {
                    require_once $plugin_file;
                }
            }
        }
    }

    public function activate_plugin(string $plugin_dir_name): void {
        $active = $this->get_active_plugins();
        if (!in_array($plugin_dir_name, $active)) {
            $active[] = $plugin_dir_name;
            $this->save_active_plugins($active);
        }
    }

    public function deactivate_plugin(string $plugin_dir_name): void {
        $active = $this->get_active_plugins();
        if (($key = array_search($plugin_dir_name, $active)) !== false) {
            unset($active[$key]);
            $this->save_active_plugins($active);
        }
    }

    public function is_plugin_active(string $plugin_dir_name): bool {
        // We need to read the file fresh here in case it was just changed
        return in_array($plugin_dir_name, $this->get_active_plugins());
    }

    private function get_active_plugins_file_path(): string {
        return __DIR__ . '/../config/active_plugins.json';
    }

    private function get_active_plugins(): array {
        $file = $this->get_active_plugins_file_path();
        if (file_exists($file)) {
            return json_decode(file_get_contents($file), true) ?: [];
        }
        return [];
    }

    private function save_active_plugins(array $plugins): void {
        $file = $this->get_active_plugins_file_path();
        file_put_contents($file, json_encode(array_values($plugins), JSON_PRETTY_PRINT));
    }

    /**
     * Gets metadata from all installed plugins.
     * @return array An array of plugin metadata arrays.
     */
    public function get_all_plugin_data(): array {
        $plugins_data = [];
        $plugins_dir = __DIR__ . '/../plugins';
        if (is_dir($plugins_dir)) {
            foreach (scandir($plugins_dir) as $plugin_dir) {
                if ($plugin_dir[0] === '.') continue;
                $plugin_file = "{$plugins_dir}/{$plugin_dir}/{$plugin_dir}.php";
                if (file_exists($plugin_file)) {
                    $plugin_data = $this->get_plugin_data($plugin_file);
                    $plugins_data[$plugin_dir] = $plugin_data;
                }
            }
        }
        return $plugins_data;
    }

    private function get_plugin_data(string $plugin_file): array {
        $default_headers = ['Plugin Name' => 'Plugin Name', 'Version' => 'Version', 'Description' => 'Description', 'Author' => 'Author'];
        $plugin_data = get_file_data($plugin_file, $default_headers); // WordPress's function, we'll need to implement it.
        // For simplicity, we'll implement a basic version here.
        $file_content = file_get_contents($plugin_file, false, null, 0, 8192); // Read first 8KB
        foreach ($default_headers as $field => $regex) {
            if (preg_match('/^[ \t\/*#@]*' . preg_quote($regex, '/') . ':(.*)$/mi', $file_content, $match) && $match[1]) {
                $plugin_data[$field] = trim($match[1]);
            } else {
                $plugin_data[$field] = '';
            }
        }
        return $plugin_data;
    }
}