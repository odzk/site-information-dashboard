<?php
// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$remote_url = get_option('site_info_remote_url', '');
$remote_username = get_option('site_info_remote_username', '');
$remote_password_encoded = get_option('site_info_remote_password', '');
$remote_password = !empty($remote_password_encoded) ? base64_decode($remote_password_encoded) : '';
?>

<div class="wrap">
    <h1>Site Information Settings</h1>
    
    <?php if (isset($connection_message)): ?>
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
                                <strong>API is currently ENABLED</strong><br>
                                External systems can access your site information at:<br>
                                <strong>Endpoint:</strong> <?php echo esc_html(get_rest_url(null, 'site-info/v1/data')); ?><br>
                                <strong>Method:</strong> GET<br>
                                <strong>Auth:</strong> Basic Authentication with admin credentials
                            </div>
                        <?php else: ?>
                            <div style="margin-top: 10px; padding: 10px; background: #fff2e6; border-left: 4px solid #ff8c00;">
                                <strong>API is currently DISABLED</strong><br>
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
    </div>
</div>