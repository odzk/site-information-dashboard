<?php
/**
 * Admin interface handler
 */
class SID_Admin {
    
    private $file_scanner;
    private $remote_connector;
    private $download_handler;
    
    public function __construct($file_scanner, $remote_connector, $download_handler) {
        $this->file_scanner = $file_scanner;
        $this->remote_connector = $remote_connector;
        $this->download_handler = $download_handler;
        
        $this->init_hooks();
    }
    
    private function init_hooks() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_action('admin_post_save_site_info_settings', array($this, 'save_settings'));
        add_action('admin_post_test_remote_connection', array($this, 'test_remote_connection'));
        add_action('wp_ajax_get_file_differences', array($this, 'ajax_get_file_differences'));
        add_action('wp_ajax_download_file_list', array($this->download_handler, 'ajax_download_file_list'));
    }
    
    /**
     * Add admin menu items
     */
    public function add_admin_menu() {
        add_menu_page(
            'Site Information',
            'Site Info',
            'manage_options',
            'site-information',
            array($this, 'display_site_info_page'),
            'dashicons-info',
            30
        );
        
        add_submenu_page(
            'site-information',
            'Settings',
            'Settings',
            'manage_options',
            'site-info-settings',
            array($this, 'display_settings_page')
        );
    }
    
    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook) {
        if (strpos($hook, 'site-information') !== false || strpos($hook, 'site-info') !== false) {
            wp_enqueue_script('site-info-admin', SID_PLUGIN_URL . 'assets/admin.js', array('jquery'), SID_VERSION, true);
            wp_enqueue_style('site-info-admin', SID_PLUGIN_URL . 'assets/admin.css', array(), SID_VERSION);
            
            wp_localize_script('site-info-admin', 'siteInfoAjax', array(
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('site_info_nonce')
            ));
        }
    }
    
    /**
     * Display main site information page
     */
    public function display_site_info_page() {
        // Handle refresh and debug requests
        if (isset($_POST['refresh_remote_data']) && wp_verify_nonce($_POST['refresh_nonce'], 'refresh_remote_data')) {
            $this->remote_connector->clear_cache();
            echo '<div class="notice notice-success is-dismissible"><p>Remote data cache cleared. Fresh data will be fetched.</p></div>';
        }
        
        if (isset($_POST['debug_remote_data']) && wp_verify_nonce($_POST['refresh_nonce'], 'refresh_remote_data')) {
            $this->display_remote_debug_info();
        }
        
        include SID_PLUGIN_DIR . 'templates/main-dashboard.php';
    }
    
    /**
     * Display settings page
     */
    public function display_settings_page() {
        $connection_message = get_transient('site_info_connection_message');
        if ($connection_message) {
            delete_transient('site_info_connection_message');
        }
        
        include SID_PLUGIN_DIR . 'templates/settings-page.php';
    }
    
    /**
     * Save settings
     */
    public function save_settings() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['site_info_nonce'], 'site_info_settings_nonce')) {
            wp_die('Unauthorized access');
        }
        
        $remote_url = sanitize_url($_POST['remote_url']);
        $remote_username = sanitize_text_field($_POST['remote_username']);
        $remote_password = sanitize_text_field($_POST['remote_password']);
        $api_enabled = isset($_POST['api_enabled']) ? 1 : 0;
        
        update_option('site_info_remote_url', $remote_url);
        update_option('site_info_remote_username', $remote_username);
        update_option('site_info_remote_password', base64_encode($remote_password));
        update_option('site_info_api_enabled', $api_enabled);
        
        $success_message = 'Settings saved successfully!';
        if ($api_enabled) {
            $success_message .= ' API is now ENABLED - third-party systems can access your site information.';
        } else {
            $success_message .= ' API is DISABLED - external systems cannot access your site data.';
        }
        
        set_transient('site_info_connection_message', array(
            'type' => 'success',
            'message' => $success_message
        ), 30);
        
        wp_redirect(admin_url('admin.php?page=site-info-settings'));
        exit;
    }
    
    /**
     * Test remote connection
     */
    public function test_remote_connection() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['site_info_nonce'], 'site_info_settings_nonce')) {
            wp_die('Unauthorized access');
        }
        
        $remote_url = sanitize_url($_POST['remote_url']);
        $remote_username = sanitize_text_field($_POST['remote_username']);
        $remote_password = sanitize_text_field($_POST['remote_password']);
        
        if (empty($remote_url) || empty($remote_username) || empty($remote_password)) {
            set_transient('site_info_connection_message', array(
                'type' => 'error',
                'message' => 'Please fill in all fields before testing the connection.'
            ), 30);
            wp_redirect(admin_url('admin.php?page=site-info-settings'));
            exit;
        }
        
        $test_result = $this->remote_connector->test_connection($remote_url, $remote_username, $remote_password);
        
        set_transient('site_info_connection_message', array(
            'type' => $test_result['success'] ? 'success' : 'error',
            'message' => $test_result['message']
        ), 30);
        
        wp_redirect(admin_url('admin.php?page=site-info-settings'));
        exit;
    }
    
    /**
     * AJAX handler for getting file differences
     */
    public function ajax_get_file_differences() {
        if (!wp_verify_nonce($_POST['nonce'], 'site_info_nonce') || !current_user_can('manage_options')) {
            wp_die('Unauthorized access');
        }
        
        $folder = sanitize_text_field($_POST['folder']);
        
        if (!in_array($folder, array('plugins', 'themes', 'uploads'))) {
            wp_send_json_error('Invalid folder specified');
        }
        
        try {
            $local_files = $this->file_scanner->get_detailed_file_list($folder);
            $remote_files = $this->remote_connector->get_remote_file_list($folder);
            
            if ($remote_files === false) {
                throw new Exception('Unable to retrieve remote file list. Please ensure the plugin is installed on the remote site.');
            }
            
            $differences = $this->compare_file_lists($local_files, $remote_files);
            wp_send_json_success($differences);
        } catch (Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Compare file lists between local and remote
     */
    private function compare_file_lists($local_files, $remote_files) {
        $site1_only = array();
        $site2_only = array();
        $size_differences = array();
        
        // Find files only in site 1
        foreach ($local_files as $path => $file_info) {
            if (!isset($remote_files[$path])) {
                $site1_only[] = array(
                    'path' => $path,
                    'size' => $file_info['size']
                );
            } elseif ($file_info['size_bytes'] !== $remote_files[$path]['size_bytes']) {
                $size_differences[] = array(
                    'path' => $path,
                    'site1_size' => $file_info['size'],
                    'site2_size' => $remote_files[$path]['size']
                );
            }
        }
        
        // Find files only in site 2
        foreach ($remote_files as $path => $file_info) {
            if (!isset($local_files[$path])) {
                $site2_only[] = array(
                    'path' => $path,
                    'size' => $file_info['size']
                );
            }
        }
        
        // Calculate summary
        $site1_total_size = array_sum(array_column($local_files, 'size_bytes'));
        $site2_total_size = array_sum(array_column($remote_files, 'size_bytes'));
        $total_size_diff = $this->file_scanner->format_bytes(abs($site1_total_size - $site2_total_size));
        
        return array(
            'site1_only' => $site1_only,
            'site2_only' => $site2_only,
            'size_differences' => $size_differences,
            'summary' => array(
                'site1_total' => count($local_files),
                'site2_total' => count($remote_files),
                'site1_only_count' => count($site1_only),
                'site2_only_count' => count($site2_only),
                'size_diff_count' => count($size_differences),
                'total_size_diff' => $total_size_diff
            )
        );
    }
    
    /**
     * Display remote debug information
     */
    private function display_remote_debug_info() {
        echo '<div class="notice notice-info" style="margin-bottom: 20px;"><h3>🔍 Remote Data Debug Information</h3>';
        
        $remote_url = get_option('site_info_remote_url');
        $remote_username = get_option('site_info_remote_username');
        $remote_password = base64_decode(get_option('site_info_remote_password', ''));
        
        if (empty($remote_url) || empty($remote_username) || empty($remote_password)) {
            echo '<p><strong>❌ Remote site not configured.</strong> Go to Settings to configure remote site connection.</p></div>';
            return;
        }
        
        echo '<p><strong>Remote URL:</strong> ' . esc_html($remote_url) . '</p>';
        echo '<p><strong>Username:</strong> ' . esc_html($remote_username) . '</p>';
        
        // Test endpoints
        $debug_info = $this->remote_connector->get_debug_info($remote_url, $remote_username, $remote_password);
        echo '<pre style="background: #f1f1f1; padding: 10px; font-size: 11px;">';
        echo esc_html(implode("\n", $debug_info));
        echo '</pre>';
        
        echo '</div>';
    }
    
    /**
     * Get gathered site information
     */
    public function get_site_info() {
        return array(
            'ip_address' => $this->get_server_ip(),
            'domain_name' => get_site_url(),
            'plugins' => $this->file_scanner->get_folder_info('plugins'),
            'themes' => $this->file_scanner->get_folder_info('themes'),
            'uploads' => $this->file_scanner->get_folder_info('uploads'),
            'database_size' => $this->file_scanner->get_database_size(),
            'wp_version' => get_bloginfo('version'),
            'php_version' => phpversion()
        );
    }
    
    /**
     * Get server IP address
     */
    private function get_server_ip() {
        if (!empty($_SERVER['SERVER_ADDR'])) {
            return $_SERVER['SERVER_ADDR'];
        } elseif (!empty($_SERVER['LOCAL_ADDR'])) {
            return $_SERVER['LOCAL_ADDR'];
        } else {
            $ip = wp_remote_get('https://ipinfo.io/ip');
            if (!is_wp_error($ip) && wp_remote_retrieve_response_code($ip) == 200) {
                return trim(wp_remote_retrieve_body($ip));
            }
            return 'Unable to determine';
        }
    }
}