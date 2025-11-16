<?php
/**
 * Daily Payment Accumulation Job - Enhanced with Smart Execution
 * Only runs when there are actual missed payments
 * Shows dashboard notifications when accumulation is needed
 * TEST MODE: Modified for 12:23 PM testing
 */

require_once(__DIR__ . '/../../config/database.php');

// Get database connection
$db = getDB();

// Log output
$log_file = __DIR__ . '/../logs/payment_accumulation_' . date('Y-m-d') . '.log';
$log_output = '';

function logMessage($message) {
    global $log_output;
    $timestamp = date('Y-m-d H:i:s');
    $formatted = "[{$timestamp}] {$message}\n";
    echo $formatted;
    $log_output .= $formatted;
}

logMessage("=== Daily Payment Accumulation Job ===");
logMessage("Started at: " . date('Y-m-d H:i:s'));
logMessage("🟡 TEST MODE: Running at 12:23 PM");

// ✅ TEMPORARILY DISABLED FOR TESTING: Check if accumulation already ran today
/*
try {
    $stmt = $db->prepare("
        SELECT created_at 
        FROM activity_logs 
        WHERE action_type = 'SYSTEM' 
        AND description LIKE '%Daily accumulation job completed%'
        AND DATE(created_at) = CURRENT_DATE
        ORDER BY created_at DESC 
        LIMIT 1
    ");
    $stmt->execute();
    $existing_run = $stmt->fetch();
    
    if ($existing_run) {
        logMessage("✅ Accumulation already ran today at: " . $existing_run['created_at']);
        logMessage("💤 Skipping duplicate execution");
        
        // Save log and exit gracefully
        $log_dir = __DIR__ . '/../logs';
        if (!is_dir($log_dir)) mkdir($log_dir, 0755, true);
        file_put_contents($log_file, $log_output);
        exit(0);
    }
} catch (Exception $e) {
    logMessage("⚠️ Could not check previous runs: " . $e->getMessage());
}

*/
// ✅ SMART CHECK 2: Check if there are actually any missed payments
$total_missed_payments = 0;
$loans_with_missed = 0;

try {
    // Count total missed payments
    $stmt = $db->query("
        SELECT COUNT(*) as missed_count
        FROM payment_schedule ps
        JOIN loans l ON ps.loan_id = l.loan_id
        WHERE ps.due_date < CURRENT_DATE
        AND ps.payment_status = 'pending'
        AND l.loan_status = 'active'
        AND l.payment_frequency = 'daily'
    ");
    $result = $stmt->fetch();
    $total_missed_payments = $result['missed_count'];
    
    // Count loans with missed payments
    $stmt = $db->query("
        SELECT COUNT(DISTINCT ps.loan_id) as loan_count
        FROM payment_schedule ps
        JOIN loans l ON ps.loan_id = l.loan_id
        WHERE ps.due_date < CURRENT_DATE
        AND ps.payment_status = 'pending'
        AND l.loan_status = 'active'
        AND l.payment_frequency = 'daily'
    ");
    $result = $stmt->fetch();
    $loans_with_missed = $result['loan_count'];
    
    if ($total_missed_payments == 0) {
        logMessage("ℹ️ No missed payments found - nothing to accumulate");
        logMessage("💡 TIP: Create test missed payments with due dates from yesterday");
        
        // Log that we checked but found nothing
        $stmt = $db->prepare("
            INSERT INTO activity_logs (
                user_id, action_type, table_affected, description
            ) VALUES (NULL, 'SYSTEM', 'payment_schedule', ?)
        ");
        $stmt->execute(["TEST - Daily accumulation: No missed payments found at 12:23 PM"]);
        
        // Save log and exit
        $log_dir = __DIR__ . '/../logs';
        if (!is_dir($log_dir)) mkdir($log_dir, 0755, true);
        file_put_contents($log_file, $log_output);
        exit(0);
    }
    
    logMessage("🎯 Found {$total_missed_payments} missed payments across {$loans_with_missed} loans");
    
} catch (Exception $e) {
    logMessage("⚠️ Could not check for missed payments: " . $e->getMessage());
    // Continue anyway to process any potential missed payments
}

// ✅ Continue with accumulation since we have missed payments
try {
    $db->beginTransaction();
    
    // Get all active loans with daily payment frequency
    $stmt = $db->query("
        SELECT loan_id, daily_payment, client_id
        FROM loans 
        WHERE loan_status = 'active' 
        AND payment_frequency = 'daily'
    ");
    $active_loans = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    logMessage("Processing " . count($active_loans) . " active daily loans");
    
    $total_processed = 0;
    $total_accumulated = 0;
    $actual_loans_processed = 0;
    
    foreach ($active_loans as $loan) {
        $loan_id = $loan['loan_id'];
        $client_id = $loan['client_id'];
        $daily_payment = $loan['daily_payment'];
        
        // Find all missed payments (pending payments before today)
        $stmt = $db->prepare("
            SELECT 
                schedule_id,
                due_date,
                scheduled_amount,
                amount_paid
            FROM payment_schedule
            WHERE loan_id = ?
            AND due_date < CURRENT_DATE
            AND payment_status = 'pending'
            ORDER BY due_date ASC
        ");
        $stmt->execute([$loan_id]);
        $missed_payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($missed_payments)) {
            continue; // No missed payments for this loan
        }
        
        // Calculate total missed amount
        $total_missed = 0;
        $missed_count = count($missed_payments);
        
        foreach ($missed_payments as $missed) {
            $remaining = $missed['scheduled_amount'] - ($missed['amount_paid'] ?? 0);
            $total_missed += $remaining;
        }
        
        logMessage("Loan #{$loan_id}: Found {$missed_count} missed payment(s), total: ₱" . number_format($total_missed, 2));
        
        // Find the next upcoming payment (today or future)
        $stmt = $db->prepare("
            SELECT 
                schedule_id,
                due_date,
                scheduled_amount,
                payment_status
            FROM payment_schedule
            WHERE loan_id = ?
            AND due_date >= CURRENT_DATE
            AND payment_status IN ('pending', 'partial')
            ORDER BY due_date ASC
            LIMIT 1
        ");
        $stmt->execute([$loan_id]);
        $next_payment = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($next_payment) {
            // Accumulate missed amount to next payment
            $new_scheduled_amount = $next_payment['scheduled_amount'] + $total_missed;
            
            $stmt = $db->prepare("
                UPDATE payment_schedule
                SET scheduled_amount = ?
                WHERE schedule_id = ?
            ");
            
            $stmt->execute([
                $new_scheduled_amount,
                $next_payment['schedule_id']
            ]);
            
            logMessage("  → Accumulated to payment on {$next_payment['due_date']}");
            logMessage("  → New amount: ₱" . number_format($new_scheduled_amount, 2));
            
        } else {
            // No upcoming payment found, create a new schedule entry for today
            // Get the next payment number
            $stmt = $db->prepare("
                SELECT COALESCE(MAX(payment_number), 0) + 1 as next_number
                FROM payment_schedule
                WHERE loan_id = ?
            ");
            $stmt->execute([$loan_id]);
            $next_number = $stmt->fetch(PDO::FETCH_ASSOC)['next_number'];
            
            $stmt = $db->prepare("
                INSERT INTO payment_schedule (
                    loan_id,
                    payment_number,
                    due_date,
                    scheduled_amount,
                    principal_amount,
                    interest_amount,
                    amount_paid,
                    payment_status,
                    remaining_principal
                ) VALUES (?, ?, CURRENT_DATE, ?, 0, 0, 0, 'pending', 
                    (SELECT outstanding_balance FROM loans WHERE loan_id = ?))
            ");
            
            $stmt->execute([
                $loan_id,
                $next_number,
                $total_missed,
                $loan_id
            ]);
            
            logMessage("  → Created new payment due today with accumulated amount");
        }
        
        // Mark missed payments as 'overdue'
        foreach ($missed_payments as $missed) {
            $stmt = $db->prepare("
                UPDATE payment_schedule
                SET payment_status = 'overdue'
                WHERE schedule_id = ?
            ");
            $stmt->execute([$missed['schedule_id']]);
        }
        
        logMessage("  → Marked {$missed_count} payment(s) as overdue");
        
        // Log the accumulation in activity_logs
        $stmt = $db->prepare("
            INSERT INTO activity_logs (
                user_id,
                action_type,
                table_affected,
                record_id,
                description
            ) VALUES (
                NULL,
                'SYSTEM',
                'payment_schedule',
                ?,
                ?
            )
        ");
        
        $description = "TEST 12:23 PM - Accumulated {$missed_count} missed payments (₱" . number_format($total_missed, 2) . ") for Loan #{$loan_id}";
        $stmt->execute([$loan_id, $description]);
        
        $total_processed++;
        $actual_loans_processed++;
        $total_accumulated += $total_missed;
        
        logMessage("");
    }
    
    // Final log entry
    $stmt = $db->prepare("
        INSERT INTO activity_logs (
            user_id,
            action_type,
            table_affected,
            description
        ) VALUES (
            NULL,
            'SYSTEM',
            'payment_schedule',
            ?
        )
    ");
    
    $summary = "TEST 12:23 PM - Daily accumulation job completed: {$actual_loans_processed} loans processed, ₱" . number_format($total_accumulated, 2) . " accumulated";
    $stmt->execute([$summary]);
    
    $db->commit();
    
    logMessage("=== 🎉 TEST JOB COMPLETED SUCCESSFULLY ===");
    logMessage("Active loans checked: " . count($active_loans));
    logMessage("Loans with missed payments: {$actual_loans_processed}");
    logMessage("Total amount accumulated: ₱" . number_format($total_accumulated, 2));
    logMessage("Completed at: " . date('Y-m-d H:i:s'));
    logMessage("🟡 TEST NOTE: Duplicate check is disabled for testing");
    
} catch (Exception $e) {
    $db->rollBack();
    $error_message = "ERROR: " . $e->getMessage();
    logMessage($error_message);
    
    // Log error to database
    try {
        $stmt = $db->prepare("
            INSERT INTO activity_logs (
                user_id,
                action_type,
                table_affected,
                description
            ) VALUES (
                NULL,
                'SYSTEM',
                'payment_schedule',
                ?
            )
        ");
        $stmt->execute(["TEST 12:23 PM - Daily accumulation job FAILED: " . $e->getMessage()]);
    } catch (Exception $log_error) {
        logMessage("Failed to log error to database: " . $log_error->getMessage());
    }
}

// Save log to file
$log_dir = __DIR__ . '/../logs';
if (!is_dir($log_dir)) {
    mkdir($log_dir, 0755, true);
}
file_put_contents($log_file, $log_output);

logMessage("📁 Log saved to: " . $log_file);
exit(0);