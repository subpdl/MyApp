<?php

class SettingsRepository
{
    private $conn;

    public function __construct(mysqli $db_connection)
    {
        $this->conn = $db_connection;
    }

    /**
     * Defines all default settings for the application.
     * @return array
     */
    private function getDefaultSettings(): array
    {
        return [
            // Shop Information
            'shop_name' => ['setting_name' => 'Shop Name', 'setting_value' => 'PC Parts Nepal', 'description' => 'The official name of your shop.'],
            'shop_address' => ['setting_name' => 'Shop Address', 'setting_value' => 'Putalisadak, Kathmandu, Nepal', 'description' => 'The physical address of your shop.'],
            'shop_pan' => ['setting_name' => 'PAN/VAT Number', 'setting_value' => '600123456', 'description' => 'Your business Permanent Account Number.'],
            'shop_contact' => ['setting_name' => 'Shop Contact', 'setting_value' => '9800000000, 01-4444111', 'description' => 'Contact phone number(s) for the shop.'],
            'shop_email' => ['setting_name' => 'Shop Email', 'setting_value' => 'contact@pcparts.com.np', 'description' => 'Official email for customer correspondence.'],

            // Financial Settings
            'currency_symbol' => ['setting_name' => 'Currency Symbol', 'setting_value' => 'Rs.', 'description' => 'The symbol for your currency (e.g., Rs., $).'],
            'default_tax_rate' => ['setting_name' => 'Default Tax Rate (%)', 'setting_value' => '13', 'description' => 'The default VAT/tax rate to apply to sales.'],
            'max_discount_percentage' => ['setting_name' => 'Max Discount (%)', 'setting_value' => '15', 'description' => 'The maximum discount percentage a user can give on the sales page.'],
            'use_nepali_currency_format' => ['setting_name' => 'Use Nepali Currency Format', 'setting_value' => 'yes', 'description' => 'Display prices in Lakh/Crore style (e.g., 1,00,000).'],

            // Invoice Settings
            'invoice_footer_text' => ['setting_name' => 'Invoice Footer Text', 'setting_value' => 'Thank you for your business! Goods once sold will not be returned.', 'description' => 'Text to display at the bottom of each invoice.'],
            'include_logo_on_invoice' => ['setting_name' => 'Include Logo on Invoice', 'setting_value' => 'no', 'description' => 'Show the shop logo on generated PDF invoices (requires logo upload).'],

            // Application Defaults
            'shop_title' => ['setting_name' => 'Application Title', 'setting_value' => 'PC Parts Management', 'description' => 'The title shown in the browser tab.'],
            'pagination_limit' => ['setting_name' => 'Items Per Page', 'setting_value' => '20', 'description' => 'Default number of items to show on paginated lists.'],
            'low_stock_threshold' => ['setting_name' => 'Low Stock Threshold', 'setting_value' => '5', 'description' => 'Products with quantity at or below this value will trigger an alert.'],
            'default_customer_id' => ['setting_name' => 'Default Customer ID', 'setting_value' => '1', 'description' => 'The ID for the default "Walk-in" customer.'],
            'use_nepali_numerals' => ['setting_name' => 'Use Nepali Numerals', 'setting_value' => 'yes', 'description' => 'Display numbers in Nepali (०-९) where applicable.'],

            // Appearance
            'application_theme' => ['setting_name' => 'Application Theme', 'setting_value' => 'Default Blue', 'description' => 'The overall color scheme for the application.'],
            'application_layout' => ['setting_name' => 'Application Layout', 'setting_value' => 'Standard', 'description' => 'Choose the overall UI layout for the application.'],
            'font_body' => ['setting_name' => 'Body Font', 'setting_value' => 'Inter', 'description' => 'The main font used for text content.'],
            'font_heading' => ['setting_name' => 'Heading Font', 'setting_value' => 'Montserrat', 'description' => 'The font used for titles and headings.'],

            // Security
            'session_timeout' => ['setting_name' => 'Session Timeout (minutes)', 'setting_value' => '60', 'description' => 'Automatically log out users after this period of inactivity.'],
        ];
    }

    /**
     * Ensures all default settings exist in the database.
     */
    private function ensureDefaultSettingsExist()
    {
        $default_settings = $this->getDefaultSettings();
        $existing_settings_result = $this->conn->query("SELECT setting_key FROM settings");
        $existing_keys = array_column($existing_settings_result->fetch_all(MYSQLI_ASSOC), 'setting_key');

        $stmt = $this->conn->prepare("INSERT INTO settings (setting_key, setting_name, setting_value, description) VALUES (?, ?, ?, ?)");

        foreach ($default_settings as $key => $values) {
            if (!in_array($key, $existing_keys)) {
                $stmt->bind_param("ssss", $key, $values['setting_name'], $values['setting_value'], $values['description']);
                $stmt->execute();
            }
        }
    }

    /**
     * Fetch all settings from the database.
     * @return array An associative array of all settings.
     */
    public function findAll(): array
    {
        $result = $this->conn->query("SELECT setting_key, setting_name, setting_value, description FROM settings ORDER BY setting_key");
        $this->ensureDefaultSettingsExist();
        // Re-fetch after ensuring defaults exist
        $result = $this->conn->query("SELECT * FROM settings ORDER BY setting_name ASC");
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Save multiple settings at once.
     * @param array $settings An associative array of ['setting_key' => 'setting_value'].
     * @return bool
     * @throws Exception
     */
    public function save(array $settings): bool
    {
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("UPDATE settings SET setting_value = ? WHERE setting_key = ?");

            foreach ($settings as $key => $value) {
                // You can add more robust validation here if needed
                if ($stmt->bind_param("ss", $value, $key) === false) {
                    throw new Exception("Binding parameters failed for key: {$key}");
                }
                if ($stmt->execute() === false) {
                    throw new Exception("Execution failed for key: {$key}");
                }
            }

            $this->conn->commit();
            return true;
        } catch (Exception $e) {
            $this->conn->rollback();
            throw $e; // Re-throw the exception to be handled by the caller
        }
    }
}
?>