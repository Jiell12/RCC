<?php
/**
 * Database Configuration - Using Supabase Session Pooler
 */

define('DB_ENV', 'localhost');

// Localhost PostgreSQL
define('LOCALHOST_HOST', '127.0.0.1');
define('LOCALHOST_PORT', '5432');
define('LOCALHOST_USER', 'postgres');
define('LOCALHOST_PASS', 'Admin123456789');
define('LOCALHOST_NAME', 'rcc_backup2');

// Supabase Configuration - USING SESSION POOLER
define('SUPABASE_HOST', 'aws-1-ap-southeast-1.pooler.supabase.com'); // Session pooler host
define('SUPABASE_PORT', '6543'); // Session pooler port
define('SUPABASE_USER', 'postgres.rdoklmochlbkvoscpczl');
define('SUPABASE_PASS', 'Jayellubian2022'); // Your actual password
define('SUPABASE_NAME', 'postgres');
// Add session-specific settings
define('SUPABASE_APP_NAME', 'RCC LMS'); // Identify your app in pooler


class Database {
    private static $instance = null;
    private $local_connection;
    private $supabase_connection;
    
    private function __construct() {
        try {
            $this->connectLocalhost();
            $this->connectSupabase();
        } catch (Exception $e) {
            error_log("Database connection error: " . $e->getMessage());
            throw new Exception("Database connection failed");
        }
    }
    
    private function connectSupabase() {
        try {
            $dsn = "pgsql:host=" . SUPABASE_HOST . ";port=" . SUPABASE_PORT . ";dbname=" . SUPABASE_NAME;
            
            $this->supabase_connection = new PDO($dsn, SUPABASE_USER, SUPABASE_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 10,
                PDO::ATTR_PERSISTENT => false,
                PDO::ATTR_EMULATE_PREPARES => false
            ]);
            
            // Set session characteristics for pooler
            $this->supabase_connection->exec("SET application_name = '" . SUPABASE_APP_NAME . "'");
            
            error_log("✅ Supabase session pooler connection successful");
        } catch (Exception $e) {
            error_log("❌ Supabase session pooler connection failed: " . $e->getMessage());
            $this->supabase_connection = null;
        }
    }
    
    private function connectLocalhost() {
        $dsn = "pgsql:host=" . LOCALHOST_HOST . ";port=" . LOCALHOST_PORT . ";dbname=" . LOCALHOST_NAME;
        $this->local_connection = new PDO($dsn, LOCALHOST_USER, LOCALHOST_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->local_connection;
    }
    
    public function getSupabaseConnection() {
        return $this->supabase_connection;
    }
    
    public function isSupabaseConnected() {
        return $this->supabase_connection !== null;
    }
    
    private function __clone() {}
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }
}

// ✅ ADD THESE HELPER FUNCTIONS:
function getDB() {
    return Database::getInstance()->getConnection();
}

function getSupabaseDB() {
    return Database::getInstance()->getSupabaseConnection();
}

function isSupabaseConnected() {
    return Database::getInstance()->isSupabaseConnected();
}