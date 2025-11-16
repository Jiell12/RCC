<?php
/**
 * AJAX Handler - Dismiss Penalty Notifications
 * Marks today's penalty notifications as read
 */

require_once '../../config/database.php';
require_once '../../config/auth.php';

requireAdmin();

header('Content-Type: application/json');

$db = getDB();

try {
    // Mark all today's penalty notifications as read
    $stmt = $db->prepare("
        UPDATE penalty_notifications 
        SET is_read = TRUE,
            read_at = CURRENT_TIMESTAMP,
            read_by = ?
        WHERE DATE(created_at) = CURRENT_DATE
        AND is_read = FALSE
    ");
    
    $stmt->execute([$_SESSION['user_id']]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Notifications dismissed',
        'dismissed_count' => $stmt->rowCount()
    ]);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}