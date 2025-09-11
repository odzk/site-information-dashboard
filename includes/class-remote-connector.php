<?php
/**
 * Remote site connector
 */
class SID_Remote_Connector {
    
    /**
     * Get remote site information
     */
    public function get_remote_site_info() {
        $remote_url = get_option('site_info_remote_url');
        $remote_username = get_option('site_info_remote_username');
        $remote_password = base64_decode(get_option('site_info_remote_password', ''));
        
        if (empty($remote_url) || empty($remote_username) || empty($remote_password)) {
            return false;
        }
        
        // Check if we have cached data (cache for 5 minutes)
        $cache_key = 'site_info_remote_data_' . md5($remote_url);
        $cached_data = get_transient($cache_key);
        if ($cached_data) {
            return $cached_data;
        }
        
        // Try to get data via custom endpoint
        $endpoint_url = trailingslashit($remote_url) . 'wp-json/site-info/v1/data';
        $response = wp_remote_get($endpoint_url, array(
            'headers' => array(
                'Authorization' => 'Basic ' . base64_encode($remote_username . ':' . $remote_password)
            ),
            'timeout' => 30
        ));
        
        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $data = json_decode(wp_remote_retrieve_body($response), true);
            if ($data && is_array($data)) {
                set_transient($cache_key, $data, 300); // Cache for 5 minutes
                return $data;
            }
        }
        
        // Fallback: Get basic info via standard WordPress API
        $basic_info = $this->get_enhanced_remote_info($remote_url, $remote_username, $remote_password);
        if ($basic_info) {
            set_transient($cache_key, $basic_info, 300); // Cache for 5 minutes
            return $basic_info;
        }
        
        return false;
    }
    
    /**
     * Get remote file list
     */
    public function get_remote_file_list($folder) {
        $remote_url = get_option('site_info_remote_url');
        $remote_username = get_option('site_info_remote_username');
        $remote_password = base64_decode(get_option('site_info_remote_password', ''));
        
        if (empty($remote_url) || empty($remote_username) || empty($remote_password)) {
            return false;
        }
        
        // Try to get file list via custom endpoint
        $endpoint_url = trailingslashit($remote_url) . 'wp-json/site-info/v1/file-list?folder=' . urlencode($folder);
        $response = wp_remote_get($endpoint_url, array(
            'headers' => array(
                'Authorization' => 'Basic ' . base64_encode($remote_username . ':' . $remote_password)
            ),
            'timeout' => 60
        ));
        
        if (is_wp_error($response)) {
            error_log('Site Info Plugin: Remote file list connection error - ' . $response->get_error_message());
            return false;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        if ($response_code === 200) {
            $data = json_decode($response_body, true);
            if ($data && isset($data['files'])) {
                return $data['files'];
            }
        } elseif ($response_code === 404) {
            error_log('Site Info Plugin: file-list endpoint not found (404) - Plugin may not be installed on remote site');
            return false;
        } else {
            error_log('Site Info Plugin: Remote file list HTTP error - ' . $response_code);
            if ($response_body) {
                error_log('Site Info Plugin: Response body - ' . $response_body);
            }
            return false;
        }
        
        return false;
    }
    
    /**
     * Test connection to remote site
     */
    public function test_connection($url, $username, $password) {
        $debug_info = array();
        
        // Step 1: Test basic connectivity
        $debug_info[] = "Testing connection to: " . $url;
        
        // Clean and validate URL
        $url = untrailingslashit($url);
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return array('success' => false, 'message' => 'Invalid URL format.');
        }
        
        // Step 2: Test if site is reachable
        $basic_response = wp_remote_get($url, array('timeout' => 15));
        if (is_wp_error($basic_response)) {
            $debug_info[] = "❌ Site not reachable: " . $basic_response->get_error_message();
            return array(
                'success' => false, 
                'message' => 'Site not reachable. Error: ' . $basic_response->get_error_message()
            );
        }
        
        $debug_info[] = "✅ Site is reachable (HTTP " . wp_remote_retrieve_response_code($basic_response) . ")";
        
        // Step 3: Test WordPress REST API availability
        $api_url = $url . '/wp-json/';
        $api_response = wp_remote_get($api_url, array('timeout' => 15));
        
        if (is_wp_error($api_response)) {
            $debug_info[] = "❌ REST API not accessible: " . $api_response->get_error_message();
        } else {
            $api_code = wp_remote_retrieve_response_code($api_response);
            $debug_info[] = "✅ REST API accessible (HTTP " . $api_code . ")";
            
            $api_body = wp_remote_retrieve_body($api_response);
            $api_data = json_decode($api_body, true);
            if (isset($api_data['namespaces']) && in_array('wp/v2', $api_data['namespaces'])) {
                $debug_info[] = "✅ WordPress v2 API available";
            } else {
                $debug_info[] = "⚠️ WordPress v2 API might not be available";
            }
        }
        
        // Step 4: Test authentication
        $test_urls = array(
            array(
                'url' => $url . '/wp-json/wp/v2/users/me',
                'name' => 'users/me'
            )
        );
        
        foreach ($test_urls as $test_data) {
            $auth_response = wp_remote_get($test_data['url'], array(
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode($username . ':' . $password)
                ),
                'timeout' => 15
            ));
            
            if (is_wp_error($auth_response)) {
                $debug_info[] = "❌ " . $test_data['name'] . ": " . $auth_response->get_error_message();
            } else {
                $auth_code = wp_remote_retrieve_response_code($auth_response);
                $auth_body = wp_remote_retrieve_body($auth_response);
                
                $debug_info[] = "📊 " . $test_data['name'] . ": HTTP " . $auth_code;
                
                if ($auth_code === 200) {
                    $response_data = json_decode($auth_body, true);
                    if (isset($response_data['id'])) {
                        $debug_info[] = "✅ User authenticated successfully (ID: " . $response_data['id'] . ")";
                        return array(
                            'success' => true, 
                            'message' => 'Connection successful!\n\nAuthenticated user ID: ' . $response_data['id'] . '\n\nDebug Info:\n' . implode("\n", $debug_info)
                        );
                    }
                } elseif ($auth_code === 401) {
                    $debug_info[] = "❌ Authentication failed: Invalid credentials";
                    $error_data = json_decode($auth_body, true);
                    if (isset($error_data['code']) && $error_data['code'] === 'rest_not_logged_in') {
                        $debug_info[] = "💡 Suggestion: Try using Application Passwords instead of regular passwords.";
                    }
                }
            }
        }
        
        return array(
            'success' => false,
            'message' => "Authentication failed.\n\n" .
                        "🔍 DIAGNOSIS: The site is accessible but authentication is failing.\n\n" .
                        "🛠️ RECOMMENDED SOLUTIONS:\n" .
                        "1. Try Application Passwords (WordPress 5.6+)\n" .
                        "2. Check for Two-Factor Authentication\n" .
                        "3. Verify user has Administrator privileges\n" .
                        "4. Check security plugins\n\n" .
                        "Debug Info:\n" . implode("\n", $debug_info)
        );
    }
    
    /**
     * Get enhanced remote site info via standard WordPress API
     */
    private function get_enhanced_remote_info($url, $username, $password) {
        $site_info = array(
            'domain_name' => $url,
            'ip_address' => $this->get_remote_site_ip($url),
            'wp_version' => 'N/A',
            'php_version' => 'N/A',
            'plugins' => array('file_count' => 'N/A', 'folder_count' => 'N/A', 'size' => 'N/A'),
            'themes' => array('file_count' => 'N/A', 'folder_count' => 'N/A', 'size' => 'N/A'),
            'uploads' => array('file_count' => 'N/A', 'folder_count' => 'N/A', 'size' => 'N/A'),
            'database_size' => 'N/A'
        );
        
        $auth_header = 'Basic ' . base64_encode($username . ':' . $password);
        
        // Get WordPress version and other basic info
        $wp_response = wp_remote_get(trailingslashit($url) . 'wp-json/', array(
            'headers' => array('Authorization' => $auth_header),
            'timeout' => 15
        ));
        
        if (!is_wp_error($wp_response) && wp_remote_retrieve_response_code($wp_response) === 200) {
            $wp_data = json_decode(wp_remote_retrieve_body($wp_response), true);
            if (isset($wp_data['namespaces']) && in_array('wp/v2', $wp_data['namespaces'])) {
                // Get plugin count
                $plugins_response = wp_remote_get(trailingslashit($url) . 'wp-json/wp/v2/plugins', array(
                    'headers' => array('Authorization' => $auth_header),
                    'timeout' => 15
                ));
                
                if (!is_wp_error($plugins_response) && wp_remote_retrieve_response_code($plugins_response) === 200) {
                    $plugins_data = json_decode(wp_remote_retrieve_body($plugins_response), true);
                    if (is_array($plugins_data)) {
                        $site_info['plugins'] = array(
                            'file_count' => count($plugins_data) . ' plugins',
                            'folder_count' => 'N/A',
                            'size' => 'N/A'
                        );
                    }
                }
                
                // Get theme count
                $themes_response = wp_remote_get(trailingslashit($url) . 'wp-json/wp/v2/themes', array(
                    'headers' => array('Authorization' => $auth_header),
                    'timeout' => 15
                ));
                
                if (!is_wp_error($themes_response) && wp_remote_retrieve_response_code($themes_response) === 200) {
                    $themes_data = json_decode(wp_remote_retrieve_body($themes_response), true);
                    if (is_array($themes_data)) {
                        $site_info['themes'] = array(
                            'file_count' => count($themes_data) . ' themes',
                            'folder_count' => 'N/A',
                            'size' => 'N/A'
                        );
                    }
                }
            }
        }
        
        return $site_info;
    }
    
    /**
     * Get remote site IP address
     */
    private function get_remote_site_ip($url) {
        $domain = parse_url($url, PHP_URL_HOST);
        if ($domain) {
            $ip = gethostbyname($domain);
            if ($ip !== $domain) {
                return $ip;
            }
        }
        return 'N/A';
    }
    
    /**
     * Clear remote site data cache
     */
    public function clear_cache() {
        $remote_url = get_option('site_info_remote_url');
        if ($remote_url) {
            $cache_key = 'site_info_remote_data_' . md5($remote_url);
            delete_transient($cache_key);
        }
    }
    
    /**
     * Check if we can compare files (plugin installed on remote site)
     */
    public function can_compare_files($site2_info) {
        return isset($site2_info['file_lists']) || 
               (isset($site2_info['plugins']['file_count']) && 
                is_numeric(str_replace(',', '', $site2_info['plugins']['file_count'])));
    }
    
    /**
     * Get debug information
     */
    public function get_debug_info($url, $username, $password) {
        $debug_info = array();
        
        // Test custom endpoint
        $endpoint_url = trailingslashit($url) . 'wp-json/site-info/v1/data';
        $debug_info[] = "Testing custom endpoint: " . $endpoint_url;
        
        $response = wp_remote_get($endpoint_url, array(
            'headers' => array(
                'Authorization' => 'Basic ' . base64_encode($username . ':' . $password)
            ),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            $debug_info[] = "❌ Custom endpoint failed: " . $response->get_error_message();
        } else {
            $code = wp_remote_retrieve_response_code($response);
            $debug_info[] = "📊 Custom endpoint response: HTTP " . $code;
            
            if ($code === 200) {
                $data = json_decode(wp_remote_retrieve_body($response), true);
                if ($data) {
                    $debug_info[] = "✅ Custom endpoint working! Got complete site data.";
                } else {
                    $debug_info[] = "⚠️ Custom endpoint returned invalid JSON";
                }
            } elseif ($code === 404) {
                $debug_info[] = "⚠️ Custom endpoint not found. Plugin not installed on remote site.";
            } else {
                $debug_info[] = "❌ Custom endpoint error: HTTP " . $code;
            }
        }
        
        return $debug_info;
    }
}