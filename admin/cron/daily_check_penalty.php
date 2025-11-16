<?php
/**
 * Enhanced Penalty Application Cron Job
 * Rosario Community Credit - Automated Penalty System
 * 
 * Purpose: Apply 20% penalties to overdue payments after 14-day grace period
 * Schedule: Run daily at midnight
 * 
 * Logic:
 * 1. Find all overdue payments past grace period (14 days)
 * 2. Calculate 20% penalties (rounded to whole numbers)
 * 3. Send warnings for payments approaching penalty
 * 4. Update loan totals and credit scores
 * 5. Create notifications for clients and admins
 */

require_once(__DIR__ . '/../../config/database.php');

// Configuration
$LOG_DIR = __DIR__ . '/../logs';
$LOG_FILE = $LOG_DIR . '/penalty_application_' . date('Y-m-d') . '.log';
$DEBUG_MODE = true; // Set to false in production

// Ensure log directory exists
if (!is_dir($LOG_DIR)) {
    mkdir($LOG_DIR, 0755, true);
}

// Initialize log
$log_output = '';

/**
 * Log message to console and file
 */
function logMessage($message, $level = 'INFO') {
    global $log_output, $DEBUG_MODE;
    $timestamp = date('Y-m-d H:i:s');
    $formatted = "[{$timestamp}] [{$level}] {$message}\n";
    
    if ($DEBUG_MODE || $level !== 'DEBUG') {
        echo $formatted;
    }
    
    $log_output .= $formatted;
}

/**
 * Save log to file
 */
function saveLog() {
    global $LOG_FILE, $log_output;
    file_put_contents($LOG_FILE, $log_output, FILE_APPEND);
}

// Start execution
logMessage("=================================================================", 'INFO');
logMessage("PENALTY APPLICATION JOB STARTED", 'INFO');
logMessage("=================================================================", 'INFO');
logMessage("Execution Date: " . date('Y-m-d H:i:s'), 'INFO');

try {
    $db = getDB();
    $db->beginTransaction();
    
    // =================================================================
    // STEP 1: Find overdue payments eligible for penalties
    // =================================================================
    logMessage("Step 1: Identifying overdue payments past grace period...", 'INFO');
    
    $stmt = $db->prepare("
        SELECT 
            ps.schedule_id,
            ps.loan_id,
            ps.due_date,
            ps.scheduled_amount,
            ps.amount_paid,
            ps.penalty_amount,
            ps.payment_status,
            l.client_id,
            l.penalty_rate,
            l.grace_period_days,
            l.total_penalties,
            l.outstanding_balance,
            c.first_name,
            c.last_name,
            c.email,
            c.contact_number,
            c.credit_score,
            -- Calculate days overdue
            (CURRENT_DATE - ps.due_date::date) as days_overdue,
            -- Calculate outstanding amount for this payment
            (ps.scheduled_amount - COALESCE(ps.amount_paid, 0)) as outstanding_amount
        FROM payment_schedule ps
        INNER JOIN loans l ON ps.loan_id = l.loan_id
        INNER JOIN clients c ON l.client_id = c.client_id
        WHERE 
            -- Payment is pending or already overdue
            ps.payment_status IN ('pending', 'overdue')
            -- Due date has passed
            AND ps.due_date < CURRENT_DATE
            -- Past grace period (14 days default)
            AND (CURRENT_DATE - ps.due_date::date) > l.grace_period_days
            -- Penalty not yet applied
            AND (ps.penalty_amount IS NULL OR ps.penalty_amount = 0)
            -- Loan is still active
            AND l.loan_status = 'active'
            -- Has outstanding amount
            AND (ps.scheduled_amount - COALESCE(ps.amount_paid, 0)) > 0
        ORDER BY ps.due_date ASC, ps.loan_id ASC
    ");
    
    $stmt->execute();
    $overdue_payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    logMessage("Found " . count($overdue_payments) . " payments eligible for penalties", 'INFO');
    
    if (count($overdue_payments) === 0) {
        logMessage("No penalties to apply. Job completed successfully.", 'INFO');
        $db->commit();
        saveLog();
        exit(0);
    }
    
    // =================================================================
    // STEP 2: Apply penalties to eligible payments
    // =================================================================
    logMessage("Step 2: Applying penalties...", 'INFO');
    logMessage("-----------------------------------------------------------------", 'INFO');
    
    $total_penalties_applied = 0;
    $payments_penalized = 0;
    $loans_affected = [];
    $clients_affected = [];
    
    foreach ($overdue_payments as $payment) {
        $schedule_id = $payment['schedule_id'];
        $loan_id = $payment['loan_id'];
        $client_id = $payment['client_id'];
        $days_overdue = (int)$payment['days_overdue'];
        $outstanding_amount = (float)$payment['outstanding_amount'];
        $penalty_rate = (float)$payment['penalty_rate'];
        
        // Calculate penalty amount - 20% of outstanding, ROUNDED TO WHOLE NUMBER
        $penalty_amount = ($outstanding_amount * $penalty_rate) / 100;
        $penalty_amount = round($penalty_amount); // Round to nearest whole number (no decimals)
        
        logMessage("Processing Loan #$loan_id, Schedule #$schedule_id", 'DEBUG');
        logMessage("  Client: {$payment['first_name']} {$payment['last_name']} (ID: $client_id)", 'DEBUG');
        logMessage("  Due Date: {$payment['due_date']}", 'DEBUG');
        logMessage("  Days Overdue: $days_overdue days", 'DEBUG');
        logMessage("  Outstanding: ₱" . number_format($outstanding_amount, 2), 'DEBUG');
        logMessage("  Penalty Rate: {$penalty_rate}%", 'DEBUG');
        logMessage("  Penalty Amount: ₱" . number_format($penalty_amount, 0), 'DEBUG');
        
        // Update payment schedule with penalty
        $stmt = $db->prepare("
            UPDATE payment_schedule 
            SET 
                penalty_amount = ?,
                penalty_applied_date = CURRENT_DATE,
                days_overdue = ?,
                payment_status = 'overdue',
                scheduled_amount = scheduled_amount + ?
            WHERE schedule_id = ?
        ");
        $stmt->execute([$penalty_amount, $days_overdue, $penalty_amount, $schedule_id]);
        
        logMessage("  ✓ Updated payment schedule", 'DEBUG');
        
        // Update loan totals
        $stmt = $db->prepare("
            UPDATE loans 
            SET 
                total_penalties = COALESCE(total_penalties, 0) + ?,
                last_penalty_date = CURRENT_DATE,
                outstanding_balance = outstanding_balance + ?,
                updated_at = CURRENT_TIMESTAMP
            WHERE loan_id = ?
        ");
        $stmt->execute([$penalty_amount, $penalty_amount, $loan_id]);
        
        logMessage("  ✓ Updated loan totals", 'DEBUG');
        
        // Log penalty in penalty_logs table
        $stmt = $db->prepare("
            INSERT INTO penalty_logs (
                loan_id, 
                schedule_id, 
                client_id,
                penalty_amount, 
                original_due_date,
                penalty_applied_date, 
                days_overdue, 
                penalty_rate,
                outstanding_amount,
                created_at
            ) VALUES (?, ?, ?, ?, ?, CURRENT_DATE, ?, ?, ?, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            $loan_id,
            $schedule_id,
            $client_id,
            $penalty_amount,
            $payment['due_date'],
            $days_overdue,
            $penalty_rate,
            $outstanding_amount
        ]);
        
        logMessage("  ✓ Logged penalty", 'DEBUG');
        
        // Create notification for client
        $stmt = $db->prepare("
            INSERT INTO penalty_notifications (
                loan_id, 
                client_id, 
                title, 
                message, 
                penalty_amount, 
                notification_type,
                is_read,
                created_at
            ) VALUES (?, ?, ?, ?, ?, 'penalty_applied', false, CURRENT_TIMESTAMP)
        ");
        
        $title = "Penalty Applied - Loan #$loan_id";
        $message = "A penalty of ₱" . number_format($penalty_amount, 0) . 
                  " ({$penalty_rate}%) has been applied to your payment due on {$payment['due_date']} " .
                  "($days_overdue days overdue). Outstanding amount: ₱" . 
                  number_format($outstanding_amount, 2) . ". Please settle your payment as soon as possible.";
                  
        $stmt->execute([
            $loan_id,
            $client_id,
            $title,
            $message,
            $penalty_amount
        ]);
        
        logMessage("  ✓ Created client notification", 'DEBUG');
        
        // Summary log
        logMessage("✓ Penalty Applied: Loan #$loan_id - ₱" . number_format($penalty_amount, 0) . 
                  " ({$days_overdue} days overdue)", 'INFO');
        
        // Track statistics
        $total_penalties_applied += $penalty_amount;
        $payments_penalized++;
        
        if (!in_array($loan_id, $loans_affected)) {
            $loans_affected[] = $loan_id;
        }
        
        if (!in_array($client_id, $clients_affected)) {
            $clients_affected[] = $client_id;
        }
    }
    
    logMessage("-----------------------------------------------------------------", 'INFO');
    logMessage("Penalties Applied: $payments_penalized payments", 'INFO');
    logMessage("Total Penalty Amount: ₱" . number_format($total_penalties_applied, 0), 'INFO');
    
    // =================================================================
    // STEP 3: Send warnings for payments approaching penalty
    // =================================================================
    logMessage("Step 3: Checking for payments approaching penalty deadline...", 'INFO');
    
    // Find payments that will be penalized tomorrow (grace period - 1 day)
    $stmt = $db->prepare("
        SELECT 
            ps.schedule_id,
            ps.loan_id,
            ps.due_date,
            l.client_id,
            l.penalty_rate,
            l.grace_period_days,
            c.first_name,
            c.last_name,
            c.email,
            (CURRENT_DATE - ps.due_date::date) as days_overdue,
            (ps.scheduled_amount - COALESCE(ps.amount_paid, 0)) as outstanding_amount
        FROM payment_schedule ps
        INNER JOIN loans l ON ps.loan_id = l.loan_id
        INNER JOIN clients c ON l.client_id = c.client_id
        WHERE 
            ps.payment_status IN ('pending', 'overdue')
            AND ps.due_date < CURRENT_DATE
            -- Exactly 1 day before penalty (e.g., day 13 of 14-day grace period)
            AND (CURRENT_DATE - ps.due_date::date) = (l.grace_period_days - 1)
            AND (ps.penalty_amount IS NULL OR ps.penalty_amount = 0)
            AND l.loan_status = 'active'
            AND (ps.scheduled_amount - COALESCE(ps.amount_paid, 0)) > 0
            -- Don't send duplicate warnings
            AND NOT EXISTS (
                SELECT 1 FROM penalty_notifications pn 
                WHERE pn.loan_id = ps.loan_id 
                AND pn.notification_type = 'penalty_warning'
                AND DATE(pn.created_at) = CURRENT_DATE
            )
        ORDER BY ps.loan_id ASC
    ");
    
    $stmt->execute();
    $warning_payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    logMessage("Found " . count($warning_payments) . " payments requiring warning notices", 'INFO');
    
    $warnings_sent = 0;
    
    foreach ($warning_payments as $warning) {
        $days_overdue = (int)$warning['days_overdue'];
        $outstanding_amount = (float)$warning['outstanding_amount'];
        $penalty_rate = (float)$warning['penalty_rate'];
        
        // Calculate what the penalty will be
        $future_penalty = round(($outstanding_amount * $penalty_rate) / 100);
        
        $stmt = $db->prepare("
            INSERT INTO penalty_notifications (
                loan_id, 
                client_id, 
                title, 
                message, 
                penalty_amount, 
                notification_type,
                is_read,
                created_at
            ) VALUES (?, ?, ?, ?, ?, 'penalty_warning', false, CURRENT_TIMESTAMP)
        ");
        
        $title = "⚠️ Penalty Warning - Loan #{$warning['loan_id']}";
        $message = "URGENT: Your payment due on {$warning['due_date']} is $days_overdue days overdue. " .
                  "A penalty of ₱" . number_format($future_penalty, 0) . " ({$penalty_rate}%) " .
                  "will be applied TOMORROW if payment is not received. " .
                  "Outstanding amount: ₱" . number_format($outstanding_amount, 2) . ". " .
                  "Please pay immediately to avoid penalty charges.";
                  
        $stmt->execute([
            $warning['loan_id'],
            $warning['client_id'],
            $title,
            $message,
            $future_penalty
        ]);
        
        logMessage("⚠️  Warning Sent: Loan #{$warning['loan_id']} to {$warning['first_name']} {$warning['last_name']}", 'INFO');
        $warnings_sent++;
    }
    
    // =================================================================
    // STEP 4: Update credit scores for affected clients
    // =================================================================
    logMessage("Step 4: Updating credit scores for affected clients...", 'INFO');
    
    $credit_scores_updated = 0;
    
    foreach ($clients_affected as $client_id) {
        // Deduct credit score points for penalty (e.g., -5 points per penalty)
        $stmt = $db->prepare("
            UPDATE clients 
            SET 
                credit_score = GREATEST(credit_score - 5, 300),
                score_trend = 'down',
                last_score_update = CURRENT_TIMESTAMP
            WHERE client_id = ?
        ");
        $stmt->execute([$client_id]);
        
        // Log credit score change
        $stmt = $db->prepare("
            INSERT INTO credit_score_history (
                client_id,
                old_score,
                new_score,
                change_amount,
                calculation_method,
                penalties,
                calculation_date
            )
            SELECT 
                ?,
                credit_score + 5,
                credit_score,
                -5,
                'penalty_deduction',
                5,
                CURRENT_TIMESTAMP
            FROM clients
            WHERE client_id = ?
        ");
        $stmt->execute([$client_id, $client_id]);
        
        $credit_scores_updated++;
    }
    
    logMessage("Updated credit scores for $credit_scores_updated clients", 'INFO');
    
    // =================================================================
    // STEP 5: Create system activity log
    // =================================================================
    $stmt = $db->prepare("
        INSERT INTO activity_logs (
            user_id, 
            action_type, 
            table_affected, 
            description,
            created_at
        ) VALUES (NULL, 'SYSTEM', 'penalty_logs', ?, CURRENT_TIMESTAMP)
    ");
    
    $summary = "Penalty Cron Job: Applied penalties to $payments_penalized payments " .
               "(Total: ₱" . number_format($total_penalties_applied, 0) . "), " .
               "sent $warnings_sent warning notices, " .
               "updated $credit_scores_updated credit scores. " .
               "Loans affected: " . count($loans_affected) . ", " .
               "Clients affected: " . count($clients_affected);
    
    $stmt->execute([$summary]);
    
    // Commit transaction
    $db->commit();
    
    // =================================================================
    // FINAL SUMMARY
    // =================================================================
    logMessage("=================================================================", 'INFO');
    logMessage("PENALTY APPLICATION JOB COMPLETED SUCCESSFULLY", 'INFO');
    logMessage("=================================================================", 'INFO');
    logMessage("Summary:", 'INFO');
    logMessage("  - Payments Penalized: $payments_penalized", 'INFO');
    logMessage("  - Total Penalties: ₱" . number_format($total_penalties_applied, 0), 'INFO');
    logMessage("  - Loans Affected: " . count($loans_affected), 'INFO');
    logMessage("  - Clients Affected: " . count($clients_affected), 'INFO');
    logMessage("  - Warning Notices Sent: $warnings_sent", 'INFO');
    logMessage("  - Credit Scores Updated: $credit_scores_updated", 'INFO');
    logMessage("Completed at: " . date('Y-m-d H:i:s'), 'INFO');
    logMessage("=================================================================", 'INFO');
    
} catch (Exception $e) {
    // Rollback transaction on error
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    
    logMessage("=================================================================", 'ERROR');
    logMessage("PENALTY APPLICATION JOB FAILED", 'ERROR');
    logMessage("=================================================================", 'ERROR');
    logMessage("Error: " . $e->getMessage(), 'ERROR');
    logMessage("File: " . $e->getFile(), 'ERROR');
    logMessage("Line: " . $e->getLine(), 'ERROR');
    logMessage("Trace: " . $e->getTraceAsString(), 'ERROR');
    
    // Log error to database
    try {
        if (isset($db)) {
            $stmt = $db->prepare("
                INSERT INTO activity_logs (
                    user_id, 
                    action_type, 
                    table_affected, 
                    description,
                    created_at
                ) VALUES (NULL, 'SYSTEM_ERROR', 'penalty_logs', ?, CURRENT_TIMESTAMP)
            ");
            $stmt->execute(["Penalty Cron Job FAILED: " . $e->getMessage()]);
        }
    } catch (Exception $log_error) {
        logMessage("Failed to log error to database: " . $log_error->getMessage(), 'ERROR');
    }
}

// Save log file
saveLog();
logMessage("Log saved to: $LOG_FILE", 'INFO');

?>