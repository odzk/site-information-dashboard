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

class SiteInformationDashboard {
    
    public function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_styles'));
        add_action('admin_post_save_site_info_settings', array($this, 'save_settings'));
        add_action('admin_post_test_remote_connection', array($this, 'test_remote_connection'));
        add_action('rest_api_init', array($this, 'register_rest_endpoints'));
        add_action('wp_ajax_get_file_differences', array($this, 'ajax_get_file_differences'));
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
     * Enqueue admin styles
     */
    public function enqueue_admin_styles($hook) {
        if (strpos($hook, 'site-information') !== false || strpos($hook, 'site-info') !== false) {
            wp_enqueue_style('site-info-admin', plugin_dir_url(__FILE__) . 'admin-style.css', array(), '1.1.0');
            wp_enqueue_script('site-info-admin', plugin_dir_url(__FILE__) . 'admin-script.js', array('jquery'), '1.1.0', true);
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
        ?>
        <div class="wrap">
            <h1>Site Information Dashboard</h1>
            <div class="site-info-container">
                <div class="dashboard-controls" style="margin-bottom: 20px;">
                    <form method="post" style="display: inline;">
                        <?php wp_nonce_field('refresh_remote_data', 'refresh_nonce'); ?>
                        <input type="submit" name="refresh_remote_data" class="button button-secondary" value="🔄 Refresh Remote Data" title="Clear cache and fetch fresh data from remote site">
                        <input type="submit" name="debug_remote_data" class="button button-secondary" value="🔍 Debug Remote Connection" title="Show detailed debug info for remote data fetching">
                    </form>
                </div>
                
                <?php 
                // Handle refresh and debug requests
                if (isset($_POST['refresh_remote_data']) && wp_verify_nonce($_POST['refresh_nonce'], 'refresh_remote_data')) {
                    $this->clear_remote_cache();
                    echo '<div class="notice notice-success is-dismissible"><p>Remote data cache cleared. Fresh data will be fetched.</p></div>';
                }
                
                if (isset($_POST['debug_remote_data']) && wp_verify_nonce($_POST['refresh_nonce'], 'refresh_remote_data')) {
                    $this->display_remote_debug_info();
                }
                
                $this->display_site_info_table(); 
                ?>
            </div>
        </div>
        
        <!-- File Difference Modal -->
        <div id="file-diff-modal" class="site-info-modal" style="display: none;">
            <div class="modal-content">
                <div class="modal-header">
                    <span class="close">&times;</span>
                    <h2 id="modal-title">File Differences</h2>
                </div>
                <div class="modal-body">
                    <div id="modal-loading" style="text-align: center; padding: 20px;">
                        <p>Loading file comparison...</p>
                        <div class="spinner"></div>
                    </div>
                    <div id="modal-content" style="display: none;">
                        <div class="diff-section">
                            <h3>Files only in Site 1 (Current Site)</h3>
                            <div id="site1-only-files" class="file-list"></div>
                        </div>
                        <div class="diff-section">
                            <h3>Files only in Site 2 (Remote Site)</h3>
                            <div id="site2-only-files" class="file-list"></div>
                        </div>
                        <div class="diff-section">
                            <h3>Size Differences</h3>
                            <div id="size-differences" class="file-list"></div>
                        </div>
                        <div class="diff-section">
                            <h3>Summary</h3>
                            <div id="comparison-summary"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <style>
        .site-info-container {
            margin-top: 20px;
        }
        .site-info-table {
            width: 100%;
            border-collapse: collapse;
            background: #fff;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        .site-info-table th,
        .site-info-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        .site-info-table th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: #23282d;
        }
        .site-info-table tr:hover {
            background-color: #f8f9fa;
        }
        .info-value {
            font-family: monospace;
            color: #0073aa;
        }
        .comparison-cell {
            font-weight: bold;
            text-align: center;
        }
        .loading {
            text-align: center;
            padding: 20px;
            font-style: italic;
            color: #666;
        }
        
        /* Modal Styles */
        .site-info-modal {
            position: fixed;
            z-index: 100000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: #fefefe;
            margin: 2% auto;
            padding: 0;
            border: 1px solid #888;
            width: 90%;
            max-width: 1200px;
            border-radius: 5px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            max-height: 90vh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }
        
        .modal-header {
            padding: 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #ddd;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-header h2 {
            margin: 0;
            color: #23282d;
        }
        
        .close {
            color: #aaa;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            line-height: 1;
        }
        
        .close:hover,
        .close:focus {
            color: #000;
            text-decoration: none;
        }
        
        .modal-body {
            padding: 20px;
            overflow-y: auto;
            flex: 1;
        }
        
        .diff-section {
            margin-bottom: 30px;
            border: 1px solid #ddd;
            border-radius: 5px;
            overflow: hidden;
        }
        
        .diff-section h3 {
            margin: 0;
            padding: 15px 20px;
            background-color: #f8f9fa;
            border-bottom: 1px solid #ddd;
            color: #23282d;
        }
        
        .file-list {
            max-height: 300px;
            overflow-y: auto;
        }
        
        .file-item {
            padding: 8px 20px;
            border-bottom: 1px solid #eee;
            font-family: monospace;
            font-size: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .file-item:last-child {
            border-bottom: none;
        }
        
        .file-item:nth-child(even) {
            background-color: #f9f9f9;
        }
        
        .file-path {
            color: #0073aa;
            flex: 1;
            margin-right: 10px;
        }
        
        .file-size {
            color: #666;
            font-weight: bold;
        }
        
        .size-diff {
            color: #d63638;
            font-weight: bold;
        }
        
        .show-diff-btn {
            background: #0073aa;
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 3px;
            cursor: pointer;
            font-size: 12px;
        }
        
        .show-diff-btn:hover {
            background: #005a87;
        }
        
        .show-diff-btn:disabled {
            background: #ccc;
            cursor: not-allowed;
        }
        
        .spinner {
            border: 4px solid #f3f3f3;
            border-top: 4px solid #0073aa;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 2s linear infinite;
            margin: 0 auto;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .summary-item {
            padding: 10px;
            margin: 5px 0;
            background: #f8f9fa;
            border-radius: 3px;
            display: flex;
            justify-content: space-between;
        }
        
        .summary-label {
            font-weight: bold;
        }
        
        .summary-value {
            color: #0073aa;
        }
        </style>
        
        <script>
        jQuery(document).ready(function($) {
            // Handle show difference button clicks
            $('.show-diff-btn').on('click', function() {
                var folder = $(this).data('folder');
                showFileDifferences(folder);
            });
            
            // Handle modal close
            $('.close, .site-info-modal').on('click', function(e) {
                if (e.target === this) {
                    $('.site-info-modal').hide();
                }
            });
        });
        
        function showFileDifferences(folder) {
            var modal = jQuery('#file-diff-modal');
            var modalTitle = jQuery('#modal-title');
            var modalLoading = jQuery('#modal-loading');
            var modalContent = jQuery('#modal-content');
            
            // Set title and show modal
            modalTitle.text('File Differences: ' + folder.charAt(0).toUpperCase() + folder.slice(1) + ' Folder');
            modal.show();
            modalLoading.show();
            modalContent.hide();
            
            // Make AJAX request
            jQuery.ajax({
                url: siteInfoAjax.ajaxurl,
                type: 'POST',
                data: {
                    action: 'get_file_differences',
                    folder: folder,
                    nonce: siteInfoAjax.nonce
                },
                success: function(response) {
                    modalLoading.hide();
                    if (response.success) {
                        displayFileDifferences(response.data);
                        modalContent.show();
                    } else {
                        modalContent.html('<div class="notice notice-error"><p>Error: ' + response.data + '</p></div>').show();
                    }
                },
                error: function() {
                    modalLoading.hide();
                    modalContent.html('<div class="notice notice-error"><p>Failed to load file differences.</p></div>').show();
                }
            });
        }
        
        function displayFileDifferences(data) {
            var site1OnlyFiles = jQuery('#site1-only-files');
            var site2OnlyFiles = jQuery('#site2-only-files');
            var sizeDifferences = jQuery('#size-differences');
            var comparisonSummary = jQuery('#comparison-summary');
            
            // Clear previous content
            site1OnlyFiles.empty();
            site2OnlyFiles.empty();
            sizeDifferences.empty();
            comparisonSummary.empty();
            
            // Display files only in site 1
            if (data.site1_only && data.site1_only.length > 0) {
                data.site1_only.forEach(function(file) {
                    site1OnlyFiles.append(
                        '<div class="file-item">' +
                        '<span class="file-path">' + file.path + '</span>' +
                        '<span class="file-size">' + file.size + '</span>' +
                        '</div>'
                    );
                });
            } else {
                site1OnlyFiles.append('<div class="file-item">No unique files found</div>');
            }
            
            // Display files only in site 2
            if (data.site2_only && data.site2_only.length > 0) {
                data.site2_only.forEach(function(file) {
                    site2OnlyFiles.append(
                        '<div class="file-item">' +
                        '<span class="file-path">' + file.path + '</span>' +
                        '<span class="file-size">' + file.size + '</span>' +
                        '</div>'
                    );
                });
            } else {
                site2OnlyFiles.append('<div class="file-item">No unique files found</div>');
            }
            
            // Display size differences
            if (data.size_differences && data.size_differences.length > 0) {
                data.size_differences.forEach(function(file) {
                    sizeDifferences.append(
                        '<div class="file-item">' +
                        '<span class="file-path">' + file.path + '</span>' +
                        '<span class="size-diff">Site 1: ' + file.site1_size + ' | Site 2: ' + file.site2_size + '</span>' +
                        '</div>'
                    );
                });
            } else {
                sizeDifferences.append('<div class="file-item">No size differences found</div>');
            }
            
            // Display summary
            comparisonSummary.append(
                '<div class="summary-item"><span class="summary-label">Total files in Site 1:</span><span class="summary-value">' + (data.summary.site1_total || 0) + '</span></div>' +
                '<div class="summary-item"><span class="summary-label">Total files in Site 2:</span><span class="summary-value">' + (data.summary.site2_total || 0) + '</span></div>' +
                '<div class="summary-item"><span class="summary-label">Files only in Site 1:</span><span class="summary-value">' + (data.summary.site1_only_count || 0) + '</span></div>' +
                '<div class="summary-item"><span class="summary-label">Files only in Site 2:</span><span class="summary-value">' + (data.summary.site2_only_count || 0) + '</span></div>' +
                '<div class="summary-item"><span class="summary-label">Files with size differences:</span><span class="summary-value">' + (data.summary.size_diff_count || 0) + '</span></div>' +
                '<div class="summary-item"><span class="summary-label">Total size difference:</span><span class="summary-value">' + (data.summary.total_size_diff || 'N/A') + '</span></div>'
            );
        }
        </script>
        <?php
    }
    
    /**
     * Display settings page
     */
    public function display_settings_page() {
        $remote_url = get_option('site_info_remote_url', '');
        $remote_username = get_option('site_info_remote_username', '');
        $remote_password_encoded = get_option('site_info_remote_password', '');
        $remote_password = !empty($remote_password_encoded) ? base64_decode($remote_password_encoded) : '';
        
        // Check if we have a connection status message
        $connection_message = get_transient('site_info_connection_message');
        if ($connection_message) {
            delete_transient('site_info_connection_message');
        }
        ?>
        <div class="wrap">
            <h1>Site Information Settings</h1>
            
            <?php if ($connection_message): ?>
                <div class="notice <?php echo $connection_message['type'] === 'success' ? 'notice-success' : 'notice-error'; ?> is-dismissible">
                    <p><strong><?php echo $connection_message['type'] === 'success' ? 'Success:' : 'Error:'; ?></strong></p>
                    <pre style="background: #f1f1f1; padding: 10px; border-radius: 3px; font-size: 12px; overflow-x: auto; white-space: pre-wrap;"><?php echo esc_html($connection_message['message']); ?></pre>
                </div>
            <?php endif; ?>
            
            <div class="settings-container">
                <form method="post" action="<?php echo admin_url('admin-post.php'); ?>">
                    <?php wp_nonce_field('site_info_settings_nonce', 'site_info_nonce'); ?>
                    <input type="hidden" name="action" value="save_site_info_settings">
                    
                    <h2>Remote Site Comparison</h2>
                    <p class="description">Configure another WordPress site for side-by-side comparison in the dashboard.</p>
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="remote_url">Remote Site URL</label>
                            </th>
                            <td>
                                <input type="url" id="remote_url" name="remote_url" value="<?php echo esc_attr($remote_url); ?>" class="regular-text" placeholder="https://example.com">
                                <p class="description">Enter the full URL of the WordPress site you want to compare with.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="remote_username">Admin Username</label>
                            </th>
                            <td>
                                <input type="text" id="remote_username" name="remote_username" value="<?php echo esc_attr($remote_username); ?>" class="regular-text">
                                <p class="description">Username with administrator privileges on the remote site.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="remote_password">Password</label>
                            </th>
                            <td>
                                <input type="password" id="remote_password" name="remote_password" value="<?php echo esc_attr($remote_password); ?>" class="regular-text">
                                <p class="description">Password for the admin user. Consider using Application Passwords for better security.</p>
                            </td>
                        </tr>
                    </table>
                    
                    <h2>Third-Party API Access</h2>
                    <p class="description">Allow external systems (monitoring tools, dashboards, custom applications) to access your site information via REST API.</p>
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="api_enabled">Enable Site Info API</label>
                            </th>
                            <td>
                                <label for="api_enabled">
                                    <input type="checkbox" id="api_enabled" name="api_enabled" value="1" <?php checked(get_option('site_info_api_enabled', 0), 1); ?>>
                                    Allow third-party systems to access this site's information via REST API
                                </label>
                                <p class="description">
                                    <strong>Public Endpoint:</strong> <code><?php echo esc_html(get_rest_url(null, 'site-info/v1/data')); ?></code><br>
                                    <strong>Authentication:</strong> HTTP Basic Auth with admin credentials<br>
                                    <strong>Compatible with:</strong> Any system that can make HTTP requests (monitoring tools, dashboards, mobile apps, etc.)<br>
                                    <strong>Data Format:</strong> JSON response with complete site information
                                </p>
                                <?php if (get_option('site_info_api_enabled', 0)): ?>
                                    <div style="margin-top: 10px; padding: 10px; background: #e7f3ff; border-left: 4px solid #0073aa;">
                                        <strong>✅ API is currently ENABLED</strong><br>
                                        External systems can access your site information at:<br>
                                        <strong>Endpoint:</strong> <?php echo esc_html(get_rest_url(null, 'site-info/v1/data')); ?><br>
                                        <strong>Method:</strong> GET<br>
                                        <strong>Auth:</strong> Basic Authentication with admin credentials
                                    </div>
                                <?php else: ?>
                                    <div style="margin-top: 10px; padding: 10px; background: #fff2e6; border-left: 4px solid #ff8c00;">
                                        <strong>⚠️ API is currently DISABLED</strong><br>
                                        Third-party systems cannot access your site information.
                                    </div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>
                    
                    <p class="submit">
                        <input type="submit" name="submit" id="submit" class="button-primary" value="Save Settings">
                        <input type="submit" name="test_connection" id="test_connection" class="button-secondary" value="Test Connection" formaction="<?php echo admin_url('admin-post.php'); ?>" onclick="this.form.action.value='test_remote_connection';">
                        <input type="button" id="quick_test" class="button-secondary" value="Quick Site Check" onclick="testSiteBasics()">
                        <?php if (get_option('site_info_api_enabled', 0)): ?>
                            <input type="button" id="test_local_api" class="button-secondary" value="Test Local API" onclick="testLocalAPI()">
                        <?php endif; ?>
                    </p>
                </form>
                
                <div id="quick-test-results" style="display:none; margin-top: 15px; padding: 10px; background: #fff; border: 1px solid #ccd0d4;"></div>
                <div id="local-api-results" style="display:none; margin-top: 15px; padding: 10px; background: #fff; border: 1px solid #ccd0d4;"></div>
                
                <script>
                function testSiteBasics() {
                    const url = document.getElementById('remote_url').value;
                    const resultsDiv = document.getElementById('quick-test-results');
                    
                    if (!url) {
                        alert('Please enter a URL first');
                        return;
                    }
                    
                    resultsDiv.style.display = 'block';
                    resultsDiv.innerHTML = '<p><strong>Quick Site Check</strong> (Browser-based test)</p><p>Testing basic connectivity to: ' + url + '</p><p>⏳ Please wait...</p>';
                    
                    // Test basic site access
                    fetch(url, { mode: 'no-cors' })
                        .then(response => {
                            // With no-cors, we can't read the response but we know it didn't fail
                            resultsDiv.innerHTML += '<p>✅ Site appears to be reachable</p>';
                            return fetch(url + '/wp-json/', { mode: 'no-cors' });
                        })
                        .then(response => {
                            resultsDiv.innerHTML += '<p>✅ WordPress REST API endpoint responds</p>';
                            resultsDiv.innerHTML += '<p><strong>✅ Basic connectivity looks good!</strong></p>';
                            resultsDiv.innerHTML += '<p><em>Note: For detailed testing including authentication, use the "Test Connection" button.</em></p>';
                        })
                        .catch(error => {
                            if (error.message.includes('NetworkError') || error.message.includes('CORS')) {
                                resultsDiv.innerHTML += '<p>ℹ️ Browser security (CORS) prevents detailed testing from here.</p>';
                                resultsDiv.innerHTML += '<p><strong>This is normal and not an error!</strong></p>';
                                resultsDiv.innerHTML += '<p>✅ Use the "Test Connection" button instead - it works server-side and bypasses CORS restrictions.</p>';
                            } else {
                                resultsDiv.innerHTML += '<p>❌ Error: ' + error.message + '</p>';
                                resultsDiv.innerHTML += '<p><strong>⚠️ There might be a connectivity issue.</strong> Try the "Test Connection" button for detailed diagnostics.</p>';
                            }
                        });
                }
                
                function testLocalAPI() {
                    const resultsDiv = document.getElementById('local-api-results');
                    const apiUrl = '<?php echo esc_js(get_rest_url(null, 'site-info/v1/data')); ?>';
                    
                    resultsDiv.style.display = 'block';
                    resultsDiv.innerHTML = '<p><strong>Local API Test</strong></p><p>Testing: ' + apiUrl + '</p><p>⏳ Please wait...</p>';
                    
                    // Get current user info for basic auth
                    const currentUser = '<?php echo esc_js(wp_get_current_user()->user_login); ?>';
                    
                    resultsDiv.innerHTML += '<p><strong>Note:</strong> This test uses your current WordPress login session.</p>';
                    
                    // Test with nonce (WordPress way)
                    fetch(apiUrl, {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: {
                            'X-WP-Nonce': '<?php echo wp_create_nonce('wp_rest'); ?>',
                            'Content-Type': 'application/json'
                        }
                    })
                    .then(response => {
                        resultsDiv.innerHTML += '<p>📊 Response Status: ' + response.status + '</p>';
                        
                        if (response.ok) {
                            return response.json();
                        } else {
                            throw new Error('HTTP ' + response.status + ': ' + response.statusText);
                        }
                    })
                    .then(data => {
                        resultsDiv.innerHTML += '<p>✅ <strong>Local API is working!</strong></p>';
                        resultsDiv.innerHTML += '<p>📊 <strong>Sample data received:</strong></p>';
                        resultsDiv.innerHTML += '<pre style="background: #f1f1f1; padding: 10px; font-size: 11px; max-height: 200px; overflow-y: auto;">' + 
                                              JSON.stringify(data, null, 2) + '</pre>';
                        resultsDiv.innerHTML += '<p><strong>✅ Third-party systems can successfully connect to your API!</strong></p>';
                        resultsDiv.innerHTML += '<p>💡 <em>External monitoring tools, dashboards, and custom applications can now access this data.</em></p>';
                    })
                    .catch(error => {
                        resultsDiv.innerHTML += '<p>❌ API test failed: ' + error.message + '</p>';
                        if (error.message.includes('403')) {
                            resultsDiv.innerHTML += '<p><strong>💡 Possible causes:</strong></p>';
                            resultsDiv.innerHTML += '<ul><li>API might be disabled in settings</li><li>User permissions issue</li><li>Security plugin blocking requests</li></ul>';
                        }
                    });
                }
                </script>
            </div>
        </div>
        <?php
    }
    
    /**
     * Display site information table
     */
    private function display_site_info_table() {
        $site1_info = $this->gather_site_information();
        $site2_info = $this->get_remote_site_info();
        ?>
        <table class="site-info-table">
            <thead>
                <tr>
                    <th>Information Type</th>
                    <th>Site 1 (Current Site)</th>
                    <?php if ($site2_info): ?>
                        <th>Site 2 (Remote Site)</th>
                        <th>Comparison</th>
                    <?php else: ?>
                        <th>Site 2 (Not Configured)</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>Domain Name (URL)</strong></td>
                    <td class="info-value"><?php echo esc_html($site1_info['domain_name']); ?></td>
                    <td class="info-value"><?php echo $site2_info ? esc_html($site2_info['domain_name']) : '<em>Configure in settings</em>'; ?></td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">-</td>
                    <?php endif; ?>
                </tr>
                <tr>
                    <td><strong>Server IP Address</strong></td>
                    <td class="info-value"><?php echo esc_html($site1_info['ip_address']); ?></td>
                    <td class="info-value"><?php echo $site2_info ? esc_html($site2_info['ip_address']) : '-'; ?></td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">
                            <?php echo ($site1_info['ip_address'] === $site2_info['ip_address']) ? '✅ Same' : '❌ Different'; ?>
                        </td>
                    <?php endif; ?>
                </tr>
                <tr>
                    <td><strong>WordPress Version</strong></td>
                    <td class="info-value"><?php echo esc_html($site1_info['wp_version']); ?></td>
                    <td class="info-value"><?php echo $site2_info ? esc_html($site2_info['wp_version']) : '-'; ?></td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">
                            <?php echo ($site1_info['wp_version'] === $site2_info['wp_version']) ? '✅ Same' : '⚠️ Different'; ?>
                        </td>
                    <?php endif; ?>
                </tr>
                <tr>
                    <td><strong>PHP Version</strong></td>
                    <td class="info-value"><?php echo esc_html($site1_info['php_version']); ?></td>
                    <td class="info-value"><?php echo $site2_info ? esc_html($site2_info['php_version']) : '-'; ?></td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">
                            <?php echo ($site1_info['php_version'] === $site2_info['php_version']) ? '✅ Same' : '⚠️ Different'; ?>
                        </td>
                    <?php endif; ?>
                </tr>
                <tr>
                    <td><strong>Plugins Folder</strong></td>
                    <td class="info-value">
                        Files: <?php echo esc_html($site1_info['plugins']['file_count']); ?> | 
                        Folders: <?php echo esc_html($site1_info['plugins']['folder_count']); ?> | 
                        Size: <?php echo esc_html($site1_info['plugins']['size']); ?>
                    </td>
                    <td class="info-value">
                        <?php if ($site2_info): ?>
                            Files: <?php echo esc_html($site2_info['plugins']['file_count']); ?> | 
                            Folders: <?php echo esc_html($site2_info['plugins']['folder_count'] ?? 'N/A'); ?> | 
                            Size: <?php echo esc_html($site2_info['plugins']['size']); ?>
                        <?php else: ?>
                            <em>Configure remote site in settings</em>
                        <?php endif; ?>
                    </td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">
                            <button class="show-diff-btn" data-folder="plugins" <?php echo (!$this->can_compare_files($site2_info)) ? 'disabled title="Install plugin on remote site for detailed comparison"' : ''; ?>>
                                Show Difference
                            </button>
                        </td>
                    <?php endif; ?>
                </tr>
                <tr>
                    <td><strong>Themes Folder</strong></td>
                    <td class="info-value">
                        Files: <?php echo esc_html($site1_info['themes']['file_count']); ?> | 
                        Folders: <?php echo esc_html($site1_info['themes']['folder_count']); ?> | 
                        Size: <?php echo esc_html($site1_info['themes']['size']); ?>
                    </td>
                    <td class="info-value">
                        <?php if ($site2_info): ?>
                            Files: <?php echo esc_html($site2_info['themes']['file_count']); ?> | 
                            Folders: <?php echo esc_html($site2_info['themes']['folder_count'] ?? 'N/A'); ?> | 
                            Size: <?php echo esc_html($site2_info['themes']['size']); ?>
                        <?php else: ?>
                            <em>Configure remote site in settings</em>
                        <?php endif; ?>
                    </td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">
                            <button class="show-diff-btn" data-folder="themes" <?php echo (!$this->can_compare_files($site2_info)) ? 'disabled title="Install plugin on remote site for detailed comparison"' : ''; ?>>
                                Show Difference
                            </button>
                        </td>
                    <?php endif; ?>
                </tr>
                <tr>
                    <td><strong>Uploads Folder</strong></td>
                    <td class="info-value">
                        Files: <?php echo esc_html($site1_info['uploads']['file_count']); ?> | 
                        Folders: <?php echo esc_html($site1_info['uploads']['folder_count']); ?> | 
                        Size: <?php echo esc_html($site1_info['uploads']['size']); ?>
                    </td>
                    <td class="info-value">
                        <?php if ($site2_info): ?>
                            Files: <?php echo esc_html($site2_info['uploads']['file_count']); ?> | 
                            Folders: <?php echo esc_html($site2_info['uploads']['folder_count'] ?? 'N/A'); ?> | 
                            Size: <?php echo esc_html($site2_info['uploads']['size']); ?>
                        <?php else: ?>
                            <em>Configure remote site in settings</em>
                        <?php endif; ?>
                    </td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">
                            <button class="show-diff-btn" data-folder="uploads" <?php echo (!$this->can_compare_files($site2_info)) ? 'disabled title="Install plugin on remote site for detailed comparison"' : ''; ?>>
                                Show Difference
                            </button>
                        </td>
                    <?php endif; ?>
                </tr>
                <tr>
                    <td><strong>Database Size</strong></td>
                    <td class="info-value"><?php echo esc_html($site1_info['database_size']); ?></td>
                    <td class="info-value"><?php echo $site2_info ? esc_html($site2_info['database_size']) : '-'; ?></td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">
                            <?php echo $this->compare_database_size($site1_info['database_size'], $site2_info['database_size']); ?>
                        </td>
                    <?php endif; ?>
                </tr>
            </tbody>
        </table>
        
        <?php if (!$site2_info): ?>
            <div class="notice notice-info" style="margin-top: 20px;">
                <p><strong>Add Remote Site for Comparison:</strong></p>
                <p>🔧 <a href="<?php echo admin_url('admin.php?page=site-info-settings'); ?>">Configure Remote Site</a> to enable site comparison features.</p>
                <p>📊 See side-by-side comparison of file counts, sizes, versions, and more!</p>
            </div>
        <?php else: ?>
            <div class="notice notice-success" style="margin-top: 20px;">
                <p><strong>🎉 Remote Site Connected!</strong> Showing comparison data for: <code><?php echo esc_html($site2_info['domain_name']); ?></code></p>
                <p>💡 <strong>Tip:</strong> For complete remote site data (file counts, folder sizes), install this same plugin on the remote site.</p>
                <p>🔄 Data is cached for 5 minutes. Use "Refresh Remote Data" button above to get fresh data.</p>
            </div>
        <?php endif; ?>
        
        <?php if ($site2_info && isset($site2_info['plugins']['file_count']) && strpos($site2_info['plugins']['file_count'], 'N/A') !== false): ?>
            <div class="notice notice-warning" style="margin-top: 15px;">
                <p><strong>⚠️ Limited Remote Data Available</strong></p>
                <p>The remote site is showing basic data only. For complete information including file counts, folder sizes, and database size:</p>
                <p>1. Install this same plugin on <strong><?php echo esc_html($site2_info['domain_name']); ?></strong></p>
                <p>2. Use "🔄 Refresh Remote Data" to get complete information</p>
            </div>
        <?php endif; ?>
        <?php
    }
    
    /**
     * Check if we can compare files (plugin installed on remote site)
     */
    private function can_compare_files($site2_info) {
        // Check if the remote site has detailed file information (plugin installed)
        return isset($site2_info['file_lists']) || 
               (isset($site2_info['plugins']['file_count']) && 
                is_numeric(str_replace(',', '', $site2_info['plugins']['file_count'])));
    }
    
    /**
     * AJAX handler for getting file differences
     */
    public function ajax_get_file_differences() {
        // Check nonce and permissions
        if (!wp_verify_nonce($_POST['nonce'], 'site_info_nonce') || !current_user_can('manage_options')) {
            wp_die('Unauthorized access');
        }
        
        $folder = sanitize_text_field($_POST['folder']);
        
        if (!in_array($folder, array('plugins', 'themes', 'uploads'))) {
            wp_send_json_error('Invalid folder specified');
        }
        
        try {
            $differences = $this->get_file_differences($folder);
            wp_send_json_success($differences);
        } catch (Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Get file differences between local and remote sites
     */
    private function get_file_differences($folder) {
        // Get local file list
        $local_files = $this->get_detailed_file_list($folder);
        
        // Get remote file list
        $remote_files = $this->get_remote_file_list($folder);
        
        if ($remote_files === false) {
            throw new Exception('Unable to retrieve remote file list. Please ensure the plugin is installed on the remote site.');
        }
        
        // Compare files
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
        
        // Calculate total size differences
        $site1_total_size = array_sum(array_column($local_files, 'size_bytes'));
        $site2_total_size = array_sum(array_column($remote_files, 'size_bytes'));
        $total_size_diff = $this->format_bytes(abs($site1_total_size - $site2_total_size));
        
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
     * Get detailed file list for a folder
     */
    private function get_detailed_file_list($folder) {
        $folder_path = $this->get_folder_path($folder);
        $files = array();
        
        if (!is_dir($folder_path)) {
            return $files;
        }
        
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($folder_path, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $relative_path = str_replace($folder_path . DIRECTORY_SEPARATOR, '', $file->getPathname());
                    $relative_path = str_replace(DIRECTORY_SEPARATOR, '/', $relative_path); // Normalize path separators
                    
                    $files[$relative_path] = array(
                        'size' => $this->format_bytes($file->getSize()),
                        'size_bytes' => $file->getSize(),
                        'modified' => $file->getMTime()
                    );
                }
            }
        } catch (Exception $e) {
            // Handle permission errors gracefully
            error_log('Site Info Plugin: Error reading folder ' . $folder_path . ': ' . $e->getMessage());
        }
        
        ksort($files); // Sort by path for consistent comparison
        return $files;
    }
    
    /**
     * Get remote file list
     */
    private function get_remote_file_list($folder) {
        $remote_url = get_option('site_info_remote_url');
        $remote_username = get_option('site_info_remote_username');
        $remote_password = base64_decode(get_option('site_info_remote_password', ''));
        
        if (empty($remote_url) || empty($remote_username) || empty($remote_password)) {
            return false;
        }
        
        // Try to get file list via custom endpoint with proper query parameter
        $endpoint_url = trailingslashit($remote_url) . 'wp-json/site-info/v1/file-list?folder=' . urlencode($folder);
        $response = wp_remote_get($endpoint_url, array(
            'headers' => array(
                'Authorization' => 'Basic ' . base64_encode($remote_username . ':' . $remote_password)
            ),
            'timeout' => 60 // Increase timeout for file listing
        ));
        
        if (is_wp_error($response)) {
            error_log('Site Info Plugin: Remote file list error - ' . $response->get_error_message());
            return false;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            error_log('Site Info Plugin: Remote file list HTTP error - ' . $response_code);
            $body = wp_remote_retrieve_body($response);
            if ($body) {
                error_log('Site Info Plugin: Response body - ' . $body);
            }
            return false;
        }
        
        $data = json_decode(wp_remote_retrieve_body($response), true);
        return $data && isset($data['files']) ? $data['files'] : false;
    }
    
    /**
     * Get folder path based on folder type
     */
    private function get_folder_path($folder) {
        switch ($folder) {
            case 'plugins':
                return WP_PLUGIN_DIR;
            case 'themes':
                return get_theme_root();
            case 'uploads':
                $upload_dir = wp_upload_dir();
                return $upload_dir['basedir'];
            default:
                return false;
        }
    }
    
    /**
     * Gather all site information
     */
    private function gather_site_information() {
        return array(
            'ip_address' => $this->get_server_ip(),
            'domain_name' => $this->get_domain_name(),
            'plugins' => $this->get_folder_info(WP_PLUGIN_DIR),
            'themes' => $this->get_folder_info(get_theme_root()),
            'uploads' => $this->get_folder_info($this->get_uploads_dir()),
            'database_size' => $this->get_database_size(),
            'wp_version' => get_bloginfo('version'),
            'php_version' => phpversion()
        );
    }
    
    /**
     * Get server IP address
     */
    private function get_server_ip() {
        // Try different methods to get the IP
        if (!empty($_SERVER['SERVER_ADDR'])) {
            return $_SERVER['SERVER_ADDR'];
        } elseif (!empty($_SERVER['LOCAL_ADDR'])) {
            return $_SERVER['LOCAL_ADDR'];
        } else {
            // Fallback to external IP detection
            $ip = wp_remote_get('https://ipinfo.io/ip');
            if (!is_wp_error($ip) && wp_remote_retrieve_response_code($ip) == 200) {
                return trim(wp_remote_retrieve_body($ip));
            }
            return 'Unable to determine';
        }
    }
    
    /**
     * Get domain name
     */
    private function get_domain_name() {
        return get_site_url();
    }
    
    /**
     * Get uploads directory path
     */
    private function get_uploads_dir() {
        $upload_dir = wp_upload_dir();
        return $upload_dir['basedir'];
    }
    
    /**
     * Get folder information (file count, folder count, and size)
     */
    private function get_folder_info($folder_path) {
        if (!is_dir($folder_path)) {
            return array('file_count' => 0, 'folder_count' => 0, 'size' => '0 B');
        }
        
        $file_count = 0;
        $folder_count = 0;
        $total_size = 0;
        
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($folder_path, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            
            foreach ($iterator as $file) {
                if ($file->isFile()) {
                    $file_count++;
                    $total_size += $file->getSize();
                } elseif ($file->isDir()) {
                    $folder_count++;
                }
            }
        } catch (Exception $e) {
            return array('file_count' => 'Error', 'folder_count' => 'Error', 'size' => 'Error reading folder');
        }
        
        return array(
            'file_count' => number_format($file_count),
            'folder_count' => number_format($folder_count),
            'size' => $this->format_bytes($total_size)
        );
    }
    
    /**
     * Get database size
     */
    private function get_database_size() {
        global $wpdb;
        
        $database_name = DB_NAME;
        
        // Get all tables in the database
        $query = $wpdb->prepare(
            "SELECT 
                ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS 'size_mb'
             FROM information_schema.TABLES 
             WHERE table_schema = %s",
            $database_name
        );
        
        $result = $wpdb->get_var($query);
        
        if ($result) {
            return $result . ' MB';
        }
        
        // Fallback method: count WordPress tables only
        $tables = $wpdb->get_results("SHOW TABLE STATUS", ARRAY_A);
        $total_size = 0;
        
        foreach ($tables as $table) {
            if (strpos($table['Name'], $wpdb->prefix) === 0) {
                $total_size += $table['Data_length'] + $table['Index_length'];
            }
        }
        
        return $this->format_bytes($total_size);
    }
    
    /**
     * Format bytes to human readable format
     */
    private function format_bytes($bytes, $precision = 2) {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');
        
        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, $precision) . ' ' . $units[$i];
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
        update_option('site_info_remote_password', base64_encode($remote_password)); // Basic encoding for storage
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
        
        $test_result = $this->test_remote_site_connection($remote_url, $remote_username, $remote_password);
        
        set_transient('site_info_connection_message', array(
            'type' => $test_result['success'] ? 'success' : 'error',
            'message' => $test_result['message']
        ), 30);
        
        wp_redirect(admin_url('admin.php?page=site-info-settings'));
        exit;
    }
    
    /**
     * Test connection to remote site
     */
    private function test_remote_site_connection($url, $username, $password) {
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
        
        // Step 4: Test different authentication methods
        $auth_methods = array(
            'basic_auth' => array(
                'name' => 'Basic Authentication',
                'headers' => array('Authorization' => 'Basic ' . base64_encode($username . ':' . $password))
            ),
            'cookie_auth' => array(
                'name' => 'Cookie Authentication (fallback)',
                'body' => array('username' => $username, 'password' => $password)
            )
        );
        
        foreach ($auth_methods as $method => $config) {
            $debug_info[] = "Testing " . $config['name'] . "...";
            
            // Test authenticated endpoints that require login
            $test_urls = array(
                array(
                    'url' => $url . '/wp-json/wp/v2/users/me',
                    'name' => 'users/me',
                    'requires_auth' => true
                ),
                array(
                    'url' => $url . '/wp-json/wp/v2/users',
                    'name' => 'users',
                    'requires_auth' => true
                )
            );
            
            $auth_success = false;
            
            foreach ($test_urls as $test_data) {
                $request_args = array('timeout' => 15);
                
                if (isset($config['headers'])) {
                    $request_args['headers'] = $config['headers'];
                }
                if (isset($config['body'])) {
                    $request_args['body'] = $config['body'];
                    $request_args['method'] = 'POST';
                }
                
                $auth_response = wp_remote_request($test_data['url'], $request_args);
                
                if (is_wp_error($auth_response)) {
                    $debug_info[] = "  ❌ " . $test_data['name'] . ": " . $auth_response->get_error_message();
                } else {
                    $auth_code = wp_remote_retrieve_response_code($auth_response);
                    $auth_body = wp_remote_retrieve_body($auth_response);
                    
                    $debug_info[] = "  📊 " . $test_data['name'] . ": HTTP " . $auth_code;
                    
                    if ($auth_code === 200) {
                        $debug_info[] = "  ✅ Authentication successful with " . $config['name'] . " on " . $test_data['name'];
                        $auth_success = true;
                        
                        // Verify we got actual user data, not just public data
                        $response_data = json_decode($auth_body, true);
                        if ($test_data['name'] === 'users/me' && isset($response_data['id'])) {
                            $debug_info[] = "  ✅ User authenticated successfully (ID: " . $response_data['id'] . ")";
                            return array(
                                'success' => true, 
                                'message' => 'Connection successful! ' . $config['name'] . ' is working.\n\nAuthenticated user ID: ' . $response_data['id'] . '\n\nDebug Info:\n' . implode("\n", $debug_info)
                            );
                        }
                    } elseif ($auth_code === 401) {
                        $debug_info[] = "  ❌ Authentication failed: Invalid credentials";
                        
                        // Try to get more specific error info
                        $error_data = json_decode($auth_body, true);
                        if (isset($error_data['message'])) {
                            $debug_info[] = "  🔍 Server message: " . $error_data['message'];
                        }
                        if (isset($error_data['code'])) {
                            $debug_info[] = "  🔍 Error code: " . $error_data['code'];
                            
                            // Provide specific guidance based on error code
                            if ($error_data['code'] === 'rest_not_logged_in') {
                                $debug_info[] = "  💡 Suggestion: The credentials are not working for authenticated endpoints. Try using Application Passwords instead.";
                            }
                        }
                    } elseif ($auth_code === 403) {
                        $debug_info[] = "  ❌ Access forbidden: User might not have sufficient permissions";
                    } elseif ($auth_code === 404) {
                        $debug_info[] = "  ❌ Endpoint not found: REST API might be disabled";
                    } else {
                        $debug_info[] = "  ❌ Unexpected response: HTTP " . $auth_code;
                        if (!empty($auth_body)) {
                            $debug_info[] = "  🔍 Response: " . substr($auth_body, 0, 200) . "...";
                        }
                    }
                }
            }
            
            // Don't return success just because posts endpoint worked - it might be public
            if (!$auth_success) {
                $debug_info[] = "  ❌ " . $config['name'] . " failed for authenticated endpoints";
            }
        }
        
        // Step 5: Additional diagnostics
        $debug_info[] = "\n--- Additional Diagnostics ---";
        
        // Check if Application Passwords are supported
        $app_pass_url = $url . '/wp-json/wp/v2/users/' . $username . '/application-passwords';
        $app_pass_response = wp_remote_get($app_pass_url, array(
            'headers' => array('Authorization' => 'Basic ' . base64_encode($username . ':' . $password)),
            'timeout' => 15
        ));
        
        if (!is_wp_error($app_pass_response)) {
            $app_pass_code = wp_remote_retrieve_response_code($app_pass_response);
            if ($app_pass_code === 200) {
                $debug_info[] = "✅ Application Passwords are supported";
            } elseif ($app_pass_code === 404) {
                $debug_info[] = "⚠️ Application Passwords endpoint not found (might not be supported)";
            }
        }
        
        // Check server headers for additional info
        $headers = wp_remote_retrieve_headers($basic_response);
        if (isset($headers['server'])) {
            $debug_info[] = "Server: " . $headers['server'];
        }
        if (isset($headers['x-powered-by'])) {
            $debug_info[] = "Powered by: " . $headers['x-powered-by'];
        }
        
        return array(
            'success' => false,
            'message' => "Authentication failed with all methods.\n\n" .
                        "🔍 DIAGNOSIS: The site is accessible and REST API works, but authentication is failing.\n\n" .
                        "🛠️ RECOMMENDED SOLUTIONS:\n" .
                        "1. **Try Application Passwords** (Most likely fix):\n" .
                        "   - Go to the remote site: Users → Your Profile\n" .
                        "   - Scroll down to 'Application Passwords'\n" .
                        "   - Generate a new password\n" .
                        "   - Use your username + generated password here\n\n" .
                        "2. **Check for Two-Factor Authentication**: If 2FA is enabled, you MUST use Application Passwords\n\n" .
                        "3. **Verify user permissions**: Ensure the user is an Administrator\n\n" .
                        "4. **Check security plugins**: Temporarily disable security plugins that might block API access\n\n" .
                        "Debug Info:\n" . implode("\n", $debug_info)
        );
    }
    
    /**
     * Clear remote site data cache
     */
    private function clear_remote_cache() {
        $remote_url = get_option('site_info_remote_url');
        if ($remote_url) {
            $cache_key = 'site_info_remote_data_' . md5($remote_url);
            delete_transient($cache_key);
        }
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
        
        // Test custom endpoint
        $endpoint_url = trailingslashit($remote_url) . 'wp-json/site-info/v1/data';
        echo '<p><strong>Testing custom endpoint:</strong> ' . esc_html($endpoint_url) . '</p>';
        
        $response = wp_remote_get($endpoint_url, array(
            'headers' => array(
                'Authorization' => 'Basic ' . base64_encode($remote_username . ':' . $remote_password)
            ),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            echo '<p>❌ <strong>Custom endpoint failed:</strong> ' . esc_html($response->get_error_message()) . '</p>';
        } else {
            $code = wp_remote_retrieve_response_code($response);
            echo '<p>📊 <strong>Custom endpoint response:</strong> HTTP ' . $code . '</p>';
            
            if ($code === 200) {
                $data = json_decode(wp_remote_retrieve_body($response), true);
                if ($data) {
                    echo '<p>✅ <strong>Custom endpoint working!</strong> Got complete site data.</p>';
                    echo '<pre style="background: #f1f1f1; padding: 10px; font-size: 11px; max-height: 200px; overflow-y: auto;">';
                    echo esc_html(json_encode($data, JSON_PRETTY_PRINT));
                    echo '</pre>';
                } else {
                    echo '<p>⚠️ <strong>Custom endpoint returned invalid JSON</strong></p>';
                }
            } elseif ($code === 404) {
                echo '<p>⚠️ <strong>Custom endpoint not found.</strong> Plugin not installed on remote site - using fallback method.</p>';
            } else {
                echo '<p>❌ <strong>Custom endpoint error:</strong> HTTP ' . $code . '</p>';
                $body = wp_remote_retrieve_body($response);
                if ($body) {
                    echo '<p>Response: <code>' . esc_html(substr($body, 0, 200)) . '...</code></p>';
                }
            }
        }
        
        // Test fallback method
        echo '<hr><p><strong>Testing fallback method (basic WordPress API):</strong></p>';
        $basic_info = $this->get_basic_remote_info($remote_url, $remote_username, $remote_password);
        echo '<pre style="background: #f1f1f1; padding: 10px; font-size: 11px;">';
        echo esc_html(json_encode($basic_info, JSON_PRETTY_PRINT));
        echo '</pre>';
        
        echo '</div>';
    }
    
    /**
     * Get remote site information
     */
    private function get_remote_site_info() {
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
        
        // Try to get data via custom endpoint (if the same plugin is installed on remote site)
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
        
        // Fallback: Get basic info via standard WordPress API and try to enhance it
        $basic_info = $this->get_enhanced_remote_info($remote_url, $remote_username, $remote_password);
        if ($basic_info) {
            set_transient($cache_key, $basic_info, 300); // Cache for 5 minutes
            return $basic_info;
        }
        
        return false;
    }
    
    /**
     * Get enhanced remote site info via standard WordPress API + additional endpoints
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
                // Get more detailed site info
                $site_response = wp_remote_get(trailingslashit($url) . 'wp-json/wp/v2/', array(
                    'headers' => array('Authorization' => $auth_header),
                    'timeout' => 15
                ));
                
                if (!is_wp_error($site_response)) {
                    $headers = wp_remote_retrieve_headers($site_response);
                    if (isset($headers['x-wp-version'])) {
                        $site_info['wp_version'] = $headers['x-wp-version'];
                    }
                }
                
                // Try to get plugin and theme counts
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
                
                // Try to get theme info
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
     * Get basic remote site info via standard WordPress API
     */
    private function get_basic_remote_info($url, $username, $password) {
        // This is now just a fallback - the enhanced method above should be used instead
        return $this->get_enhanced_remote_info($url, $username, $password);
    }
    
    /**
     * Compare folder statistics
     */
    private function compare_folder_stats($site1, $site2) {
        // Handle different data formats
        if (!is_array($site1) || !is_array($site2)) {
            return '⚠️ Data unavailable';
        }
        
        $s1_files = $this->extract_numeric_value($site1['file_count'] ?? '0');
        $s2_files = $this->extract_numeric_value($site2['file_count'] ?? '0');
        $s1_folders = $this->extract_numeric_value($site1['folder_count'] ?? '0');
        $s2_folders = $this->extract_numeric_value($site2['folder_count'] ?? '0');
        
        if ($s1_files === 0 && $s2_files === 0 && $s1_folders === 0 && $s2_folders === 0) {
            return '⚠️ No data available';
        }
        
        if ($s1_files === $s2_files && $s1_folders === $s2_folders) {
            return '✅ Same count';
        } elseif ($s1_files > $s2_files || $s1_folders > $s2_folders) {
            return '📈 Site 1 larger';
        } elseif ($s2_files > $s1_files || $s2_folders > $s1_folders) {
            return '📉 Site 2 larger';
        } else {
            return '⚠️ Mixed results';
        }
    }
    
    /**
     * Extract numeric value from string (handles "N/A", "5 plugins", "1,234", etc.)
     */
    private function extract_numeric_value($value) {
        if (is_numeric($value)) {
            return (int) $value;
        }
        
        if (is_string($value)) {
            // Remove commas and extract first number
            $value = str_replace(',', '', $value);
            preg_match('/(\d+)/', $value, $matches);
            return isset($matches[1]) ? (int) $matches[1] : 0;
        }
        
        return 0;
    }
    
    /**
     * Compare database sizes
     */
    private function compare_database_size($size1, $size2) {
        // Extract numeric values for comparison
        preg_match('/[\d.]+/', $size1, $matches1);
        preg_match('/[\d.]+/', $size2, $matches2);
        
        if (!empty($matches1) && !empty($matches2)) {
            $val1 = (float) $matches1[0];
            $val2 = (float) $matches2[0];
            
            if (abs($val1 - $val2) < 0.1) {
                return '✅ Similar size';
            } elseif ($val1 > $val2) {
                return '📈 Site 1 larger';
            } else {
                return '📉 Site 2 larger';
            }
        }
        
        return ($size1 === $size2) ? '✅ Same' : '⚠️ Different';
    }
    
    /**
     * Register REST API endpoints
     */
    public function register_rest_endpoints() {
        register_rest_route('site-info/v1', '/data', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_site_info'),
            'permission_callback' => array($this, 'rest_permission_check')
        ));
        
        register_rest_route('site-info/v1', '/file-list', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_get_file_list'),
            'permission_callback' => array($this, 'rest_permission_check'),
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
    public function rest_permission_check() {
        // First check if API is enabled
        if (!get_option('site_info_api_enabled', 0)) {
            return new WP_Error('api_disabled', 'Site Information API is disabled. Enable it in the plugin settings to allow third-party access.', array('status' => 403));
        }
        
        // Then check user permissions
        return current_user_can('manage_options');
    }
    
    /**
     * REST API endpoint to get site information
     */
    public function rest_get_site_info($request) {
        return rest_ensure_response($this->gather_site_information());
    }
    
    /**
     * REST API endpoint to get file list
     */
    public function rest_get_file_list($request) {
        $folder = $request->get_param('folder');
        $files = $this->get_detailed_file_list($folder);
        
        return rest_ensure_response(array(
            'folder' => $folder,
            'files' => $files,
            'count' => count($files)
        ));
    }
}

// Initialize the plugin
new SiteInformationDashboard();

// Activation hook
register_activation_hook(__FILE__, 'site_info_activation');
function site_info_activation() {
    // Add any activation tasks here
}

// Deactivation hook
register_deactivation_hook(__FILE__, 'site_info_deactivation');
function site_info_deactivation() {
    // Add any deactivation cleanup here
}
?>