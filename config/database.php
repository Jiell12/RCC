<?php
/**
 * Database Configuration - Supabase Only
 */

// Supabase Configuration - USING SESSION POOLER
define('SUPABASE_HOST', 'aws-1-ap-southeast-2.pooler.supabase.com'); // Session pooler host
define('SUPABASE_PORT', '6543'); // Session pooler port
define('SUPABASE_USER', 'postgres.svlvmnqkhmauqguskxfs');
define('SUPABASE_PASS', 'Admin123456789'); // Your actual password
define('SUPABASE_NAME', 'postgres');
define('SUPABASE_APP_NAME', 'RCC_BASE'); // Identify your app in pooler

class Database {
    private static $instance = null;
    private $connection;
    
    private function __construct() {
        try {
            $this->connectSupabase();
        } catch (Exception $e) {
            error_log("Database connection error: " . $e->getMessage());
            throw new Exception("Database connection failed");
        }
    }
    
    private function connectSupabase() {
        $dsn = "pgsql:host=" . SUPABASE_HOST . ";port=" . SUPABASE_PORT . ";dbname=" . SUPABASE_NAME;
        
        $this->connection = new PDO($dsn, SUPABASE_USER, SUPABASE_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 10,
            PDO::ATTR_PERSISTENT => false,
            PDO::ATTR_EMULATE_PREPARES => false
        ]);
        
        // Set session characteristics for pooler
        $this->connection->exec("SET application_name = '" . SUPABASE_APP_NAME . "'");
        
        error_log("✅ Supabase session pooler connection successful");
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->connection;
    }
    
    public function isConnected() {
        return $this->connection !== null;
    }
    
    private function __clone() {}
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }
}

// Helper functions
function getDB() {
    return Database::getInstance()->getConnection();
}

function isDBConnected() {
    return Database::getInstance()->isConnected();
}