<?php
/**
 * File download handler
 */
class SID_Download_Handler {
    
    private $file_scanner;
    private $remote_connector;
    
    public function __construct($file_scanner, $remote_connector) {
        $this->file_scanner = $file_scanner;
        $this->remote_connector = $remote_connector;
    }
    
    /**
     * AJAX handler for downloading file list
     */
    public function ajax_download_file_list() {
        // Check nonce and permissions
        if (!wp_verify_nonce($_POST['nonce'], 'site_info_nonce') || !current_user_can('manage_options')) {
            wp_die('Unauthorized access');
        }
        
        $folder = sanitize_text_field($_POST['folder']);
        $site = sanitize_text_field($_POST['site']);
        
        if (!in_array($folder, array('plugins', 'themes', 'uploads'))) {
            wp_die('Invalid folder specified');
        }
        
        if (!in_array($site, array('site1', 'site2'))) {
            wp_die('Invalid site specified');
        }
        
        try {
            $file_content = $this->generate_file_list($folder, $site);
            $filename = $folder . '-' . $site . '.txt';
            
            // Set headers for file download
            header('Content-Type: text/plain');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($file_content));
            header('Cache-Control: no-cache, must-revalidate');
            header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
            
            echo $file_content;
            exit;
            
        } catch (Exception $e) {
            wp_die('Error generating file list: ' . $e->getMessage());
        }
    }
    
    /**
     * Generate file list content for download
     */
    private function generate_file_list($folder, $site) {
        if ($site === 'site1') {
            // Get local file list
            $files = $this->file_scanner->get_detailed_file_list($folder);
            $site_name = parse_url(get_site_url(), PHP_URL_HOST);
        } else {
            // Get remote file list
            $files = $this->remote_connector->get_remote_file_list($folder);
            if ($files === false) {
                throw new Exception('Unable to retrieve remote file list. Please ensure the plugin is installed on the remote site.');
            }
            $remote_url = get_option('site_info_remote_url');
            $site_name = parse_url($remote_url, PHP_URL_HOST);
        }
        
        if (empty($files)) {
            throw new Exception('No files found in the ' . $folder . ' folder.');
        }
        
        // Sort files alphabetically by path (case-insensitive)
        uksort($files, 'strcasecmp');
        
        // Generate content
        $content = "# File List Export\n";
        $content .= "# Site: " . $site_name . "\n";
        $content .= "# Folder: " . ucfirst($folder) . "\n";
        $content .= "# Generated: " . date('Y-m-d H:i:s T') . "\n";
        $content .= "# Total Files: " . count($files) . "\n";
        $content .= "# Format: filepath [TAB] size_bytes [TAB] size_formatted\n";
        $content .= "#\n";
        $content .= "# This file is compatible with Beyond Compare 5\n";
        $content .= "# You can load this file into Beyond Compare for detailed comparison\n";
        $content .= "#\n\n";
        
        // Add file entries
        foreach ($files as $path => $file_info) {
            $size_bytes = isset($file_info['size_bytes']) ? $file_info['size_bytes'] : 0;
            $size_formatted = isset($file_info['size']) ? $file_info['size'] : '0 B';
            
            // Tab-separated format for easy parsing
            $content .= $path . "\t" . $size_bytes . "\t" . $size_formatted . "\n";
        }
        
        return $content;
    }
}