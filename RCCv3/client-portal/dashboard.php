<?php
/**
 * Client Portal - Dashboard
 * Rosario Community Credit
 */
require_once '../config/database.php';
require_once '../config/auth.php';

// Require client authentication
requireClient();

$db = getDB();
$client_id = $_SESSION['client_id'];
$client_name = $_SESSION['client_name'];

// Get client info
$stmt = $db->prepare("SELECT * FROM clients WHERE client_id = ?");
$stmt->execute([$client_id]);
$client = $stmt->fetch();

// Get active loans
$stmt = $db->prepare("
    SELECT * FROM loans 
    WHERE client_id = ? AND loan_status = 'active'
    ORDER BY loan_id DESC
");
$stmt->execute([$client_id]);
$active_loans = $stmt->fetchAll();

// Get pending applications
$stmt = $db->prepare("
    SELECT * FROM loan_applications 
    WHERE client_id = ? AND application_status = 'pending'
    ORDER BY application_id DESC
");
$stmt->execute([$client_id]);
$pending_applications = $stmt->fetchAll();

// Get recent payments
$stmt = $db->prepare("
    SELECT p.*, l.loan_id
    FROM payments p
    JOIN loans l ON p.loan_id = l.loan_id
    WHERE p.client_id = ?
    ORDER BY p.payment_date DESC
    LIMIT 5
");
$stmt->execute([$client_id]);
$recent_payments = $stmt->fetchAll();

// Calculate totals
$total_borrowed = 0;
$total_outstanding = 0;
foreach ($active_loans as $loan) {
    $total_borrowed += $loan['principal_amount'];
    $total_outstanding += $loan['outstanding_balance'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="RCC Portal">
    <link rel="apple-touch-icon" href="assets/icon.png">
    <title>Dashboard - RCC Client Portal</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        * {
            font-family: -apple-system, BlinkMacSystemFont, 'SF Pro Display', 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        
        body {
            background: #f5f5f7;
        }
        
        .card {
            background: white;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .card:active {
            transform: scale(0.98);
        }
        
        .gradient-purple {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }
        
        .gradient-green {
            background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        }
        
        .gradient-orange {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }
        
        .bottom-nav {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.05);
        }
        
        .nav-item {
            transition: all 0.2s ease;
        }
        
        .nav-item.active {
            color: #667eea;
        }
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.375rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.75rem;
            font-weight: 500;
        }
    </style>
</head>
<body class="pb-20">
    
    <!-- Header -->
    <div class="gradient-purple text-white p-6 rounded-b-3xl shadow-lg">
        <div class="flex items-center justify-between mb-6">
            <div>
                <p class="text-white text-opacity-80 text-sm">Welcome back,</p>
                <h1 class="text-2xl font-semibold"><?php echo htmlspecialchars(explode(' ', $client_name)[0]); ?></h1>
            </div>
            <a href="profile.php" class="w-12 h-12 bg-white bg-opacity-20 rounded-full flex items-center justify-center">
                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd"/>
                </svg>
            </a>
        </div>
        
        <!-- Credit Score -->
        <div class="bg-white bg-opacity-20 rounded-2xl p-4">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white text-opacity-80 text-sm mb-1">Credit Score</p>
                    <p class="text-3xl font-semibold"><?php echo $client['credit_score']; ?></p>
                </div>
                <div class="text-right">
                    <span class="status-badge bg-white bg-opacity-30 text-white">
                        <?php echo ucfirst($client['score_trend'] ?? 'stable'); ?>
                    </span>
                    <p class="text-xs text-white text-opacity-70 mt-2">
                        <?php 
                        $change = $client['score_change_last_month'] ?? 0;
                        if ($change > 0) echo "+$change this month";
                        elseif ($change < 0) echo "$change this month";
                        else echo "No change";
                        ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
    
    <div class="p-4 space-y-4">
        
        <!-- Financial Summary -->
        <div class="grid grid-cols-2 gap-3">
            <div class="card rounded-2xl p-4 shadow-sm">
                <p class="text-gray-500 text-xs mb-2">Total Borrowed</p>
                <p class="text-xl font-semibold text-gray-900">₱<?php echo number_format($total_borrowed, 2); ?></p>
            </div>
            <div class="card rounded-2xl p-4 shadow-sm">
                <p class="text-gray-500 text-xs mb-2">Outstanding</p>
                <p class="text-xl font-semibold text-orange-600">₱<?php echo number_format($total_outstanding, 2); ?></p>
            </div>
        </div>
        
        <!-- Active Loans -->
        <?php if (!empty($active_loans)): ?>
        <div>
            <h2 class="text-lg font-semibold text-gray-900 mb-3">Active Loans</h2>
            <div class="space-y-3">
                <?php foreach ($active_loans as $loan): ?>
                <a href="loan_details.php?id=<?php echo $loan['loan_id']; ?>" class="card rounded-2xl p-4 shadow-sm block">
                    <div class="flex items-center justify-between mb-3">
                        <div>
                            <p class="font-medium text-gray-900">Loan #<?php echo $loan['loan_id']; ?></p>
                            <p class="text-xs text-gray-500"><?php echo ucfirst($loan['payment_frequency']); ?> Payment</p>
                        </div>
                        <span class="status-badge bg-green-100 text-green-700">Active</span>
                    </div>
                    <div class="grid grid-cols-2 gap-4 text-sm">
                        <div>
                            <p class="text-gray-500 text-xs">Principal</p>
                            <p class="font-medium text-gray-900">₱<?php echo number_format($loan['principal_amount'], 2); ?></p>
                        </div>
                        <div>
                            <p class="text-gray-500 text-xs">Balance</p>
                            <p class="font-medium text-orange-600">₱<?php echo number_format($loan['outstanding_balance'], 2); ?></p>
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="flex items-center justify-between text-xs mb-1">
                            <span class="text-gray-500">Progress</span>
                            <span class="text-gray-700 font-medium">
                                <?php echo number_format((($loan['principal_amount'] - $loan['outstanding_balance']) / $loan['principal_amount']) * 100, 1); ?>%
                            </span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-gradient-to-r from-purple-500 to-purple-600 h-2 rounded-full" 
                                 style="width: <?php echo (($loan['principal_amount'] - $loan['outstanding_balance']) / $loan['principal_amount']) * 100; ?>%"></div>
                        </div>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Pending Applications -->
        <?php if (!empty($pending_applications)): ?>
        <div>
            <h2 class="text-lg font-semibold text-gray-900 mb-3">Pending Applications</h2>
            <div class="space-y-3">
                <?php foreach ($pending_applications as $app): ?>
                <?php 
                // Get any date field that exists
                $app_date = null;
                foreach (['created_at', 'date_submitted', 'application_date', 'submitted_date'] as $field) {
                    if (isset($app[$field]) && !empty($app[$field])) {
                        $app_date = $app[$field];
                        break;
                    }
                }
                if (!$app_date) $app_date = date('Y-m-d');
                ?>
                <a href="application_details.php?id=<?php echo $app['application_id']; ?>" class="card rounded-2xl p-4 shadow-sm block">
                    <div class="flex items-center justify-between mb-2">
                        <div>
                            <p class="font-medium text-gray-900">Application #<?php echo $app['application_id']; ?></p>
                            <p class="text-xs text-gray-500"><?php echo date('M d, Y', strtotime($app_date)); ?></p>
                        </div>
                        <span class="status-badge bg-yellow-100 text-yellow-700">Pending</span>
                    </div>
                    <div class="text-sm">
                        <p class="text-gray-500 text-xs">Requested Amount</p>
                        <p class="text-lg font-semibold text-gray-900">₱<?php echo number_format($app['loan_amount'], 2); ?></p>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Recent Payments -->
        <?php if (!empty($recent_payments)): ?>
        <div>
            <h2 class="text-lg font-semibold text-gray-900 mb-3">Recent Payments</h2>
            <div class="card rounded-2xl shadow-sm divide-y divide-gray-100">
                <?php foreach ($recent_payments as $payment): ?>
                <div class="p-4">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center">
                                <svg class="w-5 h-5 text-green-600" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                </svg>
                            </div>
                            <div>
                                <p class="text-sm font-medium text-gray-900">Loan #<?php echo $payment['loan_id']; ?></p>
                                <p class="text-xs text-gray-500"><?php echo date('M d, Y', strtotime($payment['payment_date'])); ?></p>
                            </div>
                        </div>
                        <p class="text-sm font-semibold text-gray-900">₱<?php echo number_format($payment['payment_amount'], 2); ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Empty State -->
        <?php if (empty($active_loans) && empty($pending_applications) && empty($recent_payments)): ?>
        <div class="card rounded-2xl p-8 text-center shadow-sm">
            <div class="w-16 h-16 mx-auto mb-4 bg-gray-100 rounded-full flex items-center justify-center">
                <svg class="w-8 h-8 text-gray-400" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M4 4a2 2 0 00-2 2v1h16V6a2 2 0 00-2-2H4z"/>
                    <path fill-rule="evenodd" d="M18 9H2v5a2 2 0 002 2h12a2 2 0 002-2V9zM4 13a1 1 0 011-1h1a1 1 0 110 2H5a1 1 0 01-1-1zm5-1a1 1 0 100 2h1a1 1 0 100-2H9z" clip-rule="evenodd"/>
                </svg>
            </div>
            <p class="text-gray-900 font-medium mb-2">No Active Loans</p>
            <p class="text-sm text-gray-500">Contact your loan officer to apply for a loan</p>
        </div>
        <?php endif; ?>
        
    </div>
    
    <!-- Bottom Navigation -->
    <div class="bottom-nav fixed bottom-0 left-0 right-0 border-t border-gray-200">
        <div class="flex items-center justify-around py-3">
            <a href="dashboard.php" class="nav-item active flex flex-col items-center gap-1">
                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M10.707 2.293a1 1 0 00-1.414 0l-7 7a1 1 0 001.414 1.414L4 10.414V17a1 1 0 001 1h2a1 1 0 001-1v-2a1 1 0 011-1h2a1 1 0 011 1v2a1 1 0 001 1h2a1 1 0 001-1v-6.586l.293.293a1 1 0 001.414-1.414l-7-7z"/>
                </svg>
                <span class="text-xs font-medium">Home</span>
            </a>
            <a href="loans.php" class="nav-item flex flex-col items-center gap-1 text-gray-400">
                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M4 4a2 2 0 00-2 2v1h16V6a2 2 0 00-2-2H4z"/>
                    <path fill-rule="evenodd" d="M18 9H2v5a2 2 0 002 2h12a2 2 0 002-2V9zM4 13a1 1 0 011-1h1a1 1 0 110 2H5a1 1 0 01-1-1zm5-1a1 1 0 100 2h1a1 1 0 100-2H9z" clip-rule="evenodd"/>
                </svg>
                <span class="text-xs font-medium">Loans</span>
            </a>
            <a href="applications.php" class="nav-item flex flex-col items-center gap-1 text-gray-400">
                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" clip-rule="evenodd"/>
                </svg>
                <span class="text-xs font-medium">Applications</span>
            </a>
            <a href="profile.php" class="nav-item flex flex-col items-center gap-1 text-gray-400">
                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd"/>
                </svg>
                <span class="text-xs font-medium">Profile</span>
            </a>
        </div>
    </div>
    
</body>
</html>