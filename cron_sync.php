<?php
/**
 * Cron Job for Automatic Database Sync
 * Run this manually to test: php cron_sync.php
 */

// Set longer execution time for sync
set_time_limit(300); // 5 minutes

// Fix the base path - use the directory where this file is located
define('BASE_PATH', realpath(dirname(__FILE__)));

// Fix the require paths - use correct relative paths
require_once BASE_PATH . '/config/database.php';
require_once BASE_PATH . '/config/realtime_sync.php';

// Ensure logs directory exists
$log_dir = BASE_PATH . '/logs';
if (!is_dir($log_dir)) {
    mkdir($log_dir, 0755, true);
}

function cron_log($message) {
    $timestamp = date('Y-m-d H:i:s');
    $log_message = "[$timestamp] $message" . PHP_EOL;
    
    // Log to file
    file_put_contents(BASE_PATH . '/logs/cron_sync.log', $log_message, FILE_APPEND | LOCK_EX);
    
    // Also output to console if running manually
    if (php_sapi_name() === 'cli') {
        echo $log_message;
    }
}

// Main execution
try {
    cron_log("🚀 CRON JOB STARTED: Automatic sync via session pooler");
    
    $sync = new RealTimeSync();
    
    // Get pre-sync stats
    $stats_before = $sync->getSyncStats();
    cron_log("📊 Pre-sync status: {$stats_before['total_pending']} pending records");
    
    // Run the sync
    $result = $sync->cronAutoSync();
    
    // Get post-sync stats
    $stats_after = $sync->getSyncStats();
    
    if ($result['success']) {
        cron_log("✅ SYNC SUCCESS: {$result['total_synced']} records synced");
        cron_log("📊 Post-sync status: {$stats_after['total_pending']} pending records remaining");
        
        // Log detailed results
        if (isset($result['details'])) {
            foreach ($result['details'] as $table => $table_result) {
                cron_log("   📋 $table: {$table_result['synced_count']} synced, " . 
                        count($table_result['errors']) . " errors, " .
                        "{$table_result['pending_remaining']} remaining");
            }
        }
    } else {
        cron_log("❌ SYNC COMPLETED WITH ISSUES: {$result['message']}");
    }
    
    cron_log("🏁 CRON JOB COMPLETED");

} catch (Exception $e) {
    cron_log("💥 CRITICAL ERROR: " . $e->getMessage());
    cron_log("🏁 CRON JOB TERMINATED ABNORMALLY");
}