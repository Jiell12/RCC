<?php
/**
 * Command Line Sync Test
 * Run: php test_sync_cli.php
 */

// Fix the base path - adjust according to your structure
define('BASE_PATH', realpath(dirname(__FILE__) . '/..')); // Go up one level from config folder

// Fix the require paths
require_once BASE_PATH . '/config/database.php';
require_once BASE_PATH . '/config/realtime_sync.php';

function print_test($title, $success, $message = '') {
    $icon = $success ? "✅" : "❌";
    $status = $success ? "PASS" : "FAIL";
    echo "$icon [$status] $title\n";
    if ($message) {
        echo "   → $message\n";
    }
    echo "\n";
}

echo "🔄 Sync System Test - CLI Mode\n";
echo "===============================\n\n";

$sync = new RealTimeSync();

// Test 1: Internet
$internet = $sync->isInternetConnected();
print_test("Internet Connection", $internet, 
    $internet ? "Connected to internet" : "No internet connection");

// Test 2: Supabase
$supabase_test = $sync->testConnection();
print_test("Supabase Connection", $supabase_test['success'], 
    $supabase_test['success'] ? "Supabase is reachable" : $supabase_test['message']);

// Test 3: Sync Stats
try {
    $stats = $sync->getSyncStats();
    print_test("Sync Statistics", true, 
        "Total pending: " . ($stats['total_pending'] ?? 0) . " records");
    
    // Show table breakdown
    if (isset($stats['by_table'])) {
        foreach ($stats['by_table'] as $table => $count) {
            echo "      - $table: $count pending\n";
        }
    }
} catch (Exception $e) {
    print_test("Sync Statistics", false, "Error: " . $e->getMessage());
}

// Test 4: Manual Sync
if ($internet && $supabase_test['success']) {
    echo "🚀 Running manual sync...\n";
    try {
        $result = $sync->cronAutoSync();
        print_test("Manual Sync Test", $result['success'], $result['message']);
        
        if (isset($result['details'])) {
            echo "📊 Detailed Results:\n";
            foreach ($result['details'] as $table => $table_result) {
                echo "   - $table: {$table_result['synced_count']} synced, " . 
                     count($table_result['errors']) . " errors\n";
            }
        }
    } catch (Exception $e) {
        print_test("Manual Sync Test", false, "Error: " . $e->getMessage());
    }
} else {
    echo "⏸️  Skipping sync test - internet or Supabase not available\n";
}

echo "🏁 Test completed\n";