<?php
require_once(__DIR__ . '/../../config/database.php');
$db = getDB();

try {
    // Check for payments due today - POSTGRESQL VERSION
    $stmt = $db->query("
        SELECT 
            ps.schedule_id,
            l.loan_id,
            c.first_name,
            c.last_name,
            c.contact_number,
            ps.due_date,
            ps.scheduled_amount
        FROM payment_schedule ps
        JOIN loans l ON ps.loan_id = l.loan_id
        JOIN clients c ON l.client_id = c.client_id
        WHERE ps.due_date = CURRENT_DATE
        AND ps.payment_status = 'pending'
        AND l.loan_status = 'active'
    ");
    $due_payments = $stmt->fetchAll();
    
    $notification_count = 0;
    
    foreach ($due_payments as $payment) {
        // Log due payment notification
        $log_stmt = $db->prepare("
            INSERT INTO activity_logs (action_type, description, created_at)
            VALUES ('SYSTEM', 'Payment due today: " . $payment['first_name'] . " " . $payment['last_name'] . " - ₱" . number_format($payment['scheduled_amount'], 2) . "', NOW())
        ");
        $log_stmt->execute();
        
        $notification_count++;
        
        // Here you can add SMS/Email notifications
        // sendSMS($payment['contact_number'], "Reminder: Your payment of ₱" . number_format($payment['scheduled_amount'], 2) . " is due today.");
    }
    
    echo "Success: Found " . $notification_count . " payments due today\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>