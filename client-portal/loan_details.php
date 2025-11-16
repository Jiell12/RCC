<?php
require_once 'auth_check.php';
/**
 * Client Portal - Loan Details
 * Rosario Community Credit
 */


if (!isset($_SESSION['client_id'])) {
    header("Location: index.php");
require_once 'auth_check.php';
    exit;
}

require_once '../config/database.php';
require_once 'auth_check.php';

$db = getDB();
$client_id = $_SESSION['client_id'];
$loan_id = $_GET['id'] ?? 0;

// Get loan details
$stmt = $db->prepare("
    SELECT * FROM loans 
    WHERE loan_id = ? AND client_id = ?
");
$stmt->execute([$loan_id, $client_id]);
$loan = $stmt->fetch();

if (!$loan) {
    header("Location: dashboard.php");
require_once 'auth_check.php';
    exit;
}

// Get payment schedule
$stmt = $db->prepare("
    SELECT * FROM payment_schedule 
    WHERE loan_id = ?
    ORDER BY due_date ASC
");
$stmt->execute([$loan_id]);
$schedule = $stmt->fetchAll();

// Get payments
$stmt = $db->prepare("
    SELECT * FROM payments 
    WHERE loan_id = ?
    ORDER BY payment_date DESC
");
$stmt->execute([$loan_id]);
$payments = $stmt->fetchAll();

// Calculate progress
$paid_percentage = (($loan['principal_amount'] - $loan['outstanding_balance']) / $loan['principal_amount']) * 100;
$paid_count = count(array_filter($schedule, fn($s) => $s['payment_status'] === 'paid'));
$total_count = count($schedule);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Loan Details - RCC</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        * {
            font-family: -apple-system, BlinkMacSystemFont, 'SF Pro Display', sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        body { background: #f5f5f7; }
        .card { background: white; }
    </style>
</head>
<body class="pb-6">
    
    <!-- Header -->
    <div class="bg-white border-b border-gray-200 sticky top-0 z-10">
        <div class="flex items-center justify-between p-4">
            <a href="dashboard.php" class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center">
require_once 'auth_check.php';
                <svg class="w-5 h-5 text-gray-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
            </a>
            <h1 class="text-lg font-semibold">Loan #<?php echo $loan['loan_id']; ?></h1>
require_once 'auth_check.php';
            <div class="w-10"></div>
        </div>
    </div>
    
    <div class="p-4 space-y-4">
        
        <!-- Loan Status Card -->
        <div class="card rounded-2xl p-6 shadow-sm">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-semibold">Loan Overview</h2>
                <span class="px-3 py-1 rounded-full text-xs font-medium
                    <?php echo $loan['loan_status'] === 'active' ? 'bg-green-100 text-green-700' : 
require_once 'auth_check.php';
                             ($loan['loan_status'] === 'completed' ? 'bg-blue-100 text-blue-700' : 'bg-red-100 text-red-700'); ?>">
                    <?php echo ucfirst($loan['loan_status']); ?>
require_once 'auth_check.php';
                </span>
            </div>
            
            <div class="grid grid-cols-2 gap-4 mb-4">
                <div>
                    <p class="text-xs text-gray-500 mb-1">Principal</p>
                    <p class="text-lg font-semibold">₱<?php echo number_format($loan['principal_amount'], 2); ?></p>
require_once 'auth_check.php';
                </div>
                <div>
                    <p class="text-xs text-gray-500 mb-1">Interest Rate</p>
                    <p class="text-lg font-semibold"><?php echo $loan['interest_rate']; ?>%</p>
require_once 'auth_check.php';
                </div>
                <div>
                    <p class="text-xs text-gray-500 mb-1">Total Amount</p>
                    <p class="text-lg font-semibold">₱<?php echo number_format($loan['total_amount'], 2); ?></p>
require_once 'auth_check.php';
                </div>
                <div>
                    <p class="text-xs text-gray-500 mb-1">Outstanding</p>
                    <p class="text-lg font-semibold text-orange-600">₱<?php echo number_format($loan['outstanding_balance'], 2); ?></p>
require_once 'auth_check.php';
                </div>
            </div>
            
            <div class="mb-4">
                <div class="flex items-center justify-between text-xs mb-2">
                    <span class="text-gray-500">Payment Progress</span>
                    <span class="font-medium"><?php echo $paid_count; ?> of <?php echo $total_count; ?> payments</span>
require_once 'auth_check.php';
                </div>
                <div class="w-full bg-gray-200 rounded-full h-3">
                    <div class="bg-gradient-to-r from-purple-500 to-purple-600 h-3 rounded-full transition-all duration-500" 
                         style="width: <?php echo $paid_percentage; ?>%"></div>
require_once 'auth_check.php';
                </div>
                <p class="text-center text-xs text-gray-500 mt-2"><?php echo number_format($paid_percentage, 1); ?>% paid</p>
require_once 'auth_check.php';
            </div>
            
            <div class="grid grid-cols-2 gap-3 pt-4 border-t border-gray-100">
                <div>
                    <p class="text-xs text-gray-500">Disbursement Date</p>
                    <p class="text-sm font-medium"><?php echo date('M d, Y', strtotime($loan['disbursement_date'])); ?></p>
require_once 'auth_check.php';
                </div>
                <div>
                    <p class="text-xs text-gray-500">Due Date</p>
                    <p class="text-sm font-medium"><?php echo date('M d, Y', strtotime($loan['due_date'])); ?></p>
require_once 'auth_check.php';
                </div>
            </div>
        </div>
        
        <!-- Payment Schedule -->
        <div>
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-lg font-semibold">Payment Schedule</h2>
                <span class="text-xs text-gray-500"><?php echo ucfirst($loan['payment_frequency']); ?></span>
require_once 'auth_check.php';
            </div>
            
            <div class="card rounded-2xl shadow-sm divide-y divide-gray-100">
                <?php foreach ($schedule as $item): ?>
require_once 'auth_check.php';
                <div class="p-4">
                    <div class="flex items-start justify-between">
                        <div class="flex items-start gap-3">
                            <div class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 mt-1
                                <?php echo $item['payment_status'] === 'paid' ? 'bg-green-100' : 
require_once 'auth_check.php';
                                         ($item['due_date'] < date('Y-m-d') ? 'bg-red-100' : 'bg-gray-100'); ?>">
                                <?php if ($item['payment_status'] === 'paid'): ?>
require_once 'auth_check.php';
                                <svg class="w-4 h-4 text-green-600" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                </svg>
                                <?php elseif ($item['due_date'] < date('Y-m-d')): ?>
require_once 'auth_check.php';
                                <svg class="w-4 h-4 text-red-600" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                                </svg>
                                <?php else: ?>
require_once 'auth_check.php';
                                <span class="text-xs font-medium text-gray-600"><?php echo $item['payment_number']; ?></span>
require_once 'auth_check.php';
                                <?php endif; ?>
require_once 'auth_check.php';
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-900">Payment #<?php echo $item['payment_number']; ?></p>
require_once 'auth_check.php';
                                <p class="text-xs text-gray-500">Due: <?php echo date('M d, Y', strtotime($item['due_date'])); ?></p>
require_once 'auth_check.php';
                                <?php if ($item['payment_date']): ?>
require_once 'auth_check.php';
                                <p class="text-xs text-green-600 mt-1">Paid: <?php echo date('M d, Y', strtotime($item['payment_date'])); ?></p>
require_once 'auth_check.php';
                                <?php endif; ?>
require_once 'auth_check.php';
                            </div>
                        </div>
                        <div class="text-right">
                            <p class="text-sm font-semibold text-gray-900">₱<?php echo number_format($item['scheduled_amount'], 2); ?></p>
require_once 'auth_check.php';
                            <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-xs font-medium
                                <?php echo $item['payment_status'] === 'paid' ? 'bg-green-100 text-green-700' : 
require_once 'auth_check.php';
                                         ($item['due_date'] < date('Y-m-d') ? 'bg-red-100 text-red-700' : 'bg-gray-100 text-gray-700'); ?>">
                                <?php echo ucfirst($item['payment_status']); ?>
require_once 'auth_check.php';
                            </span>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
require_once 'auth_check.php';
            </div>
        </div>
        
        <!-- Recent Payments -->
        <?php if (!empty($payments)): ?>
require_once 'auth_check.php';
        <div>
            <h2 class="text-lg font-semibold mb-3">Recent Payments</h2>
            <div class="card rounded-2xl shadow-sm divide-y divide-gray-100">
                <?php foreach ($payments as $payment): ?>
require_once 'auth_check.php';
                <div class="p-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-medium text-gray-900">₱<?php echo number_format($payment['payment_amount'], 2); ?></p>
require_once 'auth_check.php';
                            <p class="text-xs text-gray-500"><?php echo date('M d, Y g:i A', strtotime($payment['payment_date'])); ?></p>
require_once 'auth_check.php';
                            <?php if ($payment['payment_method']): ?>
require_once 'auth_check.php';
                            <p class="text-xs text-gray-500 mt-1">via <?php echo ucfirst($payment['payment_method']); ?></p>
require_once 'auth_check.php';
                            <?php endif; ?>
require_once 'auth_check.php';
                        </div>
                        <?php if ($payment['receipt_number']): ?>
require_once 'auth_check.php';
                        <span class="px-3 py-1 bg-gray-100 rounded-full text-xs font-mono text-gray-600">
                            #<?php echo $payment['receipt_number']; ?>
require_once 'auth_check.php';
                        </span>
                        <?php endif; ?>
require_once 'auth_check.php';
                    </div>
                </div>
                <?php endforeach; ?>
require_once 'auth_check.php';
            </div>
        </div>
        <?php endif; ?>
require_once 'auth_check.php';
        
    </div>
    
</body>
</html>