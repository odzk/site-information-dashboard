<?php
// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$site1_info = $this->get_site_info();
$site2_info = $this->remote_connector->get_remote_site_info();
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
        
        <!-- Site Information Table -->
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
                <!-- Domain Name -->
                <tr>
                    <td><strong>Domain Name (URL)</strong></td>
                    <td class="info-value"><?php echo esc_html($site1_info['domain_name']); ?></td>
                    <td class="info-value"><?php echo $site2_info ? esc_html($site2_info['domain_name']) : '<em>Configure in settings</em>'; ?></td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">-</td>
                    <?php endif; ?>
                </tr>
                
                <!-- Server IP -->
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
                
                <!-- WordPress Version -->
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
                
                <!-- PHP Version -->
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
                
                <!-- Plugins Folder -->
                <tr>
                    <td><strong>Plugins Folder</strong></td>
                    <td class="info-value">
                        Files: <?php echo esc_html($site1_info['plugins']['file_count']); ?> | 
                        Folders: <?php echo esc_html($site1_info['plugins']['folder_count']); ?> | 
                        Size: <?php echo esc_html($site1_info['plugins']['size']); ?>
                        <br><button class="download-list-btn inline-download" data-folder="plugins" data-site="site1">📥 Download Site 1</button>
                    </td>
                    <td class="info-value">
                        <?php if ($site2_info): ?>
                            Files: <?php echo esc_html($site2_info['plugins']['file_count']); ?> | 
                            Folders: <?php echo esc_html($site2_info['plugins']['folder_count'] ?? 'N/A'); ?> | 
                            Size: <?php echo esc_html($site2_info['plugins']['size']); ?>
                            <br><button class="download-list-btn inline-download" data-folder="plugins" data-site="site2">📥 Download Site 2</button>
                        <?php else: ?>
                            <em>Configure remote site in settings</em>
                        <?php endif; ?>
                    </td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">
                            <button class="show-diff-btn" data-folder="plugins">Show Difference</button>
                        </td>
                    <?php endif; ?>
                </tr>
                
                <!-- Themes Folder -->
                <tr>
                    <td><strong>Themes Folder</strong></td>
                    <td class="info-value">
                        Files: <?php echo esc_html($site1_info['themes']['file_count']); ?> | 
                        Folders: <?php echo esc_html($site1_info['themes']['folder_count']); ?> | 
                        Size: <?php echo esc_html($site1_info['themes']['size']); ?>
                        <br><button class="download-list-btn inline-download" data-folder="themes" data-site="site1">📥 Download Site 1</button>
                    </td>
                    <td class="info-value">
                        <?php if ($site2_info): ?>
                            Files: <?php echo esc_html($site2_info['themes']['file_count']); ?> | 
                            Folders: <?php echo esc_html($site2_info['themes']['folder_count'] ?? 'N/A'); ?> | 
                            Size: <?php echo esc_html($site2_info['themes']['size']); ?>
                            <br><button class="download-list-btn inline-download" data-folder="themes" data-site="site2">📥 Download Site 2</button>
                        <?php else: ?>
                            <em>Configure remote site in settings</em>
                        <?php endif; ?>
                    </td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">
                            <button class="show-diff-btn" data-folder="themes">Show Difference</button>
                        </td>
                    <?php endif; ?>
                </tr>
                
                <!-- Uploads Folder -->
                <tr>
                    <td><strong>Uploads Folder</strong></td>
                    <td class="info-value">
                        Files: <?php echo esc_html($site1_info['uploads']['file_count']); ?> | 
                        Folders: <?php echo esc_html($site1_info['uploads']['folder_count']); ?> | 
                        Size: <?php echo esc_html($site1_info['uploads']['size']); ?>
                        <br><button class="download-list-btn inline-download" data-folder="uploads" data-site="site1">📥 Download Site 1</button>
                    </td>
                    <td class="info-value">
                        <?php if ($site2_info): ?>
                            Files: <?php echo esc_html($site2_info['uploads']['file_count']); ?> | 
                            Folders: <?php echo esc_html($site2_info['uploads']['folder_count'] ?? 'N/A'); ?> | 
                            Size: <?php echo esc_html($site2_info['uploads']['size']); ?>
                            <br><button class="download-list-btn inline-download" data-folder="uploads" data-site="site2">📥 Download Site 2</button>
                        <?php else: ?>
                            <em>Configure remote site in settings</em>
                        <?php endif; ?>
                    </td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">
                            <button class="show-diff-btn" data-folder="uploads">Show Difference</button>
                        </td>
                    <?php endif; ?>
                </tr>
                
                <!-- Database Size -->
                <tr>
                    <td><strong>Database Size</strong></td>
                    <td class="info-value"><?php echo esc_html($site1_info['database_size']); ?></td>
                    <td class="info-value"><?php echo $site2_info ? esc_html($site2_info['database_size']) : '-'; ?></td>
                    <?php if ($site2_info): ?>
                        <td class="comparison-cell">
                            <?php echo $this->file_scanner->compare_database_size($site1_info['database_size'], $site2_info['database_size']); ?>
                        </td>
                    <?php endif; ?>
                </tr>
            </tbody>
        </table>
        
        <!-- Information Messages -->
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