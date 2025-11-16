<?php
require_once 'database.php';
require_once 'realtime_sync.php';

header('Content-Type: text/plain');

echo "=== Sync System Test ===\n\n";

$sync = new RealTimeSync();

// Test 1: Internet Connection
echo "1. Internet Connection Test:\n";
$internet = $sync->isInternetConnected();
echo "   " . ($internet ? "✅ CONNECTED" : "❌ DISCONNECTED") . "\n\n";

// Test 2: Supabase Connection
echo "2. Supabase Connection Test:\n";
$supabase_test = $sync->testConnection();
echo "   " . ($supabase_test['success'] ? "✅ CONNECTED" : "❌ DISCONNECTED") . "\n";
if (!$supabase_test['success']) {
    echo "   Error: " . $supabase_test['message'] . "\n";
}
echo "\n";

// Test 3: Sync Stats
echo "3. Sync Statistics:\n";
$stats = $sync->getSyncStats();
echo "   Pending Records: " . $stats['total_pending'] . "\n";
foreach ($stats['by_table'] as $table => $count) {
    echo "   - $table: $count pending\n";
}
echo "\n";

// Test 4: Manual Sync (Optional)
if (isset($_GET['run_sync']) && $internet && $supabase_test['success']) {
    echo "4. Manual Sync Test:\n";
    $result = $sync->cronAutoSync();
    echo "   Result: " . ($result['success'] ? "✅ SUCCESS" : "❌ FAILED") . "\n";
    echo "   Message: " . $result['message'] . "\n";
    if (isset($result['total_synced'])) {
        echo "   Records Synced: " . $result['total_synced'] . "\n";
    }
}