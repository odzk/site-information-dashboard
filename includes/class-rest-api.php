<?php
/**
 * REST API endpoints handler
 */
class SID_Rest_API {
    
    private $file_scanner;
    private $remote_connector;
    
    public function __construct($file_scanner, $remote_connector) {
        $this->file_scanner = $file_scanner;
        $this->remote_connector = $remote_connector;
        
        add_action('rest_api_init', array($this, 'register_endpoints'));
    }
    
    /**
     * Register REST API endpoints
     */
    public function register_endpoints() {
        register_rest_route('site-info/v1', '/data', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_site_info'),
            'permission_callback' => array($this, 'check_permissions')
        ));
        
        register_rest_route('site-info/v1', '/file-list', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_file_list'),
            'permission_callback' => array($this, 'check_permissions'),
            'args' => array(
                'folder' => array(
                    'required' => true,
                    'validate_callback' => function($param, $request, $key) {
                        return in_array($param, array('plugins', 'themes', 'uploads'));
                    }
                )
            )
        ));
    }
    
    /**
     * REST API permission check
     */
    public function check_permissions() {
        // First check if API is enabled
        if (!get_option('site_info_api_enabled', 0)) {
            return new WP_Error(
                'api_disabled', 
                'Site Information API is disabled. Enable it in the plugin settings to allow third-party access.', 
                array('status' => 403)
            );
        }
        
        // Then check user permissions
        return current_user_can('manage_options');
    }
    
    /**
     * REST API endpoint to get site information
     */
    public function get_site_info($request) {
        $site_info = array(
            'ip_address' => $this->get_server_ip(),
            'domain_name' => get_site_url(),
            'plugins' => $this->file_scanner->get_folder_info('plugins'),
            'themes' => $this->file_scanner->get_folder_info('themes'),
            'uploads' => $this->file_scanner->get_folder_info('uploads'),
            'database_size' => $this->file_scanner->get_database_size(),
            'wp_version' => get_bloginfo('version'),
            'php_version' => phpversion()
        );
        
        return rest_ensure_response($site_info);
    }
    
    /**
     * REST API endpoint to get file list
     */
    public function get_file_list($request) {
        $folder = $request->get_param('folder');
        $files = $this->file_scanner->get_detailed_file_list($folder);
        
        return rest_ensure_response(array(
            'folder' => $folder,
            'files' => $files,
            'count' => count($files)
        ));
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