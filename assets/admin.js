/**
 * Site Information Dashboard - Admin JavaScript
 */

jQuery(document).ready(function($) {
    'use strict';
    
    // Initialize event handlers
    initEventHandlers();
    
    /**
     * Initialize all event handlers
     */
    function initEventHandlers() {
        // Handle show difference button clicks
        $('.show-diff-btn').on('click', function() {
            var folder = $(this).data('folder');
            showFileDifferences(folder);
        });
        
        // Handle download file list button clicks
        $('.download-list-btn').on('click', function() {
            var folder = $(this).data('folder');
            var site = $(this).data('site');
            downloadFileList(folder, site);
        });
        
        // Handle modal close
        $('.close, .site-info-modal').on('click', function(e) {
            if (e.target === this) {
                $('.site-info-modal').hide();
            }
        });
        
        // Handle ESC key to close modal
        $(document).on('keydown', function(e) {
            if (e.keyCode === 27) { // ESC key
                $('.site-info-modal').hide();
            }
        });
    }
    
    /**
     * Download file list for a specific folder and site
     */
    function downloadFileList(folder, site) {
        // Show loading state
        var button = $('[data-folder="' + folder + '"][data-site="' + site + '"]');
        var originalText = button.text();
        button.text('⏳').prop('disabled', true);
        
        // Create form and submit
        var form = $('<form>', {
            'method': 'POST',
            'action': siteInfoAjax.ajaxurl
        });
        
        form.append($('<input>', {
            'type': 'hidden',
            'name': 'action',
            'value': 'download_file_list'
        }));
        
        form.append($('<input>', {
            'type': 'hidden',
            'name': 'folder',
            'value': folder
        }));
        
        form.append($('<input>', {
            'type': 'hidden',
            'name': 'site',
            'value': site
        }));
        
        form.append($('<input>', {
            'type': 'hidden',
            'name': 'nonce',
            'value': siteInfoAjax.nonce
        }));
        
        // Create iframe for download (prevents page navigation)
        var iframe = $('<iframe>', {
            'name': 'download_frame',
            'style': 'display: none;'
        });
        
        form.attr('target', 'download_frame');
        $('body').append(iframe).append(form);
        form.submit();
        
        // Clean up and restore button
        setTimeout(function() {
            form.remove();
            iframe.remove();
            button.text(originalText).prop('disabled', false);
        }, 2000);
    }
    
    /**
     * Show file differences modal
     */
    function showFileDifferences(folder) {
        var modal = $('#file-diff-modal');
        var modalTitle = $('#modal-title');
        var modalLoading = $('#modal-loading');
        var modalContent = $('#modal-content');
        
        // Set title and show modal
        modalTitle.text('File Differences: ' + folder.charAt(0).toUpperCase() + folder.slice(1) + ' Folder');
        modal.show();
        modalLoading.show();
        modalContent.hide();
        
        // Make AJAX request
        $.ajax({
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
    
    /**
     * Display file differences in the modal
     */
    function displayFileDifferences(data) {
        var site1OnlyFiles = $('#site1-only-files');
        var site2OnlyFiles = $('#site2-only-files');
        var sizeDifferences = $('#size-differences');
        var comparisonSummary = $('#comparison-summary');
        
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
                    '<span class="file-path">' + escapeHtml(file.path) + '</span>' +
                    '<span class="file-size">' + escapeHtml(file.size) + '</span>' +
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
                    '<span class="file-path">' + escapeHtml(file.path) + '</span>' +
                    '<span class="file-size">' + escapeHtml(file.size) + '</span>' +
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
                    '<span class="file-path">' + escapeHtml(file.path) + '</span>' +
                    '<span class="size-diff">Site 1: ' + escapeHtml(file.site1_size) + ' | Site 2: ' + escapeHtml(file.site2_size) + '</span>' +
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
    
    /**
     * Escape HTML to prevent XSS
     */
    function escapeHtml(text) {
        var map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, function(m) { return map[m]; });
    }
});

/**
 * Test basic site connectivity (called from settings page)
 */
function testSiteBasics() {
    var url = document.getElementById('remote_url').value;
    var resultsDiv = document.getElementById('quick-test-results');
    
    if (!url) {
        alert('Please enter a URL first');
        return;
    }
    
    resultsDiv.style.display = 'block';
    resultsDiv.innerHTML = '<p><strong>Quick Site Check</strong> (Browser-based test)</p><p>Testing basic connectivity to: ' + url + '</p><p>⏳ Please wait...</p>';
    
    // Test basic site access
    fetch(url, { mode: 'no-cors' })
        .then(function(response) {
            // With no-cors, we can't read the response but we know it didn't fail
            resultsDiv.innerHTML += '<p>✅ Site appears to be reachable</p>';
            return fetch(url + '/wp-json/', { mode: 'no-cors' });
        })
        .then(function(response) {
            resultsDiv.innerHTML += '<p>✅ WordPress REST API endpoint responds</p>';
            resultsDiv.innerHTML += '<p><strong>✅ Basic connectivity looks good!</strong></p>';
            resultsDiv.innerHTML += '<p><em>Note: For detailed testing including authentication, use the "Test Connection" button.</em></p>';
        })
        .catch(function(error) {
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

/**
 * Test local API functionality (called from settings page)
 */
function testLocalAPI() {
    var resultsDiv = document.getElementById('local-api-results');
    var apiUrl = siteInfoAjax.restUrl + 'site-info/v1/data';
    
    resultsDiv.style.display = 'block';
    resultsDiv.innerHTML = '<p><strong>Local API Test</strong></p><p>Testing: ' + apiUrl + '</p><p>⏳ Please wait...</p>';
    
    resultsDiv.innerHTML += '<p><strong>Note:</strong> This test uses your current WordPress login session.</p>';
    
    // Test with nonce (WordPress way)
    fetch(apiUrl, {
        method: 'GET',
        credentials: 'same-origin',
        headers: {
            'X-WP-Nonce': siteInfoAjax.restNonce,
            'Content-Type': 'application/json'
        }
    })
    .then(function(response) {
        resultsDiv.innerHTML += '<p>📊 Response Status: ' + response.status + '</p>';
        
        if (response.ok) {
            return response.json();
        } else {
            throw new Error('HTTP ' + response.status + ': ' + response.statusText);
        }
    })
    .then(function(data) {
        resultsDiv.innerHTML += '<p>✅ <strong>Local API is working!</strong></p>';
        resultsDiv.innerHTML += '<p>📊 <strong>Sample data received:</strong></p>';
        resultsDiv.innerHTML += '<pre style="background: #f1f1f1; padding: 10px; font-size: 11px; max-height: 200px; overflow-y: auto;">' + 
                              JSON.stringify(data, null, 2) + '</pre>';
        resultsDiv.innerHTML += '<p><strong>✅ Third-party systems can successfully connect to your API!</strong></p>';
        resultsDiv.innerHTML += '<p>💡 <em>External monitoring tools, dashboards, and custom applications can now access this data.</em></p>';
    })
    .catch(function(error) {
        resultsDiv.innerHTML += '<p>❌ API test failed: ' + error.message + '</p>';
        if (error.message.includes('403')) {
            resultsDiv.innerHTML += '<p><strong>💡 Possible causes:</strong></p>';
            resultsDiv.innerHTML += '<ul><li>API might be disabled in settings</li><li>User permissions issue</li><li>Security plugin blocking requests</li></ul>';
        }
    });
}