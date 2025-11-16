<?php
require_once 'database.php';

class RealTimeSync {
    private $local_db;
    private $supabase_db;
    
    public function __construct() {
        $this->local_db = getDB();
        $this->supabase_db = getSupabaseDB();
    }
    
    /**
     * Check if internet connection is available
     */
    public function isInternetConnected($timeout = 5) {
        $connected = @fsockopen("8.8.8.8", 53, $errno, $errstr, $timeout);
        if ($connected) {
            fclose($connected);
            return true;
        }
        return false;
    }
    
    /**
     * Check if Supabase session pooler is reachable
     */
    public function isSupabaseReachable() {
        if (!$this->isInternetConnected()) {
            return false;
        }
        
        return $this->testConnection()['success'];
    }
    
    /**
     * Test Supabase session pooler connection
     */
    public function testConnection() {
        if (!$this->supabase_db) {
            return ['success' => false, 'message' => 'No Supabase session pooler connection'];
        }
        
        try {
            $this->supabase_db->exec("SET application_name = 'rcc_connection_test'");
            $stmt = $this->supabase_db->query("SELECT 1 as test");
            $result = $stmt->fetch();
            
            return [
                'success' => true, 
                'message' => 'Session pooler connection successful'
            ];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Auto-sync all pending records when internet is available
     */
    public function cronAutoSync() {
        error_log("🔄 CRON: Starting automatic sync check via session pooler");
        
        // Check internet connection
        if (!$this->isInternetConnected()) {
            error_log("❌ CRON: No internet connection - skipping sync");
            return [
                'success' => false,
                'message' => 'No internet connection',
                'synced_count' => 0
            ];
        }
        
        // Check Supabase session pooler connection
        if (!$this->isSupabaseReachable()) {
            error_log("❌ CRON: Supabase session pooler unreachable - skipping sync");
            return [
                'success' => false,
                'message' => 'Supabase session pooler unreachable',
                'synced_count' => 0
            ];
        }
        
        error_log("✅ CRON: Internet and session pooler connected - starting sync");
        
        // Sync all pending records
        $result = $this->syncAllPending();
        
        // Log results
        if ($result['success']) {
            error_log("✅ CRON: Sync completed via session pooler - {$result['total_synced']} records synced");
        } else {
            error_log("❌ CRON: Sync failed - {$result['message']}");
        }
        
        return $result;
    }
    
    /**
     * Sync all pending records with improved error handling
     */
    public function syncAllPending() {
        if (!$this->supabase_db) {
            return ['success' => false, 'message' => 'Supabase session pooler not connected'];
        }
        
        $tables_to_sync = ['users', 'clients', 'loan_applications', 'loans', 'payments', 'payment_schedule'];
        $results = [];
        $total_synced = 0;
        $total_failed = 0;
        $detailed_errors = [];
        
        foreach ($tables_to_sync as $table) {
            error_log("🔄 Starting sync for table: $table");
            $result = $this->syncTableWithRetry($table);
            $results[$table] = $result;
            $total_synced += $result['synced_count'];
            $total_failed += count($result['errors']);
            
            // Collect detailed errors
            if (!empty($result['errors'])) {
                $detailed_errors[$table] = $result['errors'];
            }
            
            error_log("📊 Table $table: {$result['synced_count']} synced, " . count($result['errors']) . " failed");
        }
        
        // Update last sync timestamp
        $this->updateLastSyncTimestamp();
        
        return [
            'success' => $total_failed == 0,
            'message' => "Sync completed. Success: $total_synced, Failed: $total_failed",
            'details' => $results,
            'total_synced' => $total_synced,
            'total_failed' => $total_failed,
            'detailed_errors' => $detailed_errors
        ];
    }
    
    /**
     * Sync table with retry mechanism for failed records
     */
    private function syncTableWithRetry($table_name, $batch_size = 50, $max_retries = 2) {
        $primary_key = $this->getPrimaryKey($table_name);
        $synced_count = 0;
        $errors = [];
        $retry_count = 0;
        
        // Initial sync attempt
        $result = $this->syncTable($table_name, $batch_size);
        $synced_count += $result['synced_count'];
        $errors = array_merge($errors, $result['errors']);
        
        // Retry failed records
        $failed_records = $this->extractFailedRecordIds($result['errors'], $table_name);
        
        while (!empty($failed_records) && $retry_count < $max_retries) {
            $retry_count++;
            error_log("🔄 Retry $retry_count for $table_name: " . count($failed_records) . " failed records");
            
            $retry_result = $this->syncSpecificRecords($table_name, $failed_records);
            $synced_count += $retry_result['synced_count'];
            $errors = array_merge($errors, $retry_result['errors']);
            
            // Get remaining failed records for next retry
            $failed_records = $this->extractFailedRecordIds($retry_result['errors'], $table_name);
        }
        
        return [
            'synced_count' => $synced_count,
            'errors' => $errors,
            'pending_remaining' => $this->getPendingCountForTable($table_name),
            'retry_attempts' => $retry_count
        ];
    }
    
    /**
     * Extract record IDs from error messages for retry
     */
    private function extractFailedRecordIds($errors, $table_name) {
        $record_ids = [];
        $primary_key = $this->getPrimaryKey($table_name);
        
        foreach ($errors as $error) {
            // Extract ID from error message like "Failed to sync users ID: 123 - Error message"
            if (preg_match('/ID:?\s*(\d+)/', $error, $matches)) {
                $record_ids[] = $matches[1];
            }
        }
        
        return array_unique($record_ids);
    }
    
    /**
     * Sync specific records by their IDs
     */
    private function syncSpecificRecords($table_name, $record_ids) {
        if (empty($record_ids) || !$this->supabase_db) {
            return ['synced_count' => 0, 'errors' => []];
        }
        
        $primary_key = $this->getPrimaryKey($table_name);
        $synced_count = 0;
        $errors = [];
        $placeholders = implode(',', array_fill(0, count($record_ids), '?'));
        
        try {
            // Get the specific failed records
            $sql = "SELECT * FROM $table_name WHERE $primary_key IN ($placeholders)";
            $stmt = $this->local_db->prepare($sql);
            $stmt->execute($record_ids);
            $records = $stmt->fetchAll();
            
            $this->supabase_db->beginTransaction();
            $this->supabase_db->exec("SET application_name = 'rcc_retry_sync'");
            
            foreach ($records as $record) {
                try {
                    // Try the improved upsert first
                    $result = $this->upsertToSupabaseImproved($table_name, $record);
                    
                    if ($result['success']) {
                        $synced_count++;
                        $this->markRecordAsSynced($table_name, $record[$primary_key]);
                        $this->logSync($table_name, $record[$primary_key], 'success', 'Synced after retry');
                    } else {
                        // Try alternative method
                        $alt_result = $this->upsertAlternativeMethod($table_name, $record);
                        
                        if ($alt_result['success']) {
                            $synced_count++;
                            $this->markRecordAsSynced($table_name, $record[$primary_key]);
                            $this->logSync($table_name, $record[$primary_key], 'success', 'Synced with alternative method');
                        } else {
                            $error_msg = "Primary: {$result['message']}, Alternative: {$alt_result['message']}";
                            $errors[] = "Failed to sync $table_name ID: " . $record[$primary_key] . " - " . $error_msg;
                            $this->logSync($table_name, $record[$primary_key], 'failed', $error_msg);
                        }
                    }
                } catch (Exception $e) {
                    $errors[] = "Exception syncing $table_name ID: " . $record[$primary_key] . " - " . $e->getMessage();
                    $this->logSync($table_name, $record[$primary_key], 'failed', $e->getMessage());
                }
            }
            
            $this->supabase_db->commit();
            
        } catch (Exception $e) {
            if ($this->supabase_db->inTransaction()) {
                $this->supabase_db->rollBack();
            }
            $errors[] = "Retry batch failed: " . $e->getMessage();
        }
        
        return [
            'synced_count' => $synced_count,
            'errors' => $errors
        ];
    }
    
    /**
     * Sync a specific table
     */
    public function syncTable($table_name, $batch_size = 50) {
        if (!$this->supabase_db) {
            return [
                'synced_count' => 0,
                'errors' => ['Session pooler not connected'],
                'pending_remaining' => 0
            ];
        }
        
        $primary_key = $this->getPrimaryKey($table_name);
        $synced_count = 0;
        $errors = [];
        
        try {
            // Start session
            $this->supabase_db->beginTransaction();
            $this->supabase_db->exec("SET application_name = 'rcc_batch_sync'");
            
            $pending_records = $this->getPendingRecords($table_name, $batch_size);
            error_log("📋 Found " . count($pending_records) . " pending records for $table_name");
            
            foreach ($pending_records as $index => $record) {
                try {
                    $result = $this->upsertToSupabaseImproved($table_name, $record);
                    
                    if ($result['success']) {
                        $synced_count++;
                        $this->markRecordAsSynced($table_name, $record[$primary_key]);
                        $this->logSync($table_name, $record[$primary_key], 'success', 'Synced via session pooler');
                    } else {
                        $errors[] = "Failed to sync $table_name ID: " . $record[$primary_key] . " - " . $result['message'];
                        $this->logSync($table_name, $record[$primary_key], 'failed', $result['message']);
                    }
                } catch (Exception $e) {
                    $errors[] = "Exception syncing $table_name ID: " . $record[$primary_key] . " - " . $e->getMessage();
                    $this->logSync($table_name, $record[$primary_key], 'failed', $e->getMessage());
                }
            }
            
            // Commit the batch
            $this->supabase_db->commit();
            
            error_log("✅ Batch sync: $synced_count records synced from $table_name");
            
        } catch (Exception $e) {
            if ($this->supabase_db->inTransaction()) {
                $this->supabase_db->rollBack();
            }
            error_log("❌ Batch sync failed for $table_name: " . $e->getMessage());
            $errors[] = "Transaction failed: " . $e->getMessage();
        }
        
        return [
            'synced_count' => $synced_count,
            'errors' => $errors,
            'pending_remaining' => $this->getPendingCountForTable($table_name)
        ];
    }
    
    /**
     * Improved UPSERT method with better error handling
     */
    private function upsertToSupabaseImproved($table_name, $record) {
        try {
            $primary_key = $this->getPrimaryKey($table_name);
            
            // Clean the record data
            $clean_record = $this->cleanRecordData($record);
            
            if (empty($clean_record)) {
                return ['success' => false, 'message' => 'No valid data to sync'];
            }
            
            // Build the UPSERT query
            $columns = implode(', ', array_keys($clean_record));
            $placeholders = ':' . implode(', :', array_keys($clean_record));
            
            // Build update clause
            $updates = [];
            foreach (array_keys($clean_record) as $column) {
                if ($column !== $primary_key) {
                    $updates[] = "$column = EXCLUDED.$column";
                }
            }
            $update_clause = implode(', ', $updates);
            
            $sql = "INSERT INTO $table_name ($columns) VALUES ($placeholders) 
                    ON CONFLICT ($primary_key) DO UPDATE SET $update_clause";
            
            $stmt = $this->supabase_db->prepare($sql);
            
            // Bind parameters with proper typing
            foreach ($clean_record as $key => $value) {
                if ($value === null) {
                    $stmt->bindValue(":$key", null, PDO::PARAM_NULL);
                } else {
                    $stmt->bindValue(":$key", $value);
                }
            }
            
            $stmt->execute();
            
            return ['success' => true];
            
        } catch (Exception $e) {
            $error_msg = $e->getMessage();
            error_log("UPSERT Error for $table_name: $error_msg");
            return ['success' => false, 'message' => $error_msg];
        }
    }
    
    /**
     * Alternative UPSERT method using separate INSERT/UPDATE
     */
    private function upsertAlternativeMethod($table_name, $record) {
        try {
            $primary_key = $this->getPrimaryKey($table_name);
            $clean_record = $this->cleanRecordData($record);
            
            if (empty($clean_record)) {
                return ['success' => false, 'message' => 'No valid data to sync'];
            }
            
            // First try to update
            $update_success = $this->updateRecordInSupabase($table_name, $clean_record, $primary_key);
            
            if ($update_success) {
                return ['success' => true];
            }
            
            // If update failed (record doesn't exist), try insert
            $insert_success = $this->insertRecordToSupabase($table_name, $clean_record);
            
            if ($insert_success) {
                return ['success' => true];
            }
            
            return ['success' => false, 'message' => 'Both update and insert failed'];
            
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
    
    /**
     * Update record in Supabase
     */
    private function updateRecordInSupabase($table_name, $record, $primary_key) {
        try {
            $updates = [];
            $params = [];
            
            foreach ($record as $key => $value) {
                if ($key !== $primary_key) {
                    $updates[] = "$key = :$key";
                }
                $params[":$key"] = $value;
            }
            
            $params[":primary_key"] = $record[$primary_key];
            
            $sql = "UPDATE $table_name SET " . implode(', ', $updates) . 
                   " WHERE $primary_key = :primary_key";
            
            $stmt = $this->supabase_db->prepare($sql);
            $stmt->execute($params);
            
            return $stmt->rowCount() > 0;
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Insert record to Supabase
     */
    private function insertRecordToSupabase($table_name, $record) {
        try {
            $columns = implode(', ', array_keys($record));
            $placeholders = ':' . implode(', :', array_keys($record));
            
            $sql = "INSERT INTO $table_name ($columns) VALUES ($placeholders)";
            $stmt = $this->supabase_db->prepare($sql);
            
            foreach ($record as $key => $value) {
                if ($value === null) {
                    $stmt->bindValue(":$key", null, PDO::PARAM_NULL);
                } else {
                    $stmt->bindValue(":$key", $value);
                }
            }
            
            $stmt->execute();
            return true;
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Clean record data for sync
     */
    private function cleanRecordData($record) {
        $cleaned = [];
        
        foreach ($record as $key => $value) {
            // Skip invalid keys and sync-related columns
            if ($key === 'last_sync_at' || $key === 'sync_status') {
                continue;
            }
            
            // Handle different data types
            if (is_bool($value)) {
                $cleaned[$key] = $value ? 1 : 0;
            } elseif ($value === '' || $value === 'NULL') {
                $cleaned[$key] = null;
            } else {
                $cleaned[$key] = $value;
            }
        }
        
        return $cleaned;
    }
    
    /**
     * Get pending records for sync
     */
    private function getPendingRecords($table_name, $limit = 50) {
        $primary_key = $this->getPrimaryKey($table_name);
        
        // Use timestamp-based sync or fallback to all records
        if ($this->hasTimestampColumn($table_name)) {
            $timestamp_column = $this->getTimestampColumn($table_name);
            $last_sync = $this->getLastSyncTimestamp();
            
            $sql = "SELECT * FROM $table_name 
                    WHERE $timestamp_column > ? 
                    ORDER BY $timestamp_column ASC 
                    LIMIT $limit";
            $stmt = $this->local_db->prepare($sql);
            $stmt->execute([$last_sync]);
        } else {
            // Fallback: get all records
            $sql = "SELECT * FROM $table_name 
                    ORDER BY $primary_key ASC 
                    LIMIT $limit";
            $stmt = $this->local_db->prepare($sql);
            $stmt->execute();
        }
        
        return $stmt->fetchAll();
    }
    
    /**
     * Check if table has timestamp column
     */
    private function hasTimestampColumn($table_name) {
        $timestamp_columns = ['created_at', 'updated_at', 'application_date', 'due_date'];
        
        try {
            $sql = "SHOW COLUMNS FROM $table_name";
            $stmt = $this->local_db->query($sql);
            $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            foreach ($timestamp_columns as $timestamp_col) {
                if (in_array($timestamp_col, $columns)) {
                    return true;
                }
            }
        } catch (Exception $e) {
            error_log("Error checking timestamp columns: " . $e->getMessage());
        }
        
        return false;
    }
    
    /**
     * Get timestamp column for table
     */
    private function getTimestampColumn($table_name) {
        $timestamp_columns = [
            'users' => 'updated_at',
            'clients' => 'updated_at',
            'loan_applications' => 'updated_at',
            'loans' => 'updated_at',
            'payments' => 'updated_at',
            'payment_schedule' => 'due_date'
        ];
        
        return $timestamp_columns[$table_name] ?? 'updated_at';
    }
    
    /**
     * Mark record as synced in local database
     */
    private function markRecordAsSynced($table_name, $record_id) {
        $primary_key = $this->getPrimaryKey($table_name);
        
        try {
            // Try to update last_sync_at if column exists
            if ($this->columnExists($table_name, 'last_sync_at')) {
                $sql = "UPDATE $table_name SET last_sync_at = CURRENT_TIMESTAMP 
                        WHERE $primary_key = ?";
                $stmt = $this->local_db->prepare($sql);
                $stmt->execute([$record_id]);
            }
        } catch (Exception $e) {
            // Silently fail - this is non-critical
        }
    }
    
    /**
     * Check if a column exists in a table
     */
    private function columnExists($table_name, $column_name) {
        try {
            $sql = "SELECT COUNT(*) as count FROM information_schema.columns 
                    WHERE table_name = ? AND column_name = ?";
            $stmt = $this->local_db->prepare($sql);
            $stmt->execute([$table_name, $column_name]);
            $result = $stmt->fetch();
            return ($result['count'] > 0);
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Get primary key for table
     */
    private function getPrimaryKey($table_name) {
        $primary_keys = [
            'users' => 'user_id',
            'clients' => 'client_id',
            'loan_applications' => 'application_id',
            'loans' => 'loan_id',
            'payments' => 'payment_id',
            'payment_schedule' => 'schedule_id'
        ];
        
        return $primary_keys[$table_name] ?? 'id';
    }
    
    /**
     * Log sync activity
     */
    private function logSync($table_name, $record_id, $status, $message, $action = 'SYNC') {
        try {
            $sql = "INSERT INTO sync_log (table_name, record_id, action, sync_status, error_message, created_at) 
                    VALUES (:table_name, :record_id, :action, :status, :message, CURRENT_TIMESTAMP)";
            $stmt = $this->local_db->prepare($sql);
            $stmt->execute([
                'table_name' => $table_name,
                'record_id' => $record_id,
                'action' => $action,
                'status' => $status,
                'message' => $message
            ]);
        } catch (Exception $e) {
            error_log("Failed to log sync: " . $e->getMessage());
        }
    }
    
    /**
     * Get count of pending records for a table
     */
    private function getPendingCountForTable($table_name) {
        if (!$this->local_db) return 0;
        
        try {
            if ($this->hasTimestampColumn($table_name)) {
                $timestamp_column = $this->getTimestampColumn($table_name);
                $last_sync = $this->getLastSyncTimestamp();
                $sql = "SELECT COUNT(*) as count FROM $table_name WHERE $timestamp_column > ?";
                $stmt = $this->local_db->prepare($sql);
                $stmt->execute([$last_sync]);
            } else {
                $sql = "SELECT COUNT(*) as count FROM $table_name";
                $stmt = $this->local_db->query($sql);
            }
            
            $result = $stmt->fetch();
            return $result['count'] ?? 0;
            
        } catch (Exception $e) {
            error_log("Error getting pending count for $table_name: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Get last sync timestamp from system_settings
     */
    private function getLastSyncTimestamp() {
        try {
            $sql = "SELECT setting_value FROM system_settings WHERE setting_key = 'last_sync_timestamp'";
            $stmt = $this->local_db->query($sql);
            $result = $stmt->fetch();
            return $result['setting_value'] ?? '2000-01-01 00:00:00';
        } catch (Exception $e) {
            return '2000-01-01 00:00:00';
        }
    }
    
    /**
     * Update last sync timestamp in system_settings
     */
    private function updateLastSyncTimestamp() {
        try {
            $current_time = date('Y-m-d H:i:s');
            $sql = "INSERT INTO system_settings (setting_key, setting_value, setting_description, updated_at) 
                    VALUES ('last_sync_timestamp', :current_time, 'Last automatic sync timestamp', CURRENT_TIMESTAMP) 
                    ON CONFLICT (setting_key) DO UPDATE SET 
                    setting_value = :current_time,
                    updated_at = CURRENT_TIMESTAMP";
            $stmt = $this->local_db->prepare($sql);
            $stmt->execute(['current_time' => $current_time]);
        } catch (Exception $e) {
            error_log("Error updating last sync timestamp: " . $e->getMessage());
        }
    }
    
    /**
     * Get detailed error analysis
     */
    public function getErrorAnalysis() {
        try {
            $sql = "SELECT table_name, sync_status, COUNT(*) as error_count, 
                    MAX(created_at) as last_error, 
                    GROUP_CONCAT(DISTINCT error_message) as error_messages
                    FROM sync_log 
                    WHERE sync_status = 'failed' 
                    AND created_at > DATE_SUB(NOW(), INTERVAL 1 DAY)
                    GROUP BY table_name, sync_status
                    ORDER BY error_count DESC";
            
            $stmt = $this->local_db->query($sql);
            return $stmt->fetchAll();
        } catch (Exception $e) {
            return [];
        }
    }
    
    /**
     * Get sync statistics for dashboard
     */
    public function getSyncStats() {
        $stats = [
            'total_pending' => 0,
            'by_table' => [],
            'last_sync' => null,
            'internet_connected' => $this->isInternetConnected(),
            'supabase_connected' => $this->isSupabaseReachable(),
            'session_pooler' => true,
            'recent_errors' => $this->getErrorAnalysis()
        ];
        
        $tables = ['users', 'clients', 'loan_applications', 'loans', 'payments', 'payment_schedule'];
        
        foreach ($tables as $table) {
            $count = $this->getPendingCountForTable($table);
            $stats['by_table'][$table] = $count;
            $stats['total_pending'] += $count;
        }
        
        // Get last sync timestamp
        try {
            $sql = "SELECT setting_value FROM system_settings WHERE setting_key = 'last_sync_timestamp'";
            $stmt = $this->local_db->query($sql);
            $result = $stmt->fetch();
            $stats['last_sync'] = $result['setting_value'] ?? null;
        } catch (Exception $e) {
            error_log("Error getting last sync timestamp: " . $e->getMessage());
        }
        
        return $stats;
    }
}