<?php
/**
 * Payments Management - Enhanced with Batch Collection
 * Loan Management System - Rosario, Batangas
 * MODIFIED: Added accumulated payment identifier
 */

require_once '../config/database.php';
require_once '../config/auth.php';

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();
$success_message = '';
$error_message = '';

// Active tab
$active_tab = $_GET['tab'] ?? 'due_today';

// Handle batch payment processing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['process_batch_payments'])) {
    $payments_data = $_POST['payments'] ?? [];
    
    if (empty($payments_data)) {
        $error_message = "No payments selected for processing";
    } else {
        try {
            $db->beginTransaction();
            
            $successful_count = 0;
            $skipped_count = 0;
            $total_collected = 0;
            $errors = [];
            $receipts = [];
            
            foreach ($payments_data as $loan_id => $payment_data) {
                // Skip if not checked - SIMPLE: unchecked = skipped
                if (!isset($payment_data['process'])) {
                    $skipped_count++;
                    continue;
                }
                
                $payment_amount = floatval($payment_data['amount']);
                $payment_method = $payment_data['method'];
                $notes = $payment_data['notes'] ?? 'Batch collection - ' . date('Y-m-d');
                
                // Validate payment amount
                if ($payment_amount <= 0) {
                    $errors[] = "Loan #$loan_id: Invalid payment amount";
                    continue;
                }
                
                // Get loan details
                $stmt = $db->prepare("SELECT * FROM loans WHERE loan_id = ? AND loan_status = 'active'");
                $stmt->execute([$loan_id]);
                $loan = $stmt->fetch();
                
                if (!$loan) {
                    $errors[] = "Loan #$loan_id: Loan not found or inactive";
                    continue;
                }
                
                if ($payment_amount > $loan['outstanding_balance']) {
                    $errors[] = "Loan #$loan_id: Payment exceeds outstanding balance";
                    continue;
                }
                
                // Calculate payment allocation
                $outstanding = $loan['outstanding_balance'];
                $total_interest = $loan['total_interest'];
                $principal_amount = $loan['principal_amount'];
                $total_amount = $loan['total_amount'];
                
                $interest_ratio = $total_interest / $total_amount;
                $principal_ratio = $principal_amount / $total_amount;
                
                $interest_paid = $payment_amount * $interest_ratio;
                $principal_paid = $payment_amount * $principal_ratio;
                $new_balance = $outstanding - $payment_amount;
                
                // Generate receipt number
                $receipt_number = 'REC-' . date('Ymd') . '-' . str_pad($loan_id, 5, '0', STR_PAD_LEFT) . '-' . time();
                
                // Insert payment
                $stmt = $db->prepare("
                    INSERT INTO payments (
                        loan_id, client_id, payment_amount, payment_date,
                        payment_method, principal_paid, interest_paid,
                        penalty_paid, remaining_balance, receipt_number,
                        recorded_by, notes
                    ) VALUES (?, ?, ?, CURRENT_DATE, ?, ?, ?, 0, ?, ?, ?, ?)
                ");
                
                $stmt->execute([
                    $loan_id,
                    $loan['client_id'],
                    $payment_amount,
                    $payment_method,
                    $principal_paid,
                    $interest_paid,
                    $new_balance,
                    $receipt_number,
                    $_SESSION['user_id'],
                    $notes
                ]);
                
                $payment_id = $db->lastInsertId();
                
                // Update loan balance
                $loan_status = $new_balance <= 0 ? 'completed' : 'active';
                $stmt = $db->prepare("
                    UPDATE loans 
                    SET outstanding_balance = ?,
                        loan_status = ?,
                        completion_date = CASE WHEN ? <= 0 THEN CURRENT_DATE ELSE completion_date END
                    WHERE loan_id = ?
                ");
                $stmt->execute([$new_balance, $loan_status, $new_balance, $loan_id]);
                
                // Update payment schedule
                $stmt = $db->prepare("
                    SELECT schedule_id, scheduled_amount, amount_paid
                    FROM payment_schedule
                    WHERE loan_id = ? AND payment_status IN ('pending', 'partial')
                    ORDER BY due_date ASC
                ");
                $stmt->execute([$loan_id]);
                $schedules = $stmt->fetchAll();
                
                $remaining_payment = $payment_amount;
                foreach ($schedules as $schedule) {
                    if ($remaining_payment <= 0) break;
                    
                    $schedule_remaining = $schedule['scheduled_amount'] - $schedule['amount_paid'];
                    $apply_amount = min($remaining_payment, $schedule_remaining);
                    $new_amount_paid = $schedule['amount_paid'] + $apply_amount;
                    
                    $status = 'pending';
                    if ($new_amount_paid >= $schedule['scheduled_amount']) {
                        $status = 'paid';
                    } elseif ($new_amount_paid > 0) {
                        $status = 'partial';
                    }
                    
                    $stmt = $db->prepare("
                        UPDATE payment_schedule
                        SET amount_paid = ?,
                            payment_status = ?,
                            payment_date = CASE WHEN ? = 'paid' THEN CURRENT_DATE ELSE payment_date END
                        WHERE schedule_id = ?
                    ");
                    $stmt->execute([$new_amount_paid, $status, $status, $schedule['schedule_id']]);
                    
                    $remaining_payment -= $apply_amount;
                }
                
                // Log activity
                $stmt = $db->prepare("
                    INSERT INTO activity_logs (user_id, action_type, table_affected, record_id, description)
                    VALUES (?, 'PAYMENT', 'payments', ?, ?)
                ");
                $stmt->execute([
                    $_SESSION['user_id'],
                    $payment_id,
                    "Batch payment of ₱" . number_format($payment_amount, 2) . " for Loan #" . $loan_id
                ]);
                
                $successful_count++;
                $total_collected += $payment_amount;
                $receipts[] = $receipt_number;
            }
            
            $db->commit();
            
            $success_message = "🎉 Batch Collection Complete! ";
            $success_message .= "✓ $successful_count payments recorded | ";
            $success_message .= "Total Collected: ₱" . number_format($total_collected, 2);
            if ($skipped_count > 0) {
                $success_message .= " | ⊘ $skipped_count skipped";
            }
            if (!empty($errors)) {
                $error_message = "⚠️ Some payments had errors: " . implode("; ", $errors);
            }
            
            // Redirect to refresh
            $redirect_params = "success=" . urlencode($success_message);
            if (!empty($errors)) {
                $redirect_params .= "&error=" . urlencode($error_message);
            }
            header("Location: payments.php?$redirect_params");
            exit;
            
        } catch (Exception $e) {
            $db->rollBack();
            $error_message = "Batch processing error: " . $e->getMessage();
        }
    }
}

// Handle single payment recording
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['record_payment'])) {
    $loan_id = $_POST['loan_id'];
    $payment_amount = $_POST['payment_amount'];
    $payment_method = $_POST['payment_method'];
    $notes = $_POST['notes'] ?? '';
    
    try {
        $db->beginTransaction();
        
        // Get loan details
        $stmt = $db->prepare("SELECT * FROM loans WHERE loan_id = ?");
        $stmt->execute([$loan_id]);
        $loan = $stmt->fetch();
        
        if (!$loan) {
            throw new Exception("Loan not found");
        }
        
        if ($payment_amount <= 0) {
            throw new Exception("Payment amount must be greater than zero");
        }
        
        if ($payment_amount > $loan['outstanding_balance']) {
            throw new Exception("Payment amount exceeds outstanding balance");
        }
        
        // Calculate payment allocation
        $outstanding = $loan['outstanding_balance'];
        $total_interest = $loan['total_interest'];
        $principal_amount = $loan['principal_amount'];
        $total_amount = $loan['total_amount'];
        
        $interest_ratio = $total_interest / $total_amount;
        $principal_ratio = $principal_amount / $total_amount;
        
        $interest_paid = $payment_amount * $interest_ratio;
        $principal_paid = $payment_amount * $principal_ratio;
        $new_balance = $outstanding - $payment_amount;
        
        // Generate receipt number
        $receipt_number = 'REC-' . date('Ymd') . '-' . str_pad($loan_id, 5, '0', STR_PAD_LEFT) . '-' . time();
        
        // Insert payment
        $stmt = $db->prepare("
            INSERT INTO payments (
                loan_id, client_id, payment_amount, payment_date,
                payment_method, principal_paid, interest_paid,
                penalty_paid, remaining_balance, receipt_number,
                recorded_by, notes
            ) VALUES (?, ?, ?, CURRENT_DATE, ?, ?, ?, 0, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $loan_id,
            $loan['client_id'],
            $payment_amount,
            $payment_method,
            $principal_paid,
            $interest_paid,
            $new_balance,
            $receipt_number,
            $_SESSION['user_id'],
            $notes
        ]);
        
        $payment_id = $db->lastInsertId();
        
        // Update loan balance
        $loan_status = $new_balance <= 0 ? 'completed' : 'active';
        $stmt = $db->prepare("
            UPDATE loans 
            SET outstanding_balance = ?,
                loan_status = ?,
                completion_date = CASE WHEN ? <= 0 THEN CURRENT_DATE ELSE completion_date END
            WHERE loan_id = ?
        ");
        $stmt->execute([$new_balance, $loan_status, $new_balance, $loan_id]);
        
        // Update payment schedule
        $stmt = $db->prepare("
            SELECT schedule_id, scheduled_amount, amount_paid
            FROM payment_schedule
            WHERE loan_id = ? AND payment_status IN ('pending', 'partial')
            ORDER BY due_date ASC
        ");
        $stmt->execute([$loan_id]);
        $schedules = $stmt->fetchAll();
        
        $remaining_payment = $payment_amount;
        foreach ($schedules as $schedule) {
            if ($remaining_payment <= 0) break;
            
            $schedule_remaining = $schedule['scheduled_amount'] - $schedule['amount_paid'];
            $apply_amount = min($remaining_payment, $schedule_remaining);
            $new_amount_paid = $schedule['amount_paid'] + $apply_amount;
            
            $status = 'pending';
            if ($new_amount_paid >= $schedule['scheduled_amount']) {
                $status = 'paid';
            } elseif ($new_amount_paid > 0) {
                $status = 'partial';
            }
            
            $stmt = $db->prepare("
                UPDATE payment_schedule
                SET amount_paid = ?,
                    payment_status = ?,
                    payment_date = CASE WHEN ? = 'paid' THEN CURRENT_DATE ELSE payment_date END
                WHERE schedule_id = ?
            ");
            $stmt->execute([$new_amount_paid, $status, $status, $schedule['schedule_id']]);
            
            $remaining_payment -= $apply_amount;
        }
        
        // Log activity
        $stmt = $db->prepare("
            INSERT INTO activity_logs (user_id, action_type, table_affected, record_id, description)
            VALUES (?, 'PAYMENT', 'payments', ?, ?)
        ");
        $stmt->execute([
            $_SESSION['user_id'],
            $payment_id,
            "Recorded payment of ₱" . number_format($payment_amount, 2) . " for Loan #" . $loan_id
        ]);
        
        $db->commit();
        
        $success_message = "Payment recorded successfully! Receipt: " . $receipt_number;
        if ($new_balance <= 0) {
            $success_message .= " - LOAN FULLY PAID!";
        }
        
        // Redirect to refresh the page and show success
        header("Location: payments.php?success=" . urlencode($success_message));
        exit;
        
    } catch (Exception $e) {
        $db->rollBack();
        $error_message = "Error: " . $e->getMessage();
    }
}

// Get success/error message from URL if redirected
if (isset($_GET['success'])) {
    $success_message = $_GET['success'];
}
if (isset($_GET['error'])) {
    $error_message = $_GET['error'];
}

// Get today's due payments with accumulated payment indicator
$stmt = $db->query("
    SELECT 
        ps.schedule_id,
        ps.due_date,
        ps.scheduled_amount,
        ps.amount_paid,
        ps.payment_status,
        l.loan_id,
        l.outstanding_balance,
        l.payment_frequency,
        l.daily_payment,
        l.monthly_payment,
        l.disbursement_date,
        c.client_id,
        c.first_name,
        c.last_name,
        c.contact_number,
        -- Check if this loan has overdue payments (accumulated)
        (SELECT COUNT(*) FROM payment_schedule 
         WHERE loan_id = l.loan_id 
         AND payment_status = 'overdue') as has_accumulated,
        -- Get the count of accumulated overdue payments
        (SELECT COUNT(*) FROM payment_schedule 
         WHERE loan_id = l.loan_id 
         AND payment_status = 'overdue') as overdue_count
    FROM payment_schedule ps
    JOIN loans l ON ps.loan_id = l.loan_id
    JOIN clients c ON l.client_id = c.client_id
    WHERE ps.due_date = CURRENT_DATE
    AND ps.payment_status IN ('pending', 'partial')
    AND l.loan_status = 'active'
    ORDER BY c.last_name, c.first_name
");
$due_today = $stmt->fetchAll();

// Get today's collection summary
$stmt = $db->query("
    SELECT 
        COUNT(*) as count,
        COALESCE(SUM(payment_amount), 0) as total
    FROM payments
    WHERE payment_date = CURRENT_DATE
");
$today_summary = $stmt->fetch();

// Get active loans count
$stmt = $db->query("SELECT COUNT(*) as count FROM loans WHERE loan_status = 'active'");
$active_loans_count = $stmt->fetch()['count'];

// Payment History - Pagination and Filters
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 15;
$offset = ($page - 1) * $per_page;

$filter_date_from = $_GET['date_from'] ?? '';
$filter_date_to = $_GET['date_to'] ?? '';
$filter_client = $_GET['client'] ?? '';
$filter_method = $_GET['method'] ?? '';

$where_conditions = [];
$params = [];

if ($filter_date_from) {
    $where_conditions[] = "p.payment_date >= ?";
    $params[] = $filter_date_from;
}

if ($filter_date_to) {
    $where_conditions[] = "p.payment_date <= ?";
    $params[] = $filter_date_to;
}

if ($filter_client) {
    $where_conditions[] = "(c.first_name ILIKE ? OR c.last_name ILIKE ?)";
    $params[] = "%$filter_client%";
    $params[] = "%$filter_client%";
}

if ($filter_method) {
    $where_conditions[] = "p.payment_method = ?";
    $params[] = $filter_method;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get total count for pagination
$count_query = "
    SELECT COUNT(*) as total
    FROM payments p
    JOIN clients c ON p.client_id = c.client_id
    $where_clause
";
$stmt = $db->prepare($count_query);
$stmt->execute($params);
$total_records = $stmt->fetch()['total'];
$total_pages = ceil($total_records / $per_page);

// Get payment history
$history_query = "
    SELECT 
        p.*,
        c.first_name,
        c.last_name,
        c.contact_number,
        l.principal_amount,
        l.loan_status,
        u.username as recorded_by_name
    FROM payments p
    JOIN clients c ON p.client_id = c.client_id
    JOIN loans l ON p.loan_id = l.loan_id
    LEFT JOIN users u ON p.recorded_by = u.user_id
    $where_clause
    ORDER BY p.payment_date DESC, p.created_at DESC
    LIMIT ? OFFSET ?
";

$params[] = $per_page;
$params[] = $offset;

$stmt = $db->prepare($history_query);
$stmt->execute($params);
$payment_history = $stmt->fetchAll();

// Get summary for filtered results
$summary_query = "
    SELECT 
        COUNT(*) as total_count,
        COALESCE(SUM(payment_amount), 0) as total_amount,
        COALESCE(SUM(principal_paid), 0) as total_principal,
        COALESCE(SUM(interest_paid), 0) as total_interest
    FROM payments p
    JOIN clients c ON p.client_id = c.client_id
    $where_clause
";
$stmt = $db->prepare($summary_query);
$stmt->execute(array_slice($params, 0, count($params) - 2));
$history_summary = $stmt->fetch();

// Get payment methods for filter
$methods_query = "SELECT DISTINCT payment_method FROM payments ORDER BY payment_method";
$payment_methods = $db->query($methods_query)->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments - Rosario Lending</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
        
        .payment-row {
            transition: all 0.2s ease;
        }
        
        .payment-row.selected {
            background-color: #ecfdf5 !important;
        }
        
        .payment-row.has-accumulated {
            background-color: #fef3c7 !important;
        }
        
        .payment-row.has-accumulated.selected {
            background-color: #fde68a !important;
        }
        
        .side-panel {
            transform: translateX(100%);
            transition: transform 0.3s ease;
        }
        
        .side-panel.open {
            transform: translateX(0);
        }
        
        .overlay {
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.3s ease;
        }
        
        .overlay.active {
            opacity: 1;
            pointer-events: all;
        }
        
        .loading-popup {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            backdrop-filter: blur(4px);
        }
        
        .loading-popup.active {
            display: flex;
        }
        
        .loading-content {
            background: white;
            padding: 2rem 3rem;
            border-radius: 1rem;
            text-align: center;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
        }
        
        .loading-spinner {
            width: 50px;
            height: 50px;
            border: 4px solid #f3f3f3;
            border-top: 4px solid #10b981;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 1rem;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .tab-button {
            position: relative;
            padding: 0.75rem 1.5rem;
            color: #6b7280;
            font-weight: 500;
            transition: all 0.2s;
            border-bottom: 2px solid transparent;
        }

        .tab-button:hover {
            color: #111827;
        }

        .tab-button.active {
            color: #059669;
            border-bottom-color: #059669;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .batch-controls {
            position: sticky;
            top: 0;
            z-index: 10;
            background: white;
            border-bottom: 1px solid #e5e7eb;
            padding: 1rem;
            margin: -1.5rem -1.5rem 1.5rem;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        
        .accumulated-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.25rem 0.5rem;
            background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
            color: white;
            font-size: 0.65rem;
            font-weight: 700;
            border-radius: 0.375rem;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            box-shadow: 0 2px 4px rgba(245, 158, 11, 0.3);
            animation: pulse-subtle 2s ease-in-out infinite;
        }
        
        @keyframes pulse-subtle {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.85; }
        }
        
        .accumulated-icon {
            width: 12px;
            height: 12px;
        }
    </style>
</head>
<body class="bg-gray-50">
    
    <!-- Loading Popup -->
    <div id="loadingPopup" class="loading-popup">
        <div class="loading-content">
            <div class="loading-spinner"></div>
            <p class="text-lg font-bold text-gray-900">Processing Payments...</p>
            <p class="text-sm text-gray-500 mt-1">Please wait</p>
        </div>
    </div>
    
    <!-- Top Navigation -->
    <nav class="bg-gray-900 text-white">
        <div class="px-8 py-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-8">
                    <h1 class="text-lg font-bold">RCC</h1>
                    <div class="flex gap-6 text-sm">
                        <a href="dashboard.php" class="text-gray-400 hover:text-white transition-colors">Dashboard</a>
                        <a href="loans.php" class="text-gray-400 hover:text-white transition-colors">Loans</a>
                        <a href="clients.php" class="text-gray-400 hover:text-white transition-colors">Clients</a>
                        <a href="applications.php" class="text-gray-400 hover:text-white transition-colors">Applications</a>
                        <a href="payments.php" class="text-white font-medium border-b-2 border-white pb-1">Payments</a>
                    </div>
                </div>
                <div class="relative">
                    <button id="profileBtn" class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center focus:outline-none">
                        <span class="text-sm font-bold">
                            <?php echo strtoupper(substr($admin_name, 0, 1)); ?>
                        </span>
                    </button>

                    <!-- Dropdown Menu -->
                    <div id="profileMenu" class="hidden absolute right-0 mt-2 w-40 bg-white text-gray-800 rounded-lg shadow-lg overflow-hidden">
                        <div class="px-4 py-3 border-b">
                            <p class="text-sm font-semibold"><?php echo htmlspecialchars($admin_name); ?></p>
                            <p class="text-xs text-gray-500">Administrator</p>
                        </div>
                        <a href="logout.php" class="block px-4 py-2 text-sm hover:bg-gray-100 transition-colors">
                            Sign out
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    
    <!-- Main Content -->
    <div class="p-8">
        
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900 mb-2">Payments</h1>
            <p class="text-gray-600">Record daily collections and manage payments</p>
        </div>
        
        <!-- Messages -->
        <?php if ($success_message): ?>
        <div class="mb-6 bg-green-50 border border-green-200 rounded-xl p-4">
            <div class="flex items-center gap-3">
                <svg class="w-5 h-5 text-green-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                <p class="text-green-800 font-semibold"><?php echo htmlspecialchars($success_message); ?></p>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
        <div class="mb-6 bg-red-50 border border-red-200 rounded-xl p-4">
            <div class="flex items-center gap-3">
                <svg class="w-5 h-5 text-red-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/></svg>
                <p class="text-red-800 font-semibold"><?php echo htmlspecialchars($error_message); ?></p>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Statistics -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <div class="bg-white rounded-xl p-6 shadow-sm border border-gray-200">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 bg-orange-100 rounded-xl flex items-center justify-center">
                        <svg class="w-6 h-6 text-orange-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    </div>
                    <span class="text-2xl font-bold text-orange-600"><?php echo count($due_today); ?></span>
                </div>
                <h3 class="text-sm font-semibold text-gray-600 uppercase tracking-wide">Due Today</h3>
                <p class="text-xs text-gray-500 mt-1">Payments scheduled today</p>
            </div>
            
            <div class="bg-white rounded-xl p-6 shadow-sm border border-gray-200">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 bg-green-100 rounded-xl flex items-center justify-center">
                        <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 8h6m-5 0a3 3 0 110 6H9l3 3m-3-6h6m6 1a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <span class="text-2xl font-bold text-green-600">₱<?php echo number_format($today_summary['total'], 2); ?></span>
                </div>
                <h3 class="text-sm font-semibold text-gray-600 uppercase tracking-wide">Today's Collection</h3>
                <p class="text-xs text-gray-500 mt-1"><?php echo $today_summary['count']; ?> payments received</p>
            </div>
            
            <div class="bg-white rounded-xl p-6 shadow-sm border border-gray-200">
                <div class="flex items-center justify-between mb-4">
                    <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center">
                        <svg class="w-6 h-6 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <span class="text-2xl font-bold text-blue-600"><?php echo $active_loans_count; ?></span>
                </div>
                <h3 class="text-sm font-semibold text-gray-600 uppercase tracking-wide">Active Loans</h3>
                <p class="text-xs text-gray-500 mt-1">Total active loans</p>
            </div>
        </div>

        <!-- Tabs -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 mb-8">
            <div class="border-b border-gray-200">
                <div class="flex">
                    <button onclick="switchTab('due_today')" class="tab-button <?php echo $active_tab === 'due_today' ? 'active' : ''; ?>" data-tab="due_today">
                        <svg class="w-5 h-5 inline-block mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        Due Today
                    </button>
                    <button onclick="switchTab('history')" class="tab-button <?php echo $active_tab === 'history' ? 'active' : ''; ?>" data-tab="history">
                        <svg class="w-5 h-5 inline-block mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        Payment History
                    </button>
                </div>
            </div>

            <!-- Due Today Tab -->
            <div id="tab-due_today" class="tab-content <?php echo $active_tab === 'due_today' ? 'active' : ''; ?>">
                <div class="p-6">
                    <?php if (empty($due_today)): ?>
                    <div class="text-center py-12">
                        <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                            <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <p class="text-gray-500 font-medium">No payments due today</p>
                        <p class="text-sm text-gray-400 mt-1">All caught up!</p>
                    </div>
                    <?php else: ?>
                    
                    <!-- Batch Collection Form -->
                    <form method="POST" id="batchCollectionForm" class="space-y-6 payment-form">
                        
                        <!-- Sticky Batch Controls -->
                        <div class="batch-controls">
                            <div class="flex items-center justify-between flex-wrap gap-4">
                                <div class="flex items-center gap-4">
                                    <label class="flex items-center gap-2 cursor-pointer">
                                        <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)" 
                                               class="w-5 h-5 text-emerald-600 border-gray-300 rounded focus:ring-emerald-500">
                                        <span class="font-semibold text-gray-700">Select All</span>
                                    </label>
                                    <span class="text-sm text-gray-500">|</span>
                                    <span class="text-sm text-gray-600">
                                        <span id="selectedCount" class="font-bold text-emerald-600">0</span> selected
                                    </span>
                                    <span class="text-sm text-gray-500">|</span>
                                    <span class="text-sm text-gray-600">
                                        Expected: <span id="totalExpected" class="font-bold text-blue-600">₱0.00</span>
                                    </span>
                                </div>
                                
                                <div class="flex items-center gap-3">
                                    <div class="flex items-center gap-2">
                                        <label class="text-sm font-medium text-gray-700">Default Method:</label>
                                        <select id="defaultMethod" onchange="applyDefaultMethod()" 
                                                class="px-3 py-1.5 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500">
                                            <option value="Cash">Cash</option>
                                            <option value="GCash">GCash</option>
                                            <option value="Bank Transfer">Bank Transfer</option>
                                        </select>
                                    </div>
                                    
                                    <button type="button" onclick="openAdvancePaymentPanel()" 
                                            class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors font-semibold text-sm">
                                        + Individual Payment
                                    </button>
                                    
                                    <button type="submit" name="process_batch_payments" 
                                            class="px-6 py-2 bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition-colors font-bold text-sm flex items-center gap-2 shadow-lg">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        Process Collection (<span id="processCount">0</span>)
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Payment List - Table Style -->
                        <div class="bg-white border border-gray-200 rounded-lg overflow-hidden">
                            <table class="w-full">
                                <thead class="bg-gray-50 border-b border-gray-200">
                                    <tr>
                                        <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600 uppercase w-12">
                                            <input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)" 
                                                   class="w-5 h-5 text-emerald-600 border-gray-300 rounded focus:ring-emerald-500">
                                        </th>
                                        <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Client</th>
                                        <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Loan #</th>
                                        <th class="text-right py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Expected</th>
                                        <th class="text-right py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Balance</th>
                                        <th class="text-right py-3 px-4 text-xs font-semibold text-gray-600 uppercase w-32">Amount</th>
                                        <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600 uppercase w-40">Method</th>
                                        <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Notes</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    <?php foreach ($due_today as $index => $due): 
                                        $amount_remaining = $due['scheduled_amount'] - $due['amount_paid'];
                                        $has_accumulated = $due['has_accumulated'] > 0;
                                        $row_class = $has_accumulated ? 'payment-row has-accumulated' : 'payment-row';
                                    ?>
                                    <tr class="<?php echo $row_class; ?> hover:bg-gray-50 transition-colors" data-loan-id="<?php echo $due['loan_id']; ?>">
                                        <!-- Checkbox -->
                                        <td class="py-4 px-4">
                                            <input type="checkbox" 
                                                   name="payments[<?php echo $due['loan_id']; ?>][process]" 
                                                   class="payment-checkbox w-5 h-5 text-emerald-600 border-gray-300 rounded focus:ring-emerald-500"
                                                   onchange="updateSelection(); toggleRowHighlight(this)">
                                        </td>
                                        
                                        <!-- Client Info -->
                                        <td class="py-4 px-4">
                                            <div class="flex items-center gap-3">
                                                <div class="w-10 h-10 bg-gradient-to-br from-emerald-500 to-emerald-600 rounded-lg flex items-center justify-center flex-shrink-0">
                                                    <span class="text-white font-bold"><?php echo strtoupper(substr($due['first_name'], 0, 1)); ?></span>
                                                </div>
                                                <div>
                                                    <p class="font-semibold text-gray-900"><?php echo htmlspecialchars($due['first_name'] . ' ' . $due['last_name']); ?></p>
                                                    <p class="text-xs text-gray-500"><?php echo htmlspecialchars($due['contact_number']); ?></p>
                                                </div>
                                            </div>
                                        </td>
                                        
                                        <!-- Loan ID -->
                                        <td class="py-4 px-4">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="font-semibold text-gray-900">#<?php echo $due['loan_id']; ?></span>
                                                <?php if ($due['payment_status'] === 'partial'): ?>
                                                <span class="px-2 py-0.5 bg-yellow-100 text-yellow-700 text-xs font-semibold rounded">PARTIAL</span>
                                                <?php endif; ?>
                                                <?php if ($has_accumulated): ?>
                                                <span class="accumulated-badge" title="<?php echo $due['overdue_count']; ?> overdue payment(s) accumulated">
                                                    <svg class="accumulated-icon" fill="currentColor" viewBox="0 0 20 20">
                                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"/>
                                                    </svg>
                                                    Accumulated
                                                </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        
                                        <!-- Expected Amount -->
                                        <td class="py-4 px-4 text-right">
                                            <span class="font-bold text-gray-900">₱<?php echo number_format($amount_remaining, 2); ?></span>
                                        </td>
                                        
                                        <!-- Outstanding Balance -->
                                        <td class="py-4 px-4 text-right">
                                            <span class="text-sm text-gray-600">₱<?php echo number_format($due['outstanding_balance'], 2); ?></span>
                                        </td>
                                        
                                        <!-- Payment Amount Input -->
                                        <td class="py-4 px-4">
                                            <div class="relative">
                                                <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">₱</span>
                                                <input type="number" 
                                                       name="payments[<?php echo $due['loan_id']; ?>][amount]" 
                                                       step="0.01" 
                                                       value="<?php echo $amount_remaining; ?>" 
                                                       min="0.01" 
                                                       max="<?php echo $due['outstanding_balance']; ?>"
                                                       data-expected="<?php echo $amount_remaining; ?>"
                                                       class="payment-amount w-full pl-7 pr-2 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500 focus:border-transparent"
                                                       onchange="updateSelection()">
                                            </div>
                                        </td>
                                        
                                        <!-- Payment Method -->
                                        <td class="py-4 px-4">
                                            <select name="payments[<?php echo $due['loan_id']; ?>][method]" 
                                                    class="payment-method w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500 focus:border-transparent">
                                                <option value="Cash">Cash</option>
                                                <option value="GCash">GCash</option>
                                                <option value="Bank Transfer">Bank Transfer</option>
                                            </select>
                                        </td>
                                        
                                        <!-- Notes -->
                                        <td class="py-4 px-4">
                                            <input type="text" 
                                                   name="payments[<?php echo $due['loan_id']; ?>][notes]" 
                                                   placeholder="<?php echo $has_accumulated ? 'Includes ' . $due['overdue_count'] . ' accumulated payment(s)' : 'Notes...'; ?>" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500 focus:border-transparent">
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                    </form>
                    
                    <?php endif; ?>
                </div>
            </div>

            <!-- Payment History Tab -->
            <div id="tab-history" class="tab-content <?php echo $active_tab === 'history' ? 'active' : ''; ?>">
                <div class="p-6">
                    <!-- Filters -->
                    <div class="bg-gray-50 rounded-xl p-6 mb-6">
                        <h3 class="font-semibold text-gray-900 mb-4">Filters</h3>
                        <form method="GET" action="" class="grid grid-cols-1 md:grid-cols-4 gap-4">
                            <input type="hidden" name="tab" value="history">
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">From Date</label>
                                <input type="date" name="date_from" value="<?php echo htmlspecialchars($filter_date_from); ?>" 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">To Date</label>
                                <input type="date" name="date_to" value="<?php echo htmlspecialchars($filter_date_to); ?>" 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Client Name</label>
                                <input type="text" name="client" value="<?php echo htmlspecialchars($filter_client); ?>" placeholder="Search client..."
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-700 mb-1">Payment Method</label>
                                <select name="method" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500">
                                    <option value="">All Methods</option>
                                    <?php foreach ($payment_methods as $method): ?>
                                    <option value="<?php echo htmlspecialchars($method); ?>" <?php echo $filter_method === $method ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($method); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="md:col-span-4 flex gap-3">
                                <button type="submit" class="px-6 py-2 bg-emerald-600 text-white rounded-lg hover:bg-emerald-700 transition-colors font-semibold text-sm">
                                    Apply Filters
                                </button>
                                <a href="?tab=history" class="px-6 py-2 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300 transition-colors font-semibold text-sm">
                                    Clear Filters
                                </a>
                            </div>
                        </form>
                    </div>

                    <!-- Summary Cards -->
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
                        <div class="bg-white border border-gray-200 rounded-xl p-4">
                            <p class="text-xs text-gray-500 mb-1">Total Payments</p>
                            <p class="text-2xl font-bold text-gray-900"><?php echo number_format($history_summary['total_count']); ?></p>
                        </div>
                        <div class="bg-white border border-gray-200 rounded-xl p-4">
                            <p class="text-xs text-gray-500 mb-1">Total Amount</p>
                            <p class="text-2xl font-bold text-emerald-600">₱<?php echo number_format($history_summary['total_amount'], 2); ?></p>
                        </div>
                        <div class="bg-white border border-gray-200 rounded-xl p-4">
                            <p class="text-xs text-gray-500 mb-1">Principal Paid</p>
                            <p class="text-2xl font-bold text-blue-600">₱<?php echo number_format($history_summary['total_principal'], 2); ?></p>
                        </div>
                        <div class="bg-white border border-gray-200 rounded-xl p-4">
                            <p class="text-xs text-gray-500 mb-1">Interest Paid</p>
                            <p class="text-2xl font-bold text-purple-600">₱<?php echo number_format($history_summary['total_interest'], 2); ?></p>
                        </div>
                    </div>

                    <!-- Payment History Table -->
                    <?php if (empty($payment_history)): ?>
                    <div class="text-center py-12">
                        <div class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                            <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        </div>
                        <p class="text-gray-500 font-medium">No payment records found</p>
                        <p class="text-sm text-gray-400 mt-1">Try adjusting your filters</p>
                    </div>
                    <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="border-b border-gray-200">
                                    <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Receipt #</th>
                                    <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Date</th>
                                    <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Client</th>
                                    <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Loan #</th>
                                    <th class="text-right py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Amount</th>
                                    <th class="text-right py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Principal</th>
                                    <th class="text-right py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Interest</th>
                                    <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Method</th>
                                    <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600 uppercase">Recorded By</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php foreach ($payment_history as $payment): ?>
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="py-3 px-4">
                                        <span class="text-sm font-mono text-gray-900"><?php echo htmlspecialchars($payment['receipt_number']); ?></span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="text-sm text-gray-900"><?php echo date('M d, Y', strtotime($payment['payment_date'])); ?></span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div>
                                            <p class="text-sm font-medium text-gray-900"><?php echo htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name']); ?></p>
                                            <p class="text-xs text-gray-500"><?php echo htmlspecialchars($payment['contact_number']); ?></p>
                                        </div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="text-sm font-medium text-gray-900">#<?php echo $payment['loan_id']; ?></span>
                                    </td>
                                    <td class="py-3 px-4 text-right">
                                        <span class="text-sm font-bold text-emerald-600">₱<?php echo number_format($payment['payment_amount'], 2); ?></span>
                                    </td>
                                    <td class="py-3 px-4 text-right">
                                        <span class="text-sm text-gray-700">₱<?php echo number_format($payment['principal_paid'], 2); ?></span>
                                    </td>
                                    <td class="py-3 px-4 text-right">
                                        <span class="text-sm text-gray-700">₱<?php echo number_format($payment['interest_paid'], 2); ?></span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-blue-100 text-blue-700">
                                            <?php echo htmlspecialchars($payment['payment_method']); ?>
                                        </span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="text-sm text-gray-600"><?php echo htmlspecialchars($payment['recorded_by_name']); ?></span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <div class="flex items-center justify-between mt-6 pt-6 border-t border-gray-200">
                        <div class="text-sm text-gray-600">
                            Showing <?php echo $offset + 1; ?> to <?php echo min($offset + $per_page, $total_records); ?> of <?php echo $total_records; ?> results
                        </div>
                        <div class="flex gap-2">
                            <?php if ($page > 1): ?>
                            <a href="?tab=history&page=<?php echo $page - 1; ?><?php echo $filter_date_from ? '&date_from=' . $filter_date_from : ''; ?><?php echo $filter_date_to ? '&date_to=' . $filter_date_to : ''; ?><?php echo $filter_client ? '&client=' . urlencode($filter_client) : ''; ?><?php echo $filter_method ? '&method=' . urlencode($filter_method) : ''; ?>" 
                               class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium">
                                Previous
                            </a>
                            <?php endif; ?>
                            
                            <?php for ($i = max(1, $page - 2); $i <= min($total_pages, $page + 2); $i++): ?>
                            <a href="?tab=history&page=<?php echo $i; ?><?php echo $filter_date_from ? '&date_from=' . $filter_date_from : ''; ?><?php echo $filter_date_to ? '&date_to=' . $filter_date_to : ''; ?><?php echo $filter_client ? '&client=' . urlencode($filter_client) : ''; ?><?php echo $filter_method ? '&method=' . urlencode($filter_method) : ''; ?>" 
                               class="px-4 py-2 border rounded-lg text-sm font-medium transition-colors <?php echo $i === $page ? 'bg-emerald-600 text-white border-emerald-600' : 'border-gray-300 hover:bg-gray-50'; ?>">
                                <?php echo $i; ?>
                            </a>
                            <?php endfor; ?>
                            
                            <?php if ($page < $total_pages): ?>
                            <a href="?tab=history&page=<?php echo $page + 1; ?><?php echo $filter_date_from ? '&date_from=' . $filter_date_from : ''; ?><?php echo $filter_date_to ? '&date_to=' . $filter_date_to : ''; ?><?php echo $filter_client ? '&client=' . urlencode($filter_client) : ''; ?><?php echo $filter_method ? '&method=' . urlencode($filter_method) : ''; ?>" 
                               class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors text-sm font-medium">
                                Next
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
    </div>
    
    <!-- Advance Payment Side Panel -->
    <div class="overlay fixed inset-0 bg-black bg-opacity-50 z-40" onclick="closeAdvancePaymentPanel()"></div>
    
    <div class="side-panel fixed inset-y-0 right-0 w-full md:w-[500px] bg-white shadow-2xl z-50 overflow-y-auto">
        <div class="sticky top-0 bg-white border-b border-gray-200 px-6 py-4 flex items-center justify-between z-10">
            <div>
                <h2 class="text-xl font-bold text-gray-900">Individual Payment</h2>
                <p class="text-sm text-gray-500 mt-1">Record payment for any active loan</p>
            </div>
            <button onclick="closeAdvancePaymentPanel()" class="p-2 hover:bg-gray-100 rounded-lg transition-colors">
                <svg class="w-6 h-6 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        
        <div class="p-6">
            <form method="POST" id="advancePaymentForm" class="space-y-5 payment-form">
                
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Select Loan</label>
                    <select name="loan_id" id="advanceLoanSelect" required onchange="updateAdvanceLoanInfo()"
                            class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-transparent">
                        <option value="">-- Select a loan --</option>
                        <?php
                        $stmt = $db->query("
                            SELECT l.*, c.first_name, c.last_name, c.contact_number
                            FROM loans l
                            JOIN clients c ON l.client_id = c.client_id
                            WHERE l.loan_status = 'active'
                            ORDER BY c.last_name, c.first_name
                        ");
                        $active_loans = $stmt->fetchAll();
                        foreach ($active_loans as $loan):
                        ?>
                        <option value="<?php echo $loan['loan_id']; ?>"
                                data-balance="<?php echo $loan['outstanding_balance']; ?>"
                                data-payment="<?php echo $loan['payment_frequency'] === 'daily' ? $loan['daily_payment'] : $loan['monthly_payment']; ?>"
                                data-client="<?php echo htmlspecialchars($loan['first_name'] . ' ' . $loan['last_name']); ?>"
                                data-contact="<?php echo htmlspecialchars($loan['contact_number']); ?>">
                            <?php echo htmlspecialchars($loan['first_name'] . ' ' . $loan['last_name']); ?> - 
                            Loan #<?php echo $loan['loan_id']; ?> 
                            (₱<?php echo number_format($loan['outstanding_balance'], 2); ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div id="advanceLoanInfo" class="hidden bg-emerald-50 border border-emerald-200 rounded-xl p-4">
                    <h4 class="font-semibold text-emerald-900 mb-3 text-sm">Loan Details</h4>
                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between">
                            <span class="text-emerald-700">Client:</span>
                            <span class="font-semibold text-emerald-900" id="advanceClientName">-</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-emerald-700">Contact:</span>
                            <span class="font-semibold text-emerald-900" id="advanceContact">-</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-emerald-700">Regular Payment:</span>
                            <span class="font-semibold text-emerald-900" id="advanceRegularPayment">-</span>
                        </div>
                        <div class="flex justify-between border-t border-emerald-200 pt-2 mt-2">
                            <span class="text-emerald-700">Outstanding:</span>
                            <span class="font-bold text-emerald-900 text-lg" id="advanceBalance">-</span>
                        </div>
                    </div>
                </div>
                
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Payment Amount</label>
                    <div class="relative">
                        <span class="absolute left-4 top-1/2 -translate-y-1/2 text-gray-400">₱</span>
                        <input type="number" name="payment_amount" step="0.01" required min="0.01"
                               placeholder="0.00"
                               class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-transparent">
                    </div>
                </div>
                
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Payment Method</label>
                    <select name="payment_method" required 
                            class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-transparent">
                        <option value="Cash">Cash</option>
                        <option value="GCash">GCash</option>
                        <option value="PayMaya">PayMaya</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                        <option value="Check">Check</option>
                    </select>
                </div>
                
                <div>
                    <label class="block text-sm font-semibold text-gray-700 mb-2">Notes (Optional)</label>
                    <textarea name="notes" rows="3" placeholder="Additional notes..."
                              class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-transparent"></textarea>
                </div>
                
                <div class="pt-4 border-t border-gray-200">
                    <button type="submit" name="record_payment" 
                            class="w-full py-4 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-bold transition-colors flex items-center justify-center gap-2 shadow-lg">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Record Payment
                    </button>
                </div>
                
            </form>
        </div>
    </div>
    
    <script>
        // Show loading popup on form submit
        document.querySelectorAll('.payment-form').forEach(form => {
            form.addEventListener('submit', function(e) {
                document.getElementById('loadingPopup').classList.add('active');
            });
        });
        
        // Batch Collection Functions
        function toggleSelectAll(checkbox) {
            const paymentCheckboxes = document.querySelectorAll('.payment-checkbox');
            paymentCheckboxes.forEach(cb => {
                cb.checked = checkbox.checked;
                toggleRowHighlight(cb);
            });
            updateSelection();
        }
        
        function toggleRowHighlight(checkbox) {
            const row = checkbox.closest('.payment-row');
            if (checkbox.checked) {
                row.classList.add('selected');
            } else {
                row.classList.remove('selected');
            }
        }
        
        function updateSelection() {
            const checkboxes = document.querySelectorAll('.payment-checkbox:checked');
            const count = checkboxes.length;
            
            let total = 0;
            checkboxes.forEach(cb => {
                const row = cb.closest('.payment-row');
                const amountInput = row.querySelector('.payment-amount');
                total += parseFloat(amountInput.value) || 0;
            });
            
            document.getElementById('selectedCount').textContent = count;
            document.getElementById('processCount').textContent = count;
            document.getElementById('totalExpected').textContent = '₱' + total.toLocaleString('en-PH', {minimumFractionDigits: 2});
            
            // Update "Select All" checkbox state
            const allCheckboxes = document.querySelectorAll('.payment-checkbox');
            const selectAllCheckbox = document.getElementById('selectAll');
            selectAllCheckbox.checked = allCheckboxes.length > 0 && checkboxes.length === allCheckboxes.length;
        }
        
        function applyDefaultMethod() {
            const defaultMethod = document.getElementById('defaultMethod').value;
            const selectedRows = document.querySelectorAll('.payment-checkbox:checked');
            
            selectedRows.forEach(checkbox => {
                const row = checkbox.closest('.payment-row');
                const methodSelect = row.querySelector('.payment-method');
                methodSelect.value = defaultMethod;
            });
        }
        
        // Individual Payment Panel Functions
        function openAdvancePaymentPanel() {
            document.querySelector('.side-panel').classList.add('open');
            document.querySelector('.overlay').classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        
        function closeAdvancePaymentPanel() {
            document.querySelector('.side-panel').classList.remove('open');
            document.querySelector('.overlay').classList.remove('active');
            document.body.style.overflow = '';
            document.getElementById('advancePaymentForm').reset();
            document.getElementById('advanceLoanInfo').classList.add('hidden');
        }
        
        function updateAdvanceLoanInfo() {
            const select = document.getElementById('advanceLoanSelect');
            const option = select.options[select.selectedIndex];
            const infoBox = document.getElementById('advanceLoanInfo');
            
            if (option.value) {
                document.getElementById('advanceClientName').textContent = option.dataset.client;
                document.getElementById('advanceContact').textContent = option.dataset.contact;
                document.getElementById('advanceRegularPayment').textContent = '₱' + parseFloat(option.dataset.payment).toLocaleString('en-PH', {minimumFractionDigits: 2});
                document.getElementById('advanceBalance').textContent = '₱' + parseFloat(option.dataset.balance).toLocaleString('en-PH', {minimumFractionDigits: 2});
                infoBox.classList.remove('hidden');
            } else {
                infoBox.classList.add('hidden');
            }
        }
        
        // Tab switching
        function switchTab(tabName) {
            const url = new URL(window.location);
            url.searchParams.set('tab', tabName);
            window.history.pushState({}, '', url);
            
            document.querySelectorAll('.tab-content').forEach(content => {
                content.classList.remove('active');
            });
            
            document.querySelectorAll('.tab-button').forEach(button => {
                button.classList.remove('active');
            });
            
            document.getElementById('tab-' + tabName).classList.add('active');
            document.querySelector('[data-tab="' + tabName + '"]').classList.add('active');
        }
        
        // Close panel on ESC key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeAdvancePaymentPanel();
            }
        });
        
        // Profile dropdown
        const profileBtn = document.getElementById('profileBtn');
        const profileMenu = document.getElementById('profileMenu');

        profileBtn.addEventListener('click', () => {
            profileMenu.classList.toggle('hidden');
        });

        window.addEventListener('click', (e) => {
            if (!profileBtn.contains(e.target) && !profileMenu.contains(e.target)) {
                profileMenu.classList.add('hidden');
            }
        });
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateSelection();
        });
    </script>
    
</body> 
</html>