<?php
/**
 * Manual Sync Endpoint
 * Handles manual synchronization requests from the dashboard
 */

require_once 'database.php';
require_once 'auth.php';
require_once 'realtime_sync.php';

requireAdmin();

header('Content-Type: application/json');

try {
    $sync = new RealTimeSync();
    
    // Check if we can connect to Supabase first
    $connection_test = $sync->testConnection();
    if (!$connection_test['success']) {
        echo json_encode([
            'success' => false,
            'message' => 'Cannot connect to Supabase: ' . $connection_test['message']
        ]);
        exit;
    }
    
    // Perform the sync
    $result = $sync->syncAllPending();
    
    // Get updated stats
    $sync_stats = $sync->getSyncStats();
    
    echo json_encode([
        'success' => $result['success'],
        'message' => $result['message'],
        'details' => $result,
        'stats' => $sync_stats
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Sync error: ' . $e->getMessage()
    ]);
}
?>