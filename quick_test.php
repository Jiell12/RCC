<?php
/**
 * Quick Sync Test - Place this in your ROOT directory
 * Run: php quick_test.php
 */

echo "🔍 Quick Sync System Test\n";
echo "=========================\n\n";

// Check if required files exist
$required_files = [
    'config/database.php',
    'config/realtime_sync.php'
];

foreach ($required_files as $file) {
    if (file_exists($file)) {
        echo "✅ Found: $file\n";
    } else {
        echo "❌ Missing: $file\n";
    }
}

echo "\n";

// Try to load the sync system
try {
    require_once 'config/database.php';
    require_once 'config/realtime_sync.php';
    
    echo "✅ Files loaded successfully\n\n";
    
    $sync = new RealTimeSync();
    
    // Test internet
    $internet = $sync->isInternetConnected();
    echo "🌐 Internet: " . ($internet ? "✅ CONNECTED" : "❌ DISCONNECTED") . "\n";
    
    // Test Supabase
    $supabase = $sync->testConnection();
    echo "🗄️  Supabase: " . ($supabase['success'] ? "✅ CONNECTED" : "❌ DISCONNECTED") . "\n";
    if (!$supabase['success']) {
        echo "   Error: " . $supabase['message'] . "\n";
    }
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}

echo "\n🏁 Test completed\n";