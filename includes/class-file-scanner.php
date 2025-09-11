<?php
/**
 * File system scanner
 */
class SID_File_Scanner {
    
    /**
     * Get folder information (file count, folder count, and size)
     */
    public function get_folder_info($folder) {
        $folder_path = $this->get_folder_path($folder);
        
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
     * Get detailed file list for a folder
     */
    public function get_detailed_file_list($folder) {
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
            error_log('Site Info Plugin: Error reading folder ' . $folder_path . ': ' . $e->getMessage());
        }
        
        ksort($files); // Sort by path for consistent comparison
        return $files;
    }
    
    /**
     * Get folder path based on folder type
     */
    public function get_folder_path($folder) {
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
     * Get database size
     */
    public function get_database_size() {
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
    public function format_bytes($bytes, $precision = 2) {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');
        
        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, $precision) . ' ' . $units[$i];
    }
    
    /**
     * Compare folder statistics
     */
    public function compare_folder_stats($site1, $site2) {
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
     * Compare database sizes
     */
    public function compare_database_size($size1, $size2) {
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
}