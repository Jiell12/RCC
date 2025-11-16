<?php
/**
 * Approve Loan Application
 * Loan Management System - Rosario, Batangas
 * Updated: Interest deducted before disbursement (upfront)
 */

require_once '../config/database.php';
require_once '../config/auth.php';
require_once 'email_functions_phpmailer.php';

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();
$application_id = $_GET['id'] ?? null;

if (!$application_id) {
    header("Location: applications.php");
    exit;
}

// Get application details
$stmt = $db->prepare("
    SELECT la.*, c.first_name, c.last_name, c.client_id, c.email
    FROM loan_applications la
    JOIN clients c ON la.client_id = c.client_id
    WHERE la.application_id = ?
");
$stmt->execute([$application_id]);
$application = $stmt->fetch();

if (!$application) {
    header("Location: applications.php");
    exit;
}

if ($application['application_status'] !== 'pending') {
    $_SESSION['error'] = "This application has already been processed.";
    header("Location: applications.php");
    exit;
}

$errors = [];

// Calculate loan details with NEW interest flow
// Interest is deducted upfront, but client pays back full principal
$principal = $application['loan_amount'];
$interest_rate = $application['interest_rate'];
$interest_amount = ($principal * $interest_rate) / 100;
$disbursement_amount = $principal - $interest_amount; // What client actually receives
$total_amount = $principal; // What client pays back (no interest added, already deducted)

if ($application['payment_frequency'] === 'daily') {
    $term_display = $application['term_days'] . ' days';
    $payment_amount = $principal / $application['term_days']; // Pay back principal only
} else {
    $term_display = $application['term_months'] . ' months';
    $payment_amount = $principal / $application['term_months']; // Pay back principal only
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $db->beginTransaction();
        
        // Determine term and payment amounts
        if ($application['payment_frequency'] === 'daily') {
            $term_days = $application['term_days'];
            $term_months = null;
            $daily_payment = $principal / $term_days; // Pay back principal
            $monthly_payment = null;
        } else {
            $term_months = $application['term_months'];
            $term_days = null;
            $monthly_payment = $principal / $term_months; // Pay back principal
            $daily_payment = null;
        }
        
        // Calculate dates
        $disbursement_date = date('Y-m-d');
        $start_date = date('Y-m-d');
        
        if ($application['payment_frequency'] === 'daily') {
            $due_date = date('Y-m-d', strtotime("+{$term_days} days"));
        } else {
            $due_date = date('Y-m-d', strtotime("+{$term_months} months"));
        }
        
        // Update application status
        $stmt = $db->prepare("
            UPDATE loan_applications 
            SET application_status = 'approved',
                review_date = CURRENT_TIMESTAMP,
                reviewed_by = ?,
                admin_notes = ?
            WHERE application_id = ?
        ");
        $stmt->execute([
            $_SESSION['user_id'],
            $_POST['approval_notes'] ?? null,
            $application_id
        ]);
        
        // Create loan record with updated structure
        $stmt = $db->prepare("
            INSERT INTO loans (
                application_id, client_id, 
                principal_amount, interest_rate, 
                term_days, term_months, payment_frequency,
                total_interest, total_amount,
                daily_payment, monthly_payment,
                outstanding_balance, loan_status,
                disbursement_date, start_date, due_date
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, ?)
        ");
        
        $stmt->execute([
            $application_id,
            $application['client_id'],
            $principal,
            $interest_rate,
            $term_days,
            $term_months,
            $application['payment_frequency'],
            $interest_amount, // Interest deducted upfront
            $principal, // Total amount to pay back = principal (no interest added)
            $daily_payment,
            $monthly_payment,
            $principal, // Outstanding balance starts at principal
            $disbursement_date,
            $start_date,
            $due_date
        ]);
        
        $loan_id = $db->lastInsertId();
        
        // Create payment schedule - paying back PRINCIPAL only (no interest)
        $remaining_principal = $principal;
        
        if ($application['payment_frequency'] === 'daily') {
            for ($i = 1; $i <= $term_days; $i++) {
                $due_date_schedule = date('Y-m-d', strtotime("+{$i} days", strtotime($disbursement_date)));
                $principal_per_payment = $principal / $term_days;
                $interest_per_payment = 0; // No interest in payment schedule (already deducted upfront)
                $remaining_principal -= $principal_per_payment;
                
                $stmt = $db->prepare("
                    INSERT INTO payment_schedule (
                        loan_id, payment_number, due_date, 
                        scheduled_amount, principal_amount, interest_amount,
                        payment_status, remaining_principal
                    ) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)
                ");
                $stmt->execute([
                    $loan_id, 
                    $i, 
                    $due_date_schedule, 
                    $daily_payment,
                    $principal_per_payment,
                    $interest_per_payment,
                    max(0, $remaining_principal)
                ]);
            }
        } else {
            for ($i = 1; $i <= $term_months; $i++) {
                $due_date_schedule = date('Y-m-d', strtotime("+{$i} months", strtotime($disbursement_date)));
                $principal_per_payment = $principal / $term_months;
                $interest_per_payment = 0; // No interest in payment schedule (already deducted upfront)
                $remaining_principal -= $principal_per_payment;
                
                $stmt = $db->prepare("
                    INSERT INTO payment_schedule (
                        loan_id, payment_number, due_date, 
                        scheduled_amount, principal_amount, interest_amount,
                        payment_status, remaining_principal
                    ) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)
                ");
                $stmt->execute([
                    $loan_id, 
                    $i, 
                    $due_date_schedule, 
                    $monthly_payment,
                    $principal_per_payment,
                    $interest_per_payment,
                    max(0, $remaining_principal)
                ]);
            }
        }
        
        // Log activity with disbursement amount
        $stmt = $db->prepare("
            INSERT INTO activity_logs (user_id, action_type, table_affected, record_id, description)
            VALUES (?, 'APPROVE', 'loan_applications', ?, ?)
        ");
        $stmt->execute([
            $_SESSION['user_id'],
            $application_id,
            "Approved loan application #" . $application_id . " and created loan #" . $loan_id . 
            " - Disbursement: ₱" . number_format($disbursement_amount, 2)
        ]);
        
        $db->commit();
        
        // Send email notification
        $emailSent = false;
        if ($application['email']) {
            try {
                $clientFullName = $application['first_name'] . ' ' . $application['last_name'];
                sendApplicationApprovedEmail(
                    $application['email'],
                    $clientFullName,
                    $application_id,
                    $principal,
                    $interest_rate,
                    $principal, // Total to pay back (principal only)
                    $application['payment_frequency'],
                    $application['payment_frequency'] === 'daily' ? $term_days : $term_months
                );
                $emailSent = true;
            } catch (Exception $e) {
                // Email failed but don't stop the process
                error_log("Email sending failed: " . $e->getMessage());
            }
        }
        
        $_SESSION['success'] = "Loan application approved successfully! Loan #" . $loan_id . " has been created. " . 
                                "Disbursement amount: ₱" . number_format($disbursement_amount, 2) . 
                                ($emailSent ? " Email notification sent." : "");
        header("Location: loans.php?id=" . $loan_id);
        exit;
        
    } catch (Exception $e) {
        $db->rollBack();
        $errors[] = "Error approving application: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Approve Application - Rosario Lending</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
    </style>
</head>
<body class="bg-gray-50">
    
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
                        <a href="applications.php" class="text-white font-medium">Applications</a>
                        <a href="payments.php" class="text-gray-400 hover:text-white transition-colors">Payments</a>
                        <a href="collections.php" class="text-gray-400 hover:text-white transition-colors">Collections</a>
                    </div>
                </div>
                <div class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center">
                    <span class="text-sm font-bold"><?php echo strtoupper(substr($admin_name, 0, 1)); ?></span>
                </div>
            </div>
        </div>
    </nav>
    
    <!-- Main Content -->
    <div class="max-w-3xl mx-auto p-8">
        
        <!-- Header -->
        <div class="text-center mb-8">
            <div class="w-20 h-20 bg-emerald-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-10 h-10 text-emerald-600" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                </svg>
            </div>
            <h1 class="text-3xl font-bold text-gray-900 mb-2">Approve Loan Application</h1>
            <p class="text-gray-500">Review and approve Application #<?php echo $application_id; ?></p>
        </div>
        
        <!-- Error Messages -->
        <?php if (!empty($errors)): ?>
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">
            <div class="flex items-start gap-3">
                <svg class="w-5 h-5 text-red-600 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                </svg>
                <div>
                    <ul class="list-disc list-inside text-red-700 text-sm">
                        <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <form method="POST" action="">
            
            <!-- Client Info -->
            <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
                <h3 class="font-bold text-gray-900 mb-4">Client Information</h3>
                <div class="flex items-center gap-4">
                    <div class="w-16 h-16 bg-gradient-to-br from-blue-500 to-blue-600 rounded-xl flex items-center justify-center text-white text-2xl font-bold">
                        <?php echo strtoupper(substr($application['first_name'], 0, 1)); ?>
                    </div>
                    <div>
                        <p class="text-xl font-bold text-gray-900">
                            <?php echo htmlspecialchars($application['first_name'] . ' ' . $application['last_name']); ?>
                        </p>
                        <p class="text-sm text-gray-500">Client ID: <?php echo $application['client_id']; ?></p>
                    </div>
                </div>
            </div>
            
            <!-- Loan Summary - UPDATED -->
            <div class="bg-gradient-to-br from-emerald-500 to-emerald-600 rounded-xl p-6 text-white mb-6">
                <h3 class="text-lg font-bold mb-6">Loan Summary</h3>
                
                <!-- Principal and Interest Deduction -->
                <div class="grid grid-cols-2 gap-6 mb-6">
                    <div>
                        <p class="text-sm opacity-90 mb-1">Principal Amount</p>
                        <p class="text-3xl font-bold">₱<?php echo number_format($principal, 2); ?></p>
                    </div>
                    <div>
                        <p class="text-sm opacity-90 mb-1">Interest (<?php echo $interest_rate; ?>%) - Deducted</p>
                        <p class="text-3xl font-bold text-red-200">- ₱<?php echo number_format($interest_amount, 2); ?></p>
                    </div>
                </div>
                
                <!-- Disbursement Amount - Highlighted -->
                <div class="bg-white bg-opacity-20 rounded-lg p-4 mb-6 border-2 border-white border-opacity-40">
                    <p class="text-sm opacity-90 mb-1 font-semibold">💰 Amount to Disburse</p>
                    <p class="text-4xl font-bold">₱<?php echo number_format($disbursement_amount, 2); ?></p>
                    <p class="text-xs opacity-75 mt-1">This is what the client will receive</p>
                </div>
                
                <div class="pt-6 border-t border-white border-opacity-20">
                    <div class="grid grid-cols-3 gap-6">
                        <div>
                            <p class="text-sm opacity-90 mb-1">Total to Pay Back</p>
                            <p class="text-2xl font-bold">₱<?php echo number_format($principal, 2); ?></p>
                            <p class="text-xs opacity-75">(Principal only)</p>
                        </div>
                        <div>
                            <p class="text-sm opacity-90 mb-1">Payment Per Period</p>
                            <p class="text-2xl font-bold">₱<?php echo number_format($payment_amount, 2); ?></p>
                        </div>
                        <div>
                            <p class="text-sm opacity-90 mb-1">Term</p>
                            <p class="text-xl font-bold"><?php echo $term_display; ?></p>
                            <p class="text-xs opacity-75"><?php echo ucfirst($application['payment_frequency']); ?></p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Interest Flow Explanation -->
            <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6">
                <div class="flex gap-3">
                    <svg class="w-5 h-5 text-amber-600 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/>
                    </svg>
                    <div>
                        <p class="font-semibold text-amber-900">Interest Deduction Flow</p>
                        <p class="text-amber-700 text-sm mt-1">
                            Interest is <strong>deducted upfront</strong> before disbursement. 
                            The client receives ₱<?php echo number_format($disbursement_amount, 2); ?> 
                            but pays back ₱<?php echo number_format($principal, 2); ?> over <?php echo $term_display; ?>.
                        </p>
                    </div>
                </div>
            </div>
            
            <!-- Approval Notes -->
            <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
                <h3 class="font-bold text-gray-900 mb-4">Approval Notes (Optional)</h3>
                <textarea name="approval_notes" rows="4" 
                          class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:border-transparent"
                          placeholder="Add any notes about this approval..."></textarea>
            </div>
            
            <!-- Info Box -->
            <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 mb-6">
                <div class="flex gap-3">
                    <svg class="w-5 h-5 text-blue-600 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/>
                    </svg>
                    <div>
                        <p class="font-semibold text-blue-900">What happens next?</p>
                        <p class="text-blue-700 text-sm mt-1">Approving this application will create an active loan record with ₱<?php echo number_format($disbursement_amount, 2); ?> as the disbursement amount. The client will be notified via email.</p>
                    </div>
                </div>
            </div>
            
            <!-- Action Buttons -->
            <div class="flex gap-4">
                <a href="applications.php" class="flex-1 px-6 py-4 bg-gray-100 text-gray-700 rounded-xl hover:bg-gray-200 transition-colors text-center font-semibold">
                    Cancel
                </a>
                <button type="submit" 
                        onclick="return confirm('Are you sure you want to approve this application?\n\nDisbursement: ₱<?php echo number_format($disbursement_amount, 2); ?>\nRepayment: ₱<?php echo number_format($principal, 2); ?>')" 
                        class="flex-1 px-6 py-4 bg-emerald-600 text-white rounded-xl hover:bg-emerald-700 transition-colors font-semibold flex items-center justify-center gap-2">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                    </svg>
                    Approve Application
                </button>
            </div>
            
        </form>
        
    </div>
    
</body>
</html>