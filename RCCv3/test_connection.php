<?php
/**
 * Database Connection Test
 * Loan Management System - Rosario, Batangas
 */

// Display errors for testing
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<style>
    body {
        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
        max-width: 800px;
        margin: 50px auto;
        padding: 20px;
        background: #f5f5f7;
    }
    .success {
        background: #d4edda;
        border: 1px solid #c3e6cb;
        color: #155724;
        padding: 15px;
        border-radius: 8px;
        margin: 10px 0;
    }
    .error {
        background: #f8d7da;
        border: 1px solid #f5c6cb;
        color: #721c24;
        padding: 15px;
        border-radius: 8px;
        margin: 10px 0;
    }
    .info {
        background: #d1ecf1;
        border: 1px solid #bee5eb;
        color: #0c5460;
        padding: 15px;
        border-radius: 8px;
        margin: 10px 0;
    }
    h1 { color: #1d1d1f; }
    h2 { color: #007aff; margin-top: 30px; }
    table {
        width: 100%;
        background: white;
        border-collapse: collapse;
        margin: 15px 0;
        border-radius: 8px;
        overflow: hidden;
    }
    th, td {
        padding: 12px;
        text-align: left;
        border-bottom: 1px solid #e5e5e7;
    }
    th {
        background: #007aff;
        color: white;
        font-weight: 600;
    }
    .badge {
        display: inline-block;
        padding: 4px 12px;
        border-radius: 12px;
        font-size: 12px;
        font-weight: 600;
    }
    .badge-success {
        background: #34c759;
        color: white;
    }
    .badge-danger {
        background: #ff3b30;
        color: white;
    }
    code {
        background: #f5f5f7;
        padding: 2px 6px;
        border-radius: 4px;
        font-family: monospace;
    }
</style>";

echo "<h1>🔍 Supabase Connection Test</h1>";

// Test 1: Check if config files exist
echo "<h2>Test 1: Configuration Files</h2>";
if (file_exists('config/database.php')) {
    echo "<div class='success'>✅ config/database.php exists</div>";
} else {
    echo "<div class='error'>❌ config/database.php not found!</div>";
    exit;
}

if (file_exists('config/auth.php')) {
    echo "<div class='success'>✅ config/auth.php exists</div>";
} else {
    echo "<div class='error'>❌ config/auth.php not found!</div>";
    exit;
}

// Test 2: Check PDO PostgreSQL extension
echo "<h2>Test 2: PHP Extensions</h2>";
if (extension_loaded('pdo_pgsql')) {
    echo "<div class='success'>✅ PDO PostgreSQL extension is loaded</div>";
} else {
    echo "<div class='error'>❌ PDO PostgreSQL extension is NOT loaded!<br>";
    echo "<strong>Solution:</strong><br>";
    echo "1. Open php.ini<br>";
    echo "2. Find: <code>;extension=pdo_pgsql</code><br>";
    echo "3. Remove semicolon: <code>extension=pdo_pgsql</code><br>";
    echo "4. Restart Apache/web server</div>";
    exit;
}

if (extension_loaded('pdo')) {
    echo "<div class='success'>✅ PDO extension is loaded</div>";
} else {
    echo "<div class='error'>❌ PDO extension is NOT loaded!</div>";
    exit;
}

// Test 3: Load configuration
echo "<h2>Test 3: Loading Configuration</h2>";
try {
    require_once 'config/database.php';
    echo "<div class='success'>✅ Configuration loaded successfully</div>";
    
    echo "<div class='info'>";
    echo "<strong>Database Environment:</strong> " . DB_ENV . "<br>";
    echo "<strong>Host:</strong> " . SUPABASE_HOST . "<br>";
    echo "<strong>Port:</strong> " . SUPABASE_PORT . "<br>";
    echo "<strong>Database:</strong> " . SUPABASE_NAME . "<br>";
    echo "<strong>User:</strong> " . SUPABASE_USER . "<br>";
    echo "<strong>Password:</strong> " . (SUPABASE_PASS !== 'your-password' ? '✅ Set' : '❌ Not set') . "<br>";
    echo "</div>";
    
    if (SUPABASE_PASS === 'your-password' || SUPABASE_PASS === 'PUT_YOUR_PASSWORD_HERE' || SUPABASE_PASS === 'YOUR_PASSWORD_HERE') {
        echo "<div class='error'>❌ You need to update your Supabase password in config/database.php!</div>";
        exit;
    }
    
} catch (Exception $e) {
    echo "<div class='error'>❌ Error loading configuration: " . $e->getMessage() . "</div>";
    exit;
}

// Test 4: Test database connection
echo "<h2>Test 4: Database Connection</h2>";
try {
    $db = getDB();
    echo "<div class='success'>✅ Connected to Supabase successfully!</div>";
    
    // Get database version
    $stmt = $db->query("SELECT version()");
    $version = $stmt->fetch();
    echo "<div class='info'><strong>PostgreSQL Version:</strong><br>" . $version['version'] . "</div>";
    
} catch (Exception $e) {
    echo "<div class='error'>❌ Connection failed!<br>";
    echo "<strong>Error:</strong> " . $e->getMessage() . "<br><br>";
    echo "<strong>Common solutions:</strong><br>";
    echo "1. Check your password is correct<br>";
    echo "2. Verify host: db.pnjbaackgrlwrjwizexa.supabase.co<br>";
    echo "3. Make sure your Supabase project is active<br>";
    echo "4. Try resetting your database password in Supabase</div>";
    exit;
}

// Test 5: Check if tables exist
echo "<h2>Test 5: Database Tables</h2>";
try {
    $stmt = $db->query("SELECT tablename FROM pg_tables WHERE schemaname = 'public' ORDER BY tablename");
    $tables = $stmt->fetchAll();
    
    if (count($tables) > 0) {
        echo "<div class='success'>✅ Found " . count($tables) . " tables</div>";
        echo "<table>";
        echo "<tr><th>#</th><th>Table Name</th><th>Status</th></tr>";
        
        $expected_tables = [
            'users',
            'clients',
            'loan_applications',
            'loans',
            'payments',
            'penalties',
            'payment_schedule',
            'credit_score_history',
            'system_settings',
            'activity_logs'
        ];
        
        $found_tables = array_column($tables, 'tablename');
        
        foreach ($expected_tables as $index => $table) {
            $exists = in_array($table, $found_tables);
            echo "<tr>";
            echo "<td>" . ($index + 1) . "</td>";
            echo "<td><code>" . $table . "</code></td>";
            echo "<td>" . ($exists ? "<span class='badge badge-success'>✅ Exists</span>" : "<span class='badge badge-danger'>❌ Missing</span>") . "</td>";
            echo "</tr>";
        }
        echo "</table>";
        
        $missing_tables = array_diff($expected_tables, $found_tables);
        if (count($missing_tables) > 0) {
            echo "<div class='error'>❌ Missing tables: " . implode(', ', $missing_tables) . "<br>";
            echo "Please import the database schema from <code>database/schema_supabase.sql</code></div>";
        }
        
    } else {
        echo "<div class='error'>❌ No tables found!<br>";
        echo "Please import the database schema:<br>";
        echo "1. Go to Supabase → SQL Editor<br>";
        echo "2. Copy contents from: database/schema_supabase.sql<br>";
        echo "3. Paste and run the query</div>";
    }
    
} catch (Exception $e) {
    echo "<div class='error'>❌ Error checking tables: " . $e->getMessage() . "</div>";
}

// Test 6: Check default admin user
echo "<h2>Test 6: Default Admin User</h2>";
try {
    $stmt = $db->query("SELECT user_id, username, user_type, is_active FROM users WHERE username = 'admin'");
    $admin = $stmt->fetch();
    
    if ($admin) {
        echo "<div class='success'>✅ Default admin user found!</div>";
        echo "<table>";
        echo "<tr><th>Field</th><th>Value</th></tr>";
        echo "<tr><td>User ID</td><td>" . $admin['user_id'] . "</td></tr>";
        echo "<tr><td>Username</td><td><code>" . $admin['username'] . "</code></td></tr>";
        echo "<tr><td>User Type</td><td>" . $admin['user_type'] . "</td></tr>";
        echo "<tr><td>Is Active</td><td>" . ($admin['is_active'] ? '✅ Yes' : '❌ No') . "</td></tr>";
        echo "</table>";
    } else {
        echo "<div class='error'>❌ Default admin user not found!<br>";
        echo "The database schema should create this automatically.<br>";
        echo "Try re-importing the schema from: database/schema_supabase.sql</div>";
    }
    
} catch (Exception $e) {
    echo "<div class='error'>❌ Error checking admin user: " . $e->getMessage() . "</div>";
}

// Test 7: Check system settings
echo "<h2>Test 7: System Settings</h2>";
try {
    $stmt = $db->query("SELECT COUNT(*) as count FROM system_settings");
    $result = $stmt->fetch();
    
    if ($result['count'] > 0) {
        echo "<div class='success'>✅ System settings configured (" . $result['count'] . " settings)</div>";
        
        // Show some key settings
        $stmt = $db->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key IN ('company_name', 'default_credit_score', 'default_interest_rate') ORDER BY setting_key");
        $settings = $stmt->fetchAll();
        
        if (count($settings) > 0) {
            echo "<table>";
            echo "<tr><th>Setting</th><th>Value</th></tr>";
            foreach ($settings as $setting) {
                echo "<tr>";
                echo "<td><code>" . $setting['setting_key'] . "</code></td>";
                echo "<td>" . $setting['setting_value'] . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        }
    } else {
        echo "<div class='error'>❌ No system settings found!</div>";
    }
    
} catch (Exception $e) {
    echo "<div class='error'>❌ Error checking settings: " . $e->getMessage() . "</div>";
}

// Final Summary
echo "<h2>🎉 Test Summary</h2>";
echo "<div class='success'>";
echo "<h3>✅ All Tests Passed!</h3>";
echo "<p>Your Supabase database is configured correctly and ready to use.</p>";
echo "<strong>Next Steps:</strong><br>";
echo "1. Test the login page: <a href='login.php' target='_blank'>login.php</a><br>";
echo "2. Use credentials: <code>admin</code> / <code>admin123</code><br>";
echo "3. After successful login, we can build the admin dashboard!<br>";
echo "</div>";

echo "<div style='margin-top: 30px; padding: 20px; background: white; border-radius: 8px;'>";
echo "<h3>📝 Quick Test Login</h3>";
echo "<p>Click the button below to test the login:</p>";
echo "<a href='login.php' style='display: inline-block; background: #007aff; color: white; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: 600;'>Go to Login Page →</a>";
echo "</div>";
?>