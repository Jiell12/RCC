<?php
/**
 * Loans Management
 * Loan Management System - Rosario, Batangas
 */

require_once '../config/database.php';
require_once '../config/auth.php';

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();

// Get all loans with client information
$stmt = $db->query("
    SELECT 
        l.*,
        c.first_name,
        c.last_name,
        c.contact_number,
        c.email,
        c.street_address,
        c.barangay,
        c.city,
        c.province,
        (SELECT COUNT(*) FROM payments WHERE loan_id = l.loan_id) as payment_count,
        (SELECT COALESCE(SUM(payment_amount), 0) FROM payments WHERE loan_id = l.loan_id) as total_paid
    FROM loans l
    JOIN clients c ON l.client_id = c.client_id
    ORDER BY 
        CASE l.loan_status
            WHEN 'active' THEN 1
            WHEN 'completed' THEN 2
            WHEN 'defaulted' THEN 3
            WHEN 'written_off' THEN 4
        END,
        l.disbursement_date DESC
");
$loans = $stmt->fetchAll();

// Get statistics
$stmt = $db->query("SELECT COUNT(*) as count FROM loans WHERE loan_status = 'active'");
$active_count = $stmt->fetch()['count'];

$stmt = $db->query("SELECT COUNT(*) as count FROM loans WHERE loan_status = 'completed'");
$completed_count = $stmt->fetch()['count'];

$stmt = $db->query("SELECT COALESCE(SUM(outstanding_balance), 0) as total FROM loans WHERE loan_status = 'active'");
$outstanding_total = $stmt->fetch()['total'];

$stmt = $db->query("SELECT COALESCE(SUM(total_paid), 0) as total FROM (SELECT loan_id, COALESCE(SUM(payment_amount), 0) as total_paid FROM payments GROUP BY loan_id) as p");
$total_collected = $stmt->fetch()['total'];

// Get first loan for default display
$selectedLoan = $loans[0] ?? null;
$selectedLoanId = $_GET['id'] ?? ($selectedLoan ? $selectedLoan['loan_id'] : null);

if ($selectedLoanId) {
    foreach ($loans as $loan) {
        if ($loan['loan_id'] == $selectedLoanId) {
            $selectedLoan = $loan;
            break;
        }
    }
}

// Get payments for selected loan
$payments = [];
if ($selectedLoan) {
    $stmt = $db->prepare("
        SELECT 
            p.*,
            u.username as recorded_by_name
        FROM payments p
        LEFT JOIN users u ON p.recorded_by = u.user_id
        WHERE p.loan_id = ?
        ORDER BY p.payment_date DESC, p.created_at DESC
    ");
    $stmt->execute([$selectedLoan['loan_id']]);
    $payments = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loans - Rosario Lending</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
        
        .loan-card {
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
        }
        
        .loan-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        }
        
        .loan-card.selected {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        
        .tab-button {
            transition: all 0.2s ease;
        }
        
        .tab-button.active {
            border-bottom: 3px solid white;
        }
    </style>
</head>
<body class="bg-gray-50">
    
    <!-- Top Navigation with Statistics -->
    <nav class="bg-gray-900 text-white">
        <div class="px-8 py-4">
            <div class="flex items-center justify-between mb-6">
                <div class="flex items-center gap-8">
                    <h1 class="text-lg font-bold">RCC</h1>
                    <div class="flex gap-6 text-sm">
                        <a href="dashboard.php" class="text-gray-400 hover:text-white transition-colors">Dashboard</a>
                        <a href="loans.php" class="text-white font-medium">Loans</a>
                        <a href="clients.php" class="text-gray-400 hover:text-white transition-colors">Clients</a>
                        <a href="applications.php" class="text-gray-400 hover:text-white transition-colors">Applications</a>
                        <a href="payments.php" class="text-gray-400 hover:text-white transition-colors">Payments</a>
                    </div>
                
                <div class="relative">
                <button id="profileBtn" class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center focus:outline-none">
                    <span class="text-sm font-bold">
                        <?php echo strtoupper(substr($admin_name, 0, 1)); ?>
                    </span>
                </button>

                <!-- Dropdown Menu -->
                <div id="profileMenu"
                     class="hidden absolute right-0 mt-2 w-40 bg-white text-gray-800 rounded-lg shadow-lg overflow-hidden">
                    <div class="px-4 py-3 border-b">
                        <p class="text-sm font-semibold"><?php echo htmlspecialchars($admin_name); ?></p>
                        <p class="text-xs text-gray-500">Administrator</p>
                    </div>
                    <a href="logout.php"
                       class="block px-4 py-2 text-sm hover:bg-gray-100 transition-colors">
                        Sign out
                    </a>
                </div>
            </div>
        </div>
    </div>
            
            <!-- Statistics in Header -->
            <div class="grid grid-cols-4 gap-4">
                <div class="bg-white/10 backdrop-blur-sm rounded-lg p-4 border border-white/20">
                    <div class="flex items-center justify-between mb-2">
                        <svg class="w-8 h-8 text-white/80" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M4 4a2 2 0 00-2 2v4a2 2 0 002 2V6h10a2 2 0 00-2-2H4zm2 6a2 2 0 012-2h8a2 2 0 012 2v4a2 2 0 01-2 2H8a2 2 0 01-2-2v-4zm6 4a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                    <div class="text-3xl font-bold text-white mb-1"><?php echo count($loans); ?></div>
                    <div class="text-sm text-gray-300">Total Loans</div>
                </div>
                
                <div class="bg-white/10 backdrop-blur-sm rounded-lg p-4 border border-white/20">
                    <div class="flex items-center justify-between mb-2">
                        <svg class="w-8 h-8 text-white/80" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                    <div class="text-3xl font-bold text-white mb-1"><?php echo $active_count; ?></div>
                    <div class="text-sm text-gray-300">Active Loans</div>
                </div>
                
                <div class="bg-white/10 backdrop-blur-sm rounded-lg p-4 border border-white/20">
                    <div class="flex items-center justify-between mb-2">
                        <svg class="w-8 h-8 text-white/80" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M8.433 7.418c.155-.103.346-.196.567-.267v1.698a2.305 2.305 0 01-.567-.267C8.07 8.34 8 8.114 8 8c0-.114.07-.34.433-.582zM11 12.849v-1.698c.22.071.412.164.567.267.364.243.433.468.433.582 0 .114-.07.34-.433.582a2.305 2.305 0 01-.567.267z"/>
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-13a1 1 0 10-2 0v.092a4.535 4.535 0 00-1.676.662C6.602 6.234 6 7.009 6 8c0 .99.602 1.765 1.324 2.246.48.32 1.054.545 1.676.662v1.941c-.391-.127-.68-.317-.843-.504a1 1 0 10-1.51 1.31c.562.649 1.413 1.076 2.353 1.253V15a1 1 0 102 0v-.092a4.535 4.535 0 001.676-.662C13.398 13.766 14 12.991 14 12c0-.99-.602-1.765-1.324-2.246A4.535 4.535 0 0011 9.092V7.151c.391.127.68.317.843.504a1 1 0 101.511-1.31c-.563-.649-1.413-1.076-2.354-1.253V5z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                    <div class="text-3xl font-bold text-white mb-1">₱<?php echo number_format($outstanding_total, 0); ?></div>
                    <div class="text-sm text-gray-300">Outstanding</div>
                </div>
                
                <div class="bg-white/10 backdrop-blur-sm rounded-lg p-4 border border-white/20">
                    <div class="flex items-center justify-between mb-2">
                        <svg class="w-8 h-8 text-white/80" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M4 4a2 2 0 00-2 2v4a2 2 0 002 2V6h10a2 2 0 00-2-2H4zm2 6a2 2 0 012-2h8a2 2 0 012 2v4a2 2 0 01-2 2H8a2 2 0 01-2-2v-4zm6 4a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                    <div class="text-3xl font-bold text-white mb-1">₱<?php echo number_format($total_collected, 0); ?></div>
                    <div class="text-sm text-gray-300">Total Collected</div>
                </div>
            </div>
        </div>
    </nav>
    
    <!-- Tabs Navigation -->
    <div class="bg-white border-b border-gray-200">
        <div class="px-8">
            <div class="flex gap-8">
                <button onclick="showTab('loans')" class="tab-button active px-4 py-4 text-gray-900 font-semibold text-sm">
                    Loan Portfolio
                </button>
                <button onclick="showTab('calculator')" class="tab-button px-4 py-4 text-gray-600 font-semibold text-sm hover:text-gray-900">
                    Loan Calculator
                </button>
            </div>
        </div>
    </div>
    
    <!-- Loans Tab Content -->
    <div id="loansTab" class="tab-content">
        <div class="p-8">
            <!-- Search & Filters -->
            <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
                <div class="flex items-center gap-4">
                    <div class="flex-1 relative">
                        <input type="text" id="searchLoans" placeholder="Search by loan ID or client name..." 
                               class="w-full pl-12 pr-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                               onkeyup="filterLoans()">
                        <svg class="w-5 h-5 text-gray-400 absolute left-4 top-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                    </div>
                    <div class="flex gap-2">
                        <button onclick="filterByStatus('all')" class="status-filter px-5 py-3 bg-blue-600 text-white rounded-lg font-medium transition-colors">
                            All
                        </button>
                        <button onclick="filterByStatus('active')" class="status-filter px-5 py-3 bg-gray-100 text-gray-700 rounded-lg font-medium hover:bg-gray-200 transition-colors">
                            Active
                        </button>
                        <button onclick="filterByStatus('completed')" class="status-filter px-5 py-3 bg-gray-100 text-gray-700 rounded-lg font-medium hover:bg-gray-200 transition-colors">
                            Completed
                        </button>
                        <button onclick="filterByStatus('defaulted')" class="status-filter px-5 py-3 bg-gray-100 text-gray-700 rounded-lg font-medium hover:bg-gray-200 transition-colors">
                            Defaulted
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- Loans Grid -->
            <?php if (empty($loans)): ?>
            <div class="text-center py-16">
                <svg class="w-20 h-20 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <p class="text-gray-500 font-medium">No loans found</p>
            </div>
            <?php else: ?>
            <div id="loansGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php foreach ($loans as $loan): 
                    $progress = ($loan['total_amount'] > 0) ? (($loan['total_paid'] / $loan['total_amount']) * 100) : 0;
                    $statusConfig = [
                        'active' => ['bg' => 'bg-emerald-100', 'text' => 'text-emerald-700', 'border' => 'border-emerald-200'],
                        'completed' => ['bg' => 'bg-blue-100', 'text' => 'text-blue-700', 'border' => 'border-blue-200'],
                        'defaulted' => ['bg' => 'bg-red-100', 'text' => 'text-red-700', 'border' => 'border-red-200'],
                        'written_off' => ['bg' => 'bg-gray-100', 'text' => 'text-gray-700', 'border' => 'border-gray-200']
                    ];
                    $status = $statusConfig[$loan['loan_status']] ?? $statusConfig['written_off'];
                ?>
                <div class="loan-card bg-white rounded-xl border-2 border-gray-200 overflow-hidden <?php echo ($selectedLoan && $selectedLoan['loan_id'] == $loan['loan_id']) ? 'selected' : ''; ?>" 
                     data-loan-id="<?php echo $loan['loan_id']; ?>"
                     data-status="<?php echo $loan['loan_status']; ?>"
                     data-client="<?php echo htmlspecialchars($loan['first_name'] . ' ' . $loan['last_name']); ?>"
                     onclick="selectLoan(<?php echo $loan['loan_id']; ?>)">
                    
                    <!-- Header -->
                    <div class="bg-gradient-to-r from-gray-900 to-gray-800 p-6 text-white">
                        <div class="flex items-start justify-between mb-3">
                            <div>
                                <p class="text-sm text-gray-400 mb-1">Loan ID</p>
                                <h3 class="text-2xl font-bold">LN-<?php echo str_pad($loan['loan_id'], 4, '0', STR_PAD_LEFT); ?></h3>
                            </div>
                            <span class="px-3 py-1.5 <?php echo $status['bg']; ?> <?php echo $status['text']; ?> rounded-full text-xs font-bold capitalize">
                                <?php echo $loan['loan_status']; ?>
                            </span>
                        </div>
                        <p class="text-lg font-semibold"><?php echo htmlspecialchars($loan['first_name'] . ' ' . $loan['last_name']); ?></p>
                        <p class="text-sm text-gray-400"><?php echo htmlspecialchars($loan['contact_number']); ?></p>
                    </div>
                    
                    <!-- Body -->
                    <div class="p-6">
                        <!-- Amount Info -->
                        <div class="grid grid-cols-2 gap-4 mb-6">
                            <div>
                                <p class="text-xs text-gray-500 mb-1">Principal</p>
                                <p class="text-lg font-bold text-gray-900">₱<?php echo number_format($loan['principal_amount'], 0); ?></p>
                            </div>
                            <div>
                                <p class="text-xs text-gray-500 mb-1">Total Amount</p>
                                <p class="text-lg font-bold text-gray-900">₱<?php echo number_format($loan['total_amount'], 0); ?></p>
                            </div>
                        </div>
                        
                        <!-- Progress Bar -->
                        <div class="mb-6">
                            <div class="flex items-center justify-between mb-2">
                                <span class="text-xs font-medium text-gray-600">Payment Progress</span>
                                <span class="text-xs font-bold text-emerald-600"><?php echo number_format($progress, 0); ?>%</span>
                            </div>
                            <div class="h-2 bg-gray-100 rounded-full overflow-hidden">
                                <div class="h-full bg-gradient-to-r from-emerald-500 to-emerald-600" style="width: <?php echo $progress; ?>%"></div>
                            </div>
                        </div>
                        
                        <!-- Outstanding Balance -->
                        <div class="bg-orange-50 border border-orange-200 rounded-lg p-4 mb-4">
                            <p class="text-xs text-orange-600 mb-1">Outstanding Balance</p>
                            <p class="text-2xl font-bold text-orange-700">₱<?php echo number_format($loan['outstanding_balance'], 2); ?></p>
                        </div>
                        
                        <!-- Details -->
                        <div class="grid grid-cols-2 gap-3 text-sm">
                            <div>
                                <p class="text-gray-500">Start Date</p>
                                <p class="font-semibold text-gray-900"><?php echo date('M d, Y', strtotime($loan['start_date'])); ?></p>
                            </div>
                            <div>
                                <p class="text-gray-500">Due Date</p>
                                <p class="font-semibold text-gray-900"><?php echo date('M d, Y', strtotime($loan['due_date'])); ?></p>
                            </div>
                            <div>
                                <p class="text-gray-500">Interest Rate</p>
                                <p class="font-semibold text-gray-900"><?php echo number_format($loan['interest_rate'], 1); ?>%</p>
                            </div>
                            <div>
                                <p class="text-gray-500">Payments</p>
                                <p class="font-semibold text-gray-900"><?php echo $loan['payment_count']; ?> made</p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Footer -->
                    <div class="border-t border-gray-200 p-4 bg-gray-50">
                        <button onclick="window.location.href='loan_details.php?id=<?php echo $loan['loan_id']; ?>'; event.stopPropagation();" 
                                class="w-full px-4 py-2.5 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700 transition-colors text-sm">
                            View Details
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Calculator Tab Content -->
    <div id="calculatorTab" class="tab-content hidden">
        <div class="p-8">
            <div class="max-w-5xl mx-auto">
                <div class="bg-white rounded-2xl shadow-lg border border-gray-200 overflow-hidden">
                    <div class="bg-gradient-to-r from-blue-600 to-blue-700 p-8 text-white">
                        <h2 class="text-3xl font-bold mb-2">Loan Calculator</h2>
                        <p class="text-blue-100">Calculate your loan payments using Philippine lending standards</p>
                    </div>
                    
                    <div class="p-8">
                        <div class="grid md:grid-cols-2 gap-8">
                            <!-- Input Section -->
                            <div class="space-y-6">
                                <h3 class="text-xl font-bold text-gray-900 mb-4">Loan Details</h3>
                                
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Loan Amount (₱)</label>
                                    <input type="number" id="loanAmount" value="50000" min="1000" step="1000"
                                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-transparent text-lg font-semibold"
                                           oninput="calculateLoan()">
                                    <p class="text-xs text-gray-500 mt-1">Enter amount between ₱1,000 - ₱3,000,000</p>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Interest Rate (% per month)</label>
                                    <input type="number" id="interestRate" value="2" min="0.1" max="6" step="0.1"
                                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-transparent text-lg font-semibold"
                                           oninput="calculateLoan()">
                                    <p class="text-xs text-gray-500 mt-1">SEC cap: Maximum 6% per month</p>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Loan Term (months)</label>
                                    <input type="number" id="loanTerm" value="12" min="1" max="60" step="1"
                                           class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-transparent text-lg font-semibold"
                                           oninput="calculateLoan()">
                                    <p class="text-xs text-gray-500 mt-1">Enter term between 1-60 months</p>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-semibold text-gray-700 mb-2">Calculation Method</label>
                                    <select id="calcMethod" onchange="calculateLoan()"
                                            class="w-full px-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-transparent font-semibold">
                                        <option value="addon">Add-On Interest (Most Common)</option>
                                        <option value="diminishing">Diminishing Balance</option>
                                    </select>
                                </div>
                                
                                <button onclick="calculateLoan()" 
                                        class="w-full py-4 bg-blue-600 text-white rounded-xl font-bold text-lg hover:bg-blue-700 transition-colors shadow-lg">
                                    Calculate Loan
                                </button>
                            </div>
                            
                            <!-- Results Section -->
                            <div class="space-y-6">
                                <h3 class="text-xl font-bold text-gray-900 mb-4">Calculation Results</h3>
                                
                                <div class="bg-gradient-to-br from-blue-50 to-blue-100 rounded-xl p-6 border-2 border-blue-200">
                                    <p class="text-sm text-blue-700 font-semibold mb-2">Monthly Payment</p>
                                    <p class="text-4xl font-bold text-blue-900" id="monthlyPayment">₱0.00</p>
                                </div>
                                
                                <div class="grid grid-cols-2 gap-4">
                                    <div class="bg-gray-50 rounded-xl p-5 border border-gray-200">
                                        <p class="text-xs text-gray-600 font-semibold mb-1">Principal Amount</p>
                                        <p class="text-xl font-bold text-gray-900" id="principalDisplay">₱0.00</p>
                                    </div>
                                    <div class="bg-gray-50 rounded-xl p-5 border border-gray-200">
                                        <p class="text-xs text-gray-600 font-semibold mb-1">Total Interest</p>
                                        <p class="text-xl font-bold text-gray-900" id="totalInterest">₱0.00</p>
                                    </div>
                                </div>
                                
                                <div class="bg-orange-50 rounded-xl p-5 border-2 border-orange-200">
                                    <p class="text-sm text-orange-700 font-semibold mb-2">Total Amount to Repay</p>
                                    <p class="text-3xl font-bold text-orange-900" id="totalRepay">₱0.00</p>
                                </div>
                                
                                <div class="bg-gray-50 rounded-xl p-5 border border-gray-200">
                                    <p class="text-xs text-gray-600 font-semibold mb-3">Additional Information</p>
                                    <div class="space-y-2 text-sm">
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Annual Interest Rate:</span>
                                            <span class="font-bold text-gray-900" id="annualRate">0%</span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Effective Interest Rate:</span>
                                            <span class="font-bold text-gray-900" id="effectiveRate">0%</span>
                                        </div>
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Total Payments:</span>
                                            <span class="font-bold text-gray-900" id="totalPayments">0</span>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                                    <p class="text-xs text-blue-800 font-semibold mb-1">💡 Note</p>
                                    <p class="text-xs text-blue-700 leading-relaxed">
                                        Calculations are based on Philippine lending standards. Add-On Interest is the most common method used by local lenders. Actual rates may vary by lender.
                                    </p>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Payment Schedule Table -->
                        <div class="mt-8">
                            <h3 class="text-xl font-bold text-gray-900 mb-4">Payment Schedule</h3>
                            <div class="bg-white border border-gray-200 rounded-xl overflow-hidden">
                                <div class="overflow-x-auto max-h-96">
                                    <table class="w-full">
                                        <thead class="bg-gray-50 border-b border-gray-200 sticky top-0">
                                            <tr>
                                                <th class="px-4 py-3 text-left text-xs font-bold text-gray-700 uppercase">Payment #</th>
                                                <th class="px-4 py-3 text-right text-xs font-bold text-gray-700 uppercase">Payment Amount</th>
                                                <th class="px-4 py-3 text-right text-xs font-bold text-gray-700 uppercase">Principal</th>
                                                <th class="px-4 py-3 text-right text-xs font-bold text-gray-700 uppercase">Interest</th>
                                                <th class="px-4 py-3 text-right text-xs font-bold text-gray-700 uppercase">Balance</th>
                                            </tr>
                                        </thead>
                                        <tbody id="scheduleTable" class="divide-y divide-gray-200">
                                            <tr>
                                                <td colspan="5" class="px-4 py-8 text-center text-gray-500">
                                                    Click "Calculate Loan" to generate payment schedule
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script>
        // Tab switching
        function showTab(tabName) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.add('hidden');
            });
            
            // Remove active class from all buttons
            document.querySelectorAll('.tab-button').forEach(btn => {
                btn.classList.remove('active', 'text-gray-900', 'border-b-white');
                btn.classList.add('text-gray-600');
            });
            
            // Show selected tab
            if (tabName === 'loans') {
                document.getElementById('loansTab').classList.remove('hidden');
                document.querySelectorAll('.tab-button')[0].classList.add('active', 'text-gray-900');
                document.querySelectorAll('.tab-button')[0].classList.remove('text-gray-600');
            } else if (tabName === 'calculator') {
                document.getElementById('calculatorTab').classList.remove('hidden');
                document.querySelectorAll('.tab-button')[1].classList.add('active', 'text-gray-900');
                document.querySelectorAll('.tab-button')[1].classList.remove('text-gray-600');
                calculateLoan(); // Auto-calculate on tab open
            }
        }
        
        // Loan Calculator Function
        function calculateLoan() {
            const principal = parseFloat(document.getElementById('loanAmount').value) || 0;
            const monthlyRate = parseFloat(document.getElementById('interestRate').value) / 100 || 0;
            const term = parseInt(document.getElementById('loanTerm').value) || 0;
            const method = document.getElementById('calcMethod').value;
            
            if (principal <= 0 || term <= 0) {
                return;
            }
            
            let monthlyPayment, totalInterest, totalAmount;
            let schedule = [];
            
            if (method === 'addon') {
                // Add-On Interest Method (Most common in PH)
                // Total Interest = Principal × Monthly Rate × Term
                totalInterest = principal * monthlyRate * term;
                totalAmount = principal + totalInterest;
                monthlyPayment = totalAmount / term;
                
                // Generate schedule for add-on method
                let balance = principal;
                const principalPerPayment = principal / term;
                const interestPerPayment = totalInterest / term;
                
                for (let i = 1; i <= term; i++) {
                    schedule.push({
                        payment: i,
                        amount: monthlyPayment,
                        principal: principalPerPayment,
                        interest: interestPerPayment,
                        balance: balance - principalPerPayment
                    });
                    balance -= principalPerPayment;
                }
                
            } else {
                // Diminishing Balance Method (More accurate)
                const r = monthlyRate;
                monthlyPayment = principal * (r * Math.pow(1 + r, term)) / (Math.pow(1 + r, term) - 1);
                
                let balance = principal;
                totalInterest = 0;
                
                for (let i = 1; i <= term; i++) {
                    const interestPayment = balance * r;
                    const principalPayment = monthlyPayment - interestPayment;
                    totalInterest += interestPayment;
                    
                    schedule.push({
                        payment: i,
                        amount: monthlyPayment,
                        principal: principalPayment,
                        interest: interestPayment,
                        balance: balance - principalPayment
                    });
                    
                    balance -= principalPayment;
                }
                
                totalAmount = principal + totalInterest;
            }
            
            // Calculate effective annual rate
            const annualRate = monthlyRate * 12 * 100;
            const effectiveRate = method === 'addon' 
                ? (totalInterest / principal / term * 12 * 100) 
                : annualRate;
            
            // Update display
            document.getElementById('monthlyPayment').textContent = '₱' + monthlyPayment.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            document.getElementById('principalDisplay').textContent = '₱' + principal.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            document.getElementById('totalInterest').textContent = '₱' + totalInterest.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            document.getElementById('totalRepay').textContent = '₱' + totalAmount.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
            document.getElementById('annualRate').textContent = annualRate.toFixed(2) + '%';
            document.getElementById('effectiveRate').textContent = effectiveRate.toFixed(2) + '%';
            document.getElementById('totalPayments').textContent = term + ' months';
            
            // Generate payment schedule table
            const tableBody = document.getElementById('scheduleTable');
            tableBody.innerHTML = '';
            
            schedule.forEach((row, index) => {
                const tr = document.createElement('tr');
                tr.className = index % 2 === 0 ? 'bg-white' : 'bg-gray-50';
                tr.innerHTML = `
                    <td class="px-4 py-3 text-sm font-semibold text-gray-900">${row.payment}</td>
                    <td class="px-4 py-3 text-sm text-right font-bold text-gray-900">₱${row.amount.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="px-4 py-3 text-sm text-right text-gray-700">₱${row.principal.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="px-4 py-3 text-sm text-right text-gray-700">₱${row.interest.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="px-4 py-3 text-sm text-right font-semibold text-orange-600">₱${Math.max(0, row.balance).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                `;
                tableBody.appendChild(tr);
            });
        }
        
        // Loan selection and filtering functions
        function selectLoan(loanId) {
            document.querySelectorAll('.loan-card').forEach(card => {
                card.classList.remove('selected');
            });
            document.querySelector(`[data-loan-id="${loanId}"]`).classList.add('selected');
        }
        
        function filterLoans() {
            const search = document.getElementById('searchLoans').value.toLowerCase();
            const cards = document.querySelectorAll('.loan-card');
            
            cards.forEach(card => {
                const client = card.dataset.client.toLowerCase();
                const loanId = card.dataset.loanId;
                
                if (client.includes(search) || loanId.includes(search) || ('ln-' + loanId.padStart(4, '0')).includes(search)) {
                    card.style.display = '';
                } else {
                    card.style.display = 'none';
                }
            });
        }
        
        function filterByStatus(status) {
            // Update active button
            document.querySelectorAll('.status-filter').forEach(btn => {
                btn.classList.remove('bg-blue-600', 'text-white');
                btn.classList.add('bg-gray-100', 'text-gray-700');
            });
            event.target.classList.add('bg-blue-600', 'text-white');
            event.target.classList.remove('bg-gray-100', 'text-gray-700');
            
            // Filter cards
            const cards = document.querySelectorAll('.loan-card');
            cards.forEach(card => {
                if (status === 'all' || card.dataset.status === status) {
                    card.style.display = '';
                } else {
                    card.style.display = 'none';
                }
            });
        }
        
        // Auto-calculate on page load
        window.addEventListener('load', function() {
            calculateLoan();
        });
        // Toggle dropdown visibility
    const profileBtn = document.getElementById('profileBtn');
    const profileMenu = document.getElementById('profileMenu');

    profileBtn.addEventListener('click', () => {
        profileMenu.classList.toggle('hidden');
    });

    // Hide dropdown when clicking outside
    window.addEventListener('click', (e) => {
        if (!profileBtn.contains(e.target) && !profileMenu.contains(e.target)) {
            profileMenu.classList.add('hidden');
        }
    });
    </script>
    
</body>
</html>