<?php
/**
 * Plugin Name: Site Information Dashboard
 * Plugin URI: https://cloudfire.co
 * Description: Displays comprehensive site information including IP address, domain, file counts, folder sizes, and database size.
 * Version: 1.1.0
 * Author: Odysseus Ambut
 * License: GPL v2 or later
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('SID_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SID_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SID_VERSION', '1.1.0');

// Autoloader for plugin classes
spl_autoload_register(function ($class) {
    if (strpos($class, 'SID_') === 0) {
        $file = SID_PLUGIN_DIR . 'includes/class-' . strtolower(str_replace('_', '-', substr($class, 4))) . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
    }
});

// Load required files
require_once SID_PLUGIN_DIR . 'includes/class-admin.php';
require_once SID_PLUGIN_DIR . 'includes/class-file-scanner.php';
require_once SID_PLUGIN_DIR . 'includes/class-remote-connector.php';
require_once SID_PLUGIN_DIR . 'includes/class-rest-api.php';
require_once SID_PLUGIN_DIR . 'includes/class-download-handler.php';

/**
 * Main plugin class
 */
class SiteInformationDashboard {
    
    private $admin;
    private $file_scanner;
    private $remote_connector;
    private $rest_api;
    private $download_handler;
    
    public function __construct() {
        $this->init_components();
        $this->init_hooks();
    }
    
    /**
     * Initialize plugin components
     */
    private function init_components() {
        $this->file_scanner = new SID_File_Scanner();
        $this->remote_connector = new SID_Remote_Connector();
        $this->rest_api = new SID_Rest_API($this->file_scanner, $this->remote_connector);
        $this->download_handler = new SID_Download_Handler($this->file_scanner, $this->remote_connector);
        $this->admin = new SID_Admin($this->file_scanner, $this->remote_connector, $this->download_handler);
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        // Add any activation tasks here
        flush_rewrite_rules();
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Add any deactivation cleanup here
        flush_rewrite_rules();
    }
}

// Initialize the plugin
new SiteInformationDashboard();