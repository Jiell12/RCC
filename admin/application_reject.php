<?php
/**
 * Reject Loan Application
 * Loan Management System - Rosario, Batangas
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

// Calculate preview
$principal = $application['loan_amount'];
$interest_rate = $application['interest_rate'];
$interest_amount = ($principal * $interest_rate) / 100;
$total_amount = $principal + $interest_amount;

if ($application['payment_frequency'] === 'daily') {
    $term_display = $application['term_days'] . ' days';
} else {
    $term_display = $application['term_months'] . ' months';
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate rejection reason
    if (empty($_POST['rejection_reason'])) {
        $errors[] = "Rejection reason is required";
    }
    
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            // Update application status
            $stmt = $db->prepare("
                UPDATE loan_applications 
                SET application_status = 'rejected',
                    rejection_reason = ?,
                    review_date = CURRENT_TIMESTAMP,
                    reviewed_by = ?,
                    admin_notes = ?
                WHERE application_id = ?
            ");
            $stmt->execute([
                $_POST['rejection_reason'],
                $_SESSION['user_id'],
                $_POST['admin_notes'] ?? null,
                $application_id
            ]);
            
            // Log activity
            $stmt = $db->prepare("
                INSERT INTO activity_logs (user_id, action_type, table_affected, record_id, description)
                VALUES (?, 'REJECT', 'loan_applications', ?, ?)
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                $application_id,
                "Rejected loan application #" . $application_id . ": " . $_POST['rejection_reason']
            ]);
            
            $db->commit();
            
            // Send email notification to client
            if ($application['email']) {
                $clientFullName = $application['first_name'] . ' ' . $application['last_name'];
                sendApplicationRejectedEmail(
                    $application['email'],
                    $clientFullName,
                    $application_id,
                    $_POST['rejection_reason']
                );
            }
            
            $_SESSION['success'] = "Loan application rejected successfully.";
            header("Location: applications.php");
            exit;
            
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Error rejecting application: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reject Application - Rosario Lending</title>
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
            <div class="w-20 h-20 bg-red-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-10 h-10 text-red-600" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                </svg>
            </div>
            <h1 class="text-3xl font-bold text-gray-900 mb-2">Reject Loan Application</h1>
            <p class="text-gray-500">Provide a reason for rejecting Application #<?php echo $application_id; ?></p>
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
            
            <!-- Loan Summary -->
            <div class="bg-gradient-to-br from-gray-600 to-gray-700 rounded-xl p-6 text-white mb-6">
                <h3 class="text-lg font-bold mb-6">Loan Summary</h3>
                <div class="grid grid-cols-2 gap-6 mb-6">
                    <div>
                        <p class="text-sm opacity-90 mb-1">Principal Amount</p>
                        <p class="text-3xl font-bold">₱<?php echo number_format($principal, 2); ?></p>
                    </div>
                    <div>
                        <p class="text-sm opacity-90 mb-1">Interest (<?php echo $interest_rate; ?>%)</p>
                        <p class="text-3xl font-bold">₱<?php echo number_format($interest_amount, 2); ?></p>
                    </div>
                </div>
                <div class="pt-6 border-t border-white border-opacity-20">
                    <div class="grid grid-cols-2 gap-6">
                        <div>
                            <p class="text-sm opacity-90 mb-1">Total Amount</p>
                            <p class="text-2xl font-bold">₱<?php echo number_format($total_amount, 2); ?></p>
                        </div>
                        <div>
                            <p class="text-sm opacity-90 mb-1">Term</p>
                            <p class="text-xl font-bold"><?php echo $term_display; ?></p>
                            <p class="text-xs opacity-75"><?php echo ucfirst($application['payment_frequency']); ?></p>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Rejection Reason -->
            <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
                <h3 class="font-bold text-gray-900 mb-4 flex items-center gap-2">
                    <svg class="w-5 h-5 text-red-600" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                    </svg>
                    Rejection Reason *
                </h3>
                <select name="rejection_reason" required 
                        class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent mb-4">
                    <option value="">-- Select Reason --</option>
                    <option value="Insufficient credit score">Insufficient credit score</option>
                    <option value="Incomplete documentation">Incomplete documentation</option>
                    <option value="Excessive debt ratio">Excessive debt ratio</option>
                    <option value="Unable to verify income">Unable to verify income</option>
                    <option value="Inadequate collateral">Inadequate collateral</option>
                    <option value="Poor payment history">Poor payment history</option>
                    <option value="Loan amount too high">Loan amount too high</option>
                    <option value="Does not meet lending criteria">Does not meet lending criteria</option>
                    <option value="Other">Other reason</option>
                </select>
                
                <label class="block text-sm font-medium text-gray-700 mb-2">Additional Details</label>
                <textarea name="admin_notes" rows="4" 
                          class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-red-500 focus:border-transparent"
                          placeholder="Provide additional details about the rejection..."></textarea>
                <p class="text-sm text-gray-500 mt-2">These details will help the client understand why their application was rejected.</p>
            </div>
            
            <!-- Warning Box -->
            <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6">
                <div class="flex gap-3">
                    <svg class="w-5 h-5 text-amber-600 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                    </svg>
                    <div>
                        <p class="font-semibold text-amber-900">Important Notice</p>
                        <p class="text-amber-700 text-sm mt-1">Once rejected, this application cannot be undone. The client can submit a new application if they wish to reapply.</p>
                    </div>
                </div>
            </div>
            
            <!-- Action Buttons -->
            <div class="flex gap-4">
                <a href="applications.php" class="flex-1 px-6 py-4 bg-gray-100 text-gray-700 rounded-xl hover:bg-gray-200 transition-colors text-center font-semibold">
                    Cancel
                </a>
                <button type="submit" 
                        onclick="return confirm('Are you sure you want to reject this application? This action cannot be undone.')" 
                        class="flex-1 px-6 py-4 bg-red-600 text-white rounded-xl hover:bg-red-700 transition-colors font-semibold flex items-center justify-center gap-2">
                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                    </svg>
                    Reject Application
                </button>
            </div>
            
        </form>
        
    </div>
    
</body>
</html>