<?php
/**
 * Loan Details
 * Loan Management System - Rosario, Batangas
 */

require_once '../config/database.php';
require_once '../config/auth.php';

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();

$loan_id = $_GET['id'] ?? null;

if (!$loan_id) {
    header("Location: loans.php");
    exit;
}

// Get loan with client information
$stmt = $db->prepare("
    SELECT 
        l.*,
        c.first_name,
        c.last_name,
        c.middle_name,
        c.contact_number,
        c.email,
        c.street_address,
        c.barangay,
        c.city,
        c.province,
        c.zip_code,
        c.date_of_birth,
        c.occupation,
        c.employer_name,
        (SELECT COUNT(*) FROM payments WHERE loan_id = l.loan_id) as payment_count,
        (SELECT COALESCE(SUM(payment_amount), 0) FROM payments WHERE loan_id = l.loan_id) as total_paid
    FROM loans l
    JOIN clients c ON l.client_id = c.client_id
    WHERE l.loan_id = ?
");
$stmt->execute([$loan_id]);
$loan = $stmt->fetch();

if (!$loan) {
    header("Location: loans.php");
    exit;
}

// Get payments for this loan
$stmt = $db->prepare("
    SELECT 
        p.*,
        u.username as recorded_by_name
    FROM payments p
    LEFT JOIN users u ON p.recorded_by = u.user_id
    WHERE p.loan_id = ?
    ORDER BY p.payment_date DESC, p.created_at DESC
");
$stmt->execute([$loan_id]);
$payments = $stmt->fetchAll();

$progress = ($loan['total_amount'] > 0) ? (($loan['total_paid'] / $loan['total_amount']) * 100) : 0;
$statusConfig = [
    'active' => ['bg' => 'bg-emerald-100', 'text' => 'text-emerald-700', 'dot' => 'bg-emerald-500'],
    'completed' => ['bg' => 'bg-blue-100', 'text' => 'text-blue-700', 'dot' => 'bg-blue-500'],
    'defaulted' => ['bg' => 'bg-red-100', 'text' => 'text-red-700', 'dot' => 'bg-red-500'],
    'written_off' => ['bg' => 'bg-gray-100', 'text' => 'text-gray-700', 'dot' => 'bg-gray-500']
];
$status = $statusConfig[$loan['loan_status']] ?? $statusConfig['written_off'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loan Details - LN-<?php echo str_pad($loan_id, 4, '0', STR_PAD_LEFT); ?> - Rosario Lending</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .fade-in {
            animation: fadeIn 0.3s ease-out;
        }
        
        .detail-card {
            background: white;
            border-radius: 16px;
            padding: 24px;
            border: 1px solid #e5e7eb;
            margin-bottom: 24px;
        }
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
                        <a href="loans.php" class="text-white font-medium">Loans</a>
                        <a href="clients.php" class="text-gray-400 hover:text-white transition-colors">Clients</a>
                        <a href="applications.php" class="text-gray-400 hover:text-white transition-colors">Applications</a>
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
    <div class="max-w-7xl mx-auto p-8">
        
        <!-- Header -->
        <div class="mb-8 fade-in">
            <div class="flex items-center gap-3 mb-3">
                <a href="loans.php" class="text-gray-400 hover:text-gray-600 transition-colors">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                    </svg>
                </a>
                <div class="flex items-center gap-4">
                    <h1 class="text-3xl font-bold text-gray-900">Loan LN-<?php echo str_pad($loan_id, 4, '0', STR_PAD_LEFT); ?></h1>
                    <div class="flex items-center gap-2 px-4 py-2 <?php echo $status['bg']; ?> rounded-full">
                        <span class="w-2 h-2 <?php echo $status['dot']; ?> rounded-full"></span>
                        <span class="<?php echo $status['text']; ?> font-bold text-sm capitalize"><?php echo $loan['loan_status']; ?></span>
                    </div>
                </div>
            </div>
            <p class="text-gray-500 ml-9">Complete loan information and payment history</p>
        </div>
        
        <!-- Action Buttons -->
        <div class="flex gap-3 mb-8 fade-in">
            <a href="payments.php?loan_id=<?php echo $loan_id; ?>" class="px-6 py-3 bg-emerald-600 text-white rounded-lg font-semibold hover:bg-emerald-700 transition-colors flex items-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                Record Payment
            </a>
            <button onclick="window.print()" class="px-6 py-3 bg-gray-900 text-white rounded-lg font-semibold hover:bg-gray-800 transition-colors flex items-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
                Print
            </button>
            <a href="clients.php?client_id=<?php echo $loan['client_id']; ?>" class="px-6 py-3 border-2 border-gray-300 text-gray-700 rounded-lg font-semibold hover:bg-gray-50 transition-colors">
                View Client Profile
            </a>
        </div>
        
        <!-- Overview Cards -->
        <div class="grid grid-cols-4 gap-6 mb-8 fade-in">
            <!-- Principal Amount -->
            <div class="detail-card">
                <p class="text-sm text-gray-500 mb-2">Principal Amount</p>
                <p class="text-3xl font-bold text-gray-900">₱<?php echo number_format($loan['principal_amount'], 2); ?></p>
            </div>
            
            <!-- Total Amount -->
            <div class="detail-card">
                <p class="text-sm text-gray-500 mb-2">Total Amount</p>
                <p class="text-3xl font-bold text-gray-900">₱<?php echo number_format($loan['total_amount'], 2); ?></p>
                <p class="text-xs text-gray-500 mt-1">+₱<?php echo number_format($loan['total_interest'], 2); ?> interest</p>
            </div>
            
            <!-- Amount Paid -->
            <div class="detail-card border-emerald-200 bg-emerald-50">
                <p class="text-sm text-emerald-600 mb-2">Amount Paid</p>
                <p class="text-3xl font-bold text-emerald-700">₱<?php echo number_format($loan['total_paid'], 2); ?></p>
                <p class="text-xs text-emerald-600 mt-1"><?php echo $loan['payment_count']; ?> payments</p>
            </div>
            
            <!-- Outstanding Balance -->
            <div class="detail-card border-orange-200 bg-orange-50">
                <p class="text-sm text-orange-600 mb-2">Outstanding Balance</p>
                <p class="text-3xl font-bold text-orange-700">₱<?php echo number_format($loan['outstanding_balance'], 2); ?></p>
            </div>
        </div>
        
        <!-- Progress Bar Card -->
        <div class="detail-card fade-in">
            <h3 class="text-lg font-bold text-gray-900 mb-6">Payment Progress</h3>
            <div class="mb-4">
                <div class="flex items-center justify-between mb-3">
                    <span class="text-sm font-medium text-gray-600">Overall Completion</span>
                    <span class="text-xl font-bold text-emerald-600"><?php echo number_format($progress, 1); ?>%</span>
                </div>
                <div class="h-4 bg-gray-100 rounded-full overflow-hidden">
                    <div class="h-full bg-gradient-to-r from-emerald-500 to-emerald-600 rounded-full transition-all" style="width: <?php echo $progress; ?>%"></div>
                </div>
            </div>
            <div class="grid grid-cols-3 gap-4 mt-6">
                <div class="text-center p-4 bg-gray-50 rounded-lg">
                    <p class="text-2xl font-bold text-gray-900">₱<?php echo number_format($loan['total_amount'], 2); ?></p>
                    <p class="text-xs text-gray-500 mt-1">Total Amount</p>
                </div>
                <div class="text-center p-4 bg-emerald-50 rounded-lg">
                    <p class="text-2xl font-bold text-emerald-700">₱<?php echo number_format($loan['total_paid'], 2); ?></p>
                    <p class="text-xs text-emerald-600 mt-1">Paid</p>
                </div>
                <div class="text-center p-4 bg-orange-50 rounded-lg">
                    <p class="text-2xl font-bold text-orange-700">₱<?php echo number_format($loan['outstanding_balance'], 2); ?></p>
                    <p class="text-xs text-orange-600 mt-1">Remaining</p>
                </div>
            </div>
        </div>
        
        <!-- Two Column Layout -->
        <div class="grid grid-cols-2 gap-6">
            
            <!-- Left Column -->
            <div>
                <!-- Loan Details -->
                <div class="detail-card fade-in">
                    <h3 class="text-lg font-bold text-gray-900 mb-6">Loan Details</h3>
                    <div class="space-y-4">
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Loan ID</span>
                            <span class="text-sm font-semibold text-gray-900">LN-<?php echo str_pad($loan_id, 4, '0', STR_PAD_LEFT); ?></span>
                        </div>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Principal Amount</span>
                            <span class="text-sm font-semibold text-gray-900">₱<?php echo number_format($loan['principal_amount'], 2); ?></span>
                        </div>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Interest Rate</span>
                            <span class="text-sm font-semibold text-gray-900"><?php echo number_format($loan['interest_rate'], 2); ?>%</span>
                        </div>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Total Interest</span>
                            <span class="text-sm font-semibold text-gray-900">₱<?php echo number_format($loan['total_interest'], 2); ?></span>
                        </div>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Total Amount</span>
                            <span class="text-sm font-semibold text-gray-900">₱<?php echo number_format($loan['total_amount'], 2); ?></span>
                        </div>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Payment Frequency</span>
                            <span class="text-sm font-semibold text-gray-900 capitalize"><?php echo $loan['payment_frequency']; ?></span>
                        </div>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Payment Amount</span>
                            <span class="text-sm font-semibold text-gray-900">
                                ₱<?php echo number_format($loan['payment_frequency'] === 'daily' ? $loan['daily_payment'] : $loan['monthly_payment'], 2); ?>
                            </span>
                        </div>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Loan Term</span>
                            <span class="text-sm font-semibold text-gray-900">
                                <?php echo $loan['payment_frequency'] === 'daily' ? $loan['term_days'] . ' days' : $loan['term_months'] . ' months'; ?>
                            </span>
                        </div>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Start Date</span>
                            <span class="text-sm font-semibold text-gray-900"><?php echo date('M d, Y', strtotime($loan['start_date'])); ?></span>
                        </div>
                        <div class="flex justify-between py-3">
                            <span class="text-sm text-gray-600">Due Date</span>
                            <span class="text-sm font-semibold text-gray-900"><?php echo date('M d, Y', strtotime($loan['due_date'])); ?></span>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Right Column -->
            <div>
                <!-- Borrower Information -->
                <div class="detail-card fade-in">
                    <h3 class="text-lg font-bold text-gray-900 mb-6">Borrower Information</h3>
                    <div class="space-y-4">
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Full Name</span>
                            <span class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($loan['first_name'] . ' ' . ($loan['middle_name'] ?? '') . ' ' . $loan['last_name']); ?></span>
                        </div>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Contact Number</span>
                            <span class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($loan['contact_number']); ?></span>
                        </div>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Email</span>
                            <span class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($loan['email'] ?: 'N/A'); ?></span>
                        </div>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Date of Birth</span>
                            <span class="text-sm font-semibold text-gray-900"><?php echo date('M d, Y', strtotime($loan['date_of_birth'])); ?></span>
                        </div>
                        <div class="py-3 border-b border-gray-100">
                            <p class="text-sm text-gray-600 mb-2">Address</p>
                            <p class="text-sm font-semibold text-gray-900">
                                <?php echo htmlspecialchars($loan['street_address']); ?><br>
                                <?php echo htmlspecialchars($loan['barangay'] . ', ' . $loan['city']); ?><br>
                                <?php echo htmlspecialchars($loan['province'] . ' ' . ($loan['zip_code'] ?? '')); ?>
                            </p>
                        </div>
                        <?php if ($loan['occupation']): ?>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Occupation</span>
                            <span class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($loan['occupation']); ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($loan['employer_name']): ?>
                        <div class="flex justify-between py-3 border-b border-gray-100">
                            <span class="text-sm text-gray-600">Employer</span>
                            <span class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($loan['employer_name']); ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
        </div>
        
        <!-- Payment History -->
        <div class="detail-card fade-in">
            <h3 class="text-lg font-bold text-gray-900 mb-6">Payment History</h3>
            
            <?php if (empty($payments)): ?>
            <div class="text-center py-12">
                <svg class="w-16 h-16 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
                <p class="text-gray-500 font-medium mb-2">No payments recorded yet</p>
                <p class="text-sm text-gray-400">Payment history will appear here once payments are made</p>
            </div>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="border-b-2 border-gray-200">
                            <th class="text-left py-4 px-4 text-xs font-bold text-gray-600 uppercase">Date</th>
                            <th class="text-left py-4 px-4 text-xs font-bold text-gray-600 uppercase">Receipt #</th>
                            <th class="text-right py-4 px-4 text-xs font-bold text-gray-600 uppercase">Amount</th>
                            <th class="text-right py-4 px-4 text-xs font-bold text-gray-600 uppercase">Principal</th>
                            <th class="text-right py-4 px-4 text-xs font-bold text-gray-600 uppercase">Interest</th>
                            <th class="text-right py-4 px-4 text-xs font-bold text-gray-600 uppercase">Penalty</th>
                            <th class="text-center py-4 px-4 text-xs font-bold text-gray-600 uppercase">Method</th>
                            <th class="text-right py-4 px-4 text-xs font-bold text-gray-600 uppercase">Balance After</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $payment): ?>
                        <tr class="border-b border-gray-100 hover:bg-gray-50 transition-colors">
                            <td class="py-4 px-4 text-sm text-gray-900"><?php echo date('M d, Y', strtotime($payment['payment_date'])); ?></td>
                            <td class="py-4 px-4 text-sm text-gray-600 font-mono"><?php echo htmlspecialchars($payment['receipt_number']); ?></td>
                            <td class="py-4 px-4 text-sm font-bold text-emerald-600 text-right">₱<?php echo number_format($payment['payment_amount'], 2); ?></td>
                            <td class="py-4 px-4 text-sm text-gray-900 text-right">₱<?php echo number_format($payment['principal_paid'], 2); ?></td>
                            <td class="py-4 px-4 text-sm text-gray-900 text-right">₱<?php echo number_format($payment['interest_paid'], 2); ?></td>
                            <td class="py-4 px-4 text-sm text-gray-900 text-right">₱<?php echo number_format($payment['penalty_paid'] ?? 0, 2); ?></td>
                            <td class="py-4 px-4 text-center">
                                <span class="inline-block px-3 py-1 bg-blue-100 text-blue-700 rounded-full text-xs font-semibold capitalize">
                                    <?php echo htmlspecialchars($payment['payment_method']); ?>
                                </span>
                            </td>
                            <td class="py-4 px-4 text-sm font-bold text-gray-900 text-right">₱<?php echo number_format($payment['remaining_balance'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="bg-gray-50 border-t-2 border-gray-200">
                            <td colspan="2" class="py-4 px-4 text-sm font-bold text-gray-900">TOTALS</td>
                            <td class="py-4 px-4 text-sm font-bold text-emerald-700 text-right">
                                ₱<?php echo number_format(array_sum(array_column($payments, 'payment_amount')), 2); ?>
                            </td>
                            <td class="py-4 px-4 text-sm font-bold text-gray-900 text-right">
                                ₱<?php echo number_format(array_sum(array_column($payments, 'principal_paid')), 2); ?>
                            </td>
                            <td class="py-4 px-4 text-sm font-bold text-gray-900 text-right">
                                ₱<?php echo number_format(array_sum(array_column($payments, 'interest_paid')), 2); ?>
                            </td>
                            <td class="py-4 px-4 text-sm font-bold text-gray-900 text-right">
                                ₱<?php echo number_format(array_sum(array_column($payments, 'penalty_paid')), 2); ?>
                            </td>
                            <td colspan="2" class="py-4 px-4"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            
            <!-- Payment Summary -->
            <div class="mt-6 pt-6 border-t border-gray-200">
                <div class="grid grid-cols-4 gap-4">
                    <div class="text-center">
                        <p class="text-sm text-gray-500 mb-1">Total Payments</p>
                        <p class="text-xl font-bold text-gray-900"><?php echo count($payments); ?></p>
                    </div>
                    <div class="text-center">
                        <p class="text-sm text-gray-500 mb-1">Total Collected</p>
                        <p class="text-xl font-bold text-emerald-600">₱<?php echo number_format($loan['total_paid'], 2); ?></p>
                    </div>
                    <div class="text-center">
                        <p class="text-sm text-gray-500 mb-1">Average Payment</p>
                        <p class="text-xl font-bold text-blue-600">₱<?php echo count($payments) > 0 ? number_format($loan['total_paid'] / count($payments), 2) : '0.00'; ?></p>
                    </div>
                    <div class="text-center">
                        <p class="text-sm text-gray-500 mb-1">Last Payment</p>
                        <p class="text-xl font-bold text-purple-600"><?php echo !empty($payments) ? date('M d, Y', strtotime($payments[0]['payment_date'])) : 'N/A'; ?></p>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
        
    </div>
    
</body>
</html>