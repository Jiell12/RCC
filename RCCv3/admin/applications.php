<?php
/**
 * Loan Applications Management
 * Loan Management System - Rosario, Batangas
 */

require_once '../config/database.php';
require_once '../config/auth.php';

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();

// Get all loan applications
$stmt = $db->query("
    SELECT 
        la.*,
        c.first_name,
        c.last_name,
        c.contact_number,
        c.credit_score,
        CASE 
            WHEN la.payment_frequency = 'daily' THEN la.term_days
            WHEN la.payment_frequency = 'monthly' THEN la.term_months
        END as loan_term
    FROM loan_applications la
    JOIN clients c ON la.client_id = c.client_id
    ORDER BY 
        CASE la.application_status
            WHEN 'pending' THEN 1
            WHEN 'approved' THEN 2
            WHEN 'rejected' THEN 3
            WHEN 'cancelled' THEN 4
        END,
        la.application_date DESC
");
$applications = $stmt->fetchAll();

// Get statistics for each status
$stmt = $db->query("SELECT application_status, COUNT(*) as count FROM loan_applications GROUP BY application_status");
$status_counts = [];
while ($row = $stmt->fetch()) {
    $status_counts[$row['application_status']] = $row['count'];
}

$pending_count = $status_counts['pending'] ?? 0;
$approved_count = $status_counts['approved'] ?? 0;
$rejected_count = $status_counts['rejected'] ?? 0;
$cancelled_count = $status_counts['cancelled'] ?? 0;
$total_count = count($applications);

// Get total amounts by status
$stmt = $db->query("
    SELECT 
        application_status, 
        COALESCE(SUM(loan_amount), 0) as total_amount 
    FROM loan_applications 
    GROUP BY application_status
");
$status_amounts = [];
while ($row = $stmt->fetch()) {
    $status_amounts[$row['application_status']] = $row['total_amount'];
}

// Get applications by month (last 6 months)
$stmt = $db->query("
    SELECT 
        TO_CHAR(application_date, 'Mon') as month,
        COUNT(*) as count
    FROM loan_applications
    WHERE application_date >= CURRENT_DATE - INTERVAL '6 months'
    GROUP BY TO_CHAR(application_date, 'YYYY-MM'), TO_CHAR(application_date, 'Mon')
    ORDER BY TO_CHAR(application_date, 'YYYY-MM')
");
$monthly_data = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loan Applications - Rosario Lending</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
        
        .app-row {
            transition: all 0.2s ease;
            cursor: pointer;
        }
        
        .app-row:hover {
            background: #f8fafc;
        }
        
        .app-row.selected {
            background: #eff6ff;
            border-left: 4px solid #3b82f6;
        }
        
        .app-row.hidden {
            display: none;
        }
        
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
        }
        
        .filter-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 14px;
            font-weight: 500;
        }
        
        .filter-item:hover {
            background: #f1f5f9;
        }
        
        .filter-item.active {
            background: #3b82f6;
            color: white;
        }
        
        .filter-item .count {
            margin-left: auto;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .filter-item:not(.active) .count {
            background: #e2e8f0;
            color: #475569;
        }
        
        .filter-item.active .count {
            background: rgba(255, 255, 255, 0.2);
            color: white;
        }
        
        .details-panel {
            position: fixed;
            top: 0;
            right: -600px;
            width: 600px;
            height: 100vh;
            background: white;
            box-shadow: -4px 0 24px rgba(0, 0, 0, 0.1);
            transition: right 0.3s ease;
            z-index: 1000;
            overflow-y: auto;
        }
        
        .details-panel.open {
            right: 0;
        }
        
        .overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.3);
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.3s ease;
            z-index: 999;
        }
        
        .overlay.active {
            opacity: 1;
            pointer-events: all;
        }
        
        /* Scrollable table container */
        .table-scroll-container {
            max-height: calc(100vh - 520px);
            overflow-y: auto;
            overflow-x: hidden;
        }
        
        .table-scroll-container::-webkit-scrollbar {
            width: 8px;
        }
        
        .table-scroll-container::-webkit-scrollbar-track {
            background: #f1f5f9;
        }
        
        .table-scroll-container::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 4px;
        }
        
        .table-scroll-container::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
        
        .search-highlight {
            background-color: #fef08a;
            font-weight: 600;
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
                        <a href="loans.php" class="text-gray-400 hover:text-white transition-colors">Loans</a>
                        <a href="clients.php" class="text-gray-400 hover:text-white transition-colors">Clients</a>
                        <a href="applications.php" class="text-white font-medium border-b-2 border-white pb-1">Applications</a>
                        <a href="payments.php" class="text-gray-400 hover:text-white transition-colors">Payments</a>
                    </div>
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
    </nav>
    
    <!-- Main Container -->
    <div class="flex">
        
        <!-- Left Sidebar - Filters -->
        <div class="w-64 bg-white border-r border-gray-200 min-h-screen p-6">
            
            <!-- New Application Button -->
            <a href="application_new.php" class="flex items-center justify-center gap-2 w-full px-4 py-3 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700 transition-colors mb-8 shadow-sm">
                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" clip-rule="evenodd"/>
                </svg>
                Create Application
            </a>
            
            <!-- Status Filters -->
            <div class="space-y-2 mb-8">
                <div class="filter-item active" onclick="filterApplications('all')">
                    <span>All</span>
                    <span class="count"><?php echo $total_count; ?></span>
                </div>
                
                <div class="filter-item" onclick="filterApplications('pending')">
                    <span class="w-2 h-2 bg-yellow-500 rounded-full"></span>
                    <span>Pending</span>
                    <span class="count"><?php echo $pending_count; ?></span>
                </div>
                
                <div class="filter-item" onclick="filterApplications('approved')">
                    <span class="w-2 h-2 bg-green-500 rounded-full"></span>
                    <span>Approved</span>
                    <span class="count"><?php echo $approved_count; ?></span>
                </div>
                
                <div class="filter-item" onclick="filterApplications('rejected')">
                    <span class="w-2 h-2 bg-red-500 rounded-full"></span>
                    <span>Rejected</span>
                    <span class="count"><?php echo $rejected_count; ?></span>
                </div>
                
                <div class="filter-item" onclick="filterApplications('cancelled')">
                    <span class="w-2 h-2 bg-gray-500 rounded-full"></span>
                    <span>Cancelled</span>
                    <span class="count"><?php echo $cancelled_count; ?></span>
                </div>
            </div>
            
            <!-- Date Filters -->
            <div class="pt-6 border-t border-gray-200">
                <p class="text-xs font-semibold text-gray-500 uppercase mb-3">Update Date</p>
                <div class="space-y-1">
                    <button class="w-full text-left px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg transition-colors">
                        Today
                    </button>
                    <button class="w-full text-left px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg transition-colors">
                        Yesterday
                    </button>
                    <button class="w-full text-left px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg transition-colors">
                        This week
                    </button>
                    <button class="w-full text-left px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-lg transition-colors">
                        All time
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Main Content Area -->
        <div class="flex-1">
            
            <!-- Header -->
            <div class="bg-white border-b border-gray-200 px-8 py-6">
                <div class="flex items-center justify-between">
                    <h2 class="text-2xl font-bold text-gray-900">All applications today</h2>
                    <div class="relative">
                        <input 
                            type="text" 
                            id="searchInput"
                            placeholder="Search by name, ID, amount..." 
                            class="pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent w-80"
                            onkeyup="searchApplications()"
                        >
                        <svg class="w-5 h-5 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                    </div>
                </div>
            </div>
            
            <!-- Charts Section -->
            <div class="px-6 py-6 bg-gray-50">
                <div class="grid grid-cols-2 gap-6">
                    
                    <!-- Chart 1: Application Status Distribution -->
                    <div class="bg-white rounded-xl border border-gray-200 p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-gray-900 mb-4">Application Status</h3>
                        <div class="h-48">
                            <canvas id="statusChart"></canvas>
                        </div>
                    </div>
                    
                    <!-- Chart 2: Applications Trend -->
                    <div class="bg-white rounded-xl border border-gray-200 p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-gray-900 mb-4">Applications Trend (6 Months)</h3>
                        <div class="h-48">
                            <canvas id="trendChart"></canvas>
                        </div>
                    </div>
                    
                </div>
            </div>
            
            <!-- Applications Table -->
            <div class="p-6">
                <div class="bg-white rounded-lg border border-gray-200 overflow-hidden shadow-sm">
                    
                    <!-- Table Header -->
                    <div class="bg-gray-50 border-b border-gray-200 px-6 py-3 sticky top-0 z-10">
                        <div class="grid grid-cols-12 gap-4 text-xs font-semibold text-gray-600 uppercase">
                            <div class="col-span-1">Loan</div>
                            <div class="col-span-2">Client</div>
                            <div class="col-span-2">Amount</div>
                            <div class="col-span-2">Terms</div>
                            <div class="col-span-2">Status</div>
                            <div class="col-span-2">Created</div>
                            <div class="col-span-1">Updated</div>
                        </div>
                    </div>
                    
                    <!-- Table Body - Scrollable -->
                    <div id="applicationsTable" class="table-scroll-container">
                        <?php if (count($applications) > 0): ?>
                            <?php foreach ($applications as $index => $app): 
                                $totalInterest = ($app['loan_amount'] * $app['interest_rate']) / 100;
                                $totalAmount = $app['loan_amount'] + $totalInterest;
                                
                                $statusConfig = [
                                    'pending' => ['class' => 'bg-yellow-50 text-yellow-700 border border-yellow-200', 'text' => 'Pending', 'dot' => 'bg-yellow-500'],
                                    'approved' => ['class' => 'bg-green-50 text-green-700 border border-green-200', 'text' => 'Approved', 'dot' => 'bg-green-500'],
                                    'rejected' => ['class' => 'bg-red-50 text-red-700 border border-red-200', 'text' => 'Rejected', 'dot' => 'bg-red-500'],
                                    'cancelled' => ['class' => 'bg-gray-50 text-gray-700 border border-gray-200', 'text' => 'Cancelled', 'dot' => 'bg-gray-500']
                                ];
                                $status = $statusConfig[$app['application_status']] ?? $statusConfig['cancelled'];
                                
                                $fullName = $app['first_name'] . ' ' . $app['last_name'];
                            ?>
                            
                            <div class="app-row border-b border-gray-100 px-6 py-4" 
                                 data-status="<?php echo $app['application_status']; ?>"
                                 data-app-id="<?php echo $app['application_id']; ?>"
                                 data-client-name="<?php echo strtolower($fullName); ?>"
                                 data-loan-amount="<?php echo $app['loan_amount']; ?>"
                                 data-contact="<?php echo $app['contact_number']; ?>"
                                 onclick='showDetails(<?php echo json_encode($app); ?>)'>
                                <div class="grid grid-cols-12 gap-4 items-center">
                                    
                                    <!-- Loan ID -->
                                    <div class="col-span-1">
                                        <span class="font-semibold text-gray-900 text-sm loan-id">#<?php echo $app['application_id']; ?></span>
                                    </div>
                                    
                                    <!-- Client -->
                                    <div class="col-span-2">
                                        <p class="font-semibold text-gray-900 text-sm client-name"><?php echo htmlspecialchars($fullName); ?></p>
                                    </div>
                                    
                                    <!-- Amount -->
                                    <div class="col-span-2">
                                        <p class="font-bold text-gray-900 loan-amount">₱<?php echo number_format($app['loan_amount'], 0); ?></p>
                                        <p class="text-xs text-gray-500"><?php echo $app['interest_rate']; ?>% interest</p>
                                    </div>
                                    
                                    <!-- Terms -->
                                    <div class="col-span-2">
                                        <p class="font-medium text-gray-900 text-sm">
                                            <?php 
                                            if ($app['payment_frequency'] == 'daily') {
                                                echo $app['term_days'] . ' days';
                                            } else {
                                                echo $app['term_months'] . ' months';
                                            }
                                            ?>
                                        </p>
                                        <p class="text-xs text-gray-500 capitalize"><?php echo $app['payment_frequency']; ?></p>
                                    </div>
                                    
                                    <!-- Status -->
                                    <div class="col-span-2">
                                        <span class="status-badge <?php echo $status['class']; ?>">
                                            <span class="w-2 h-2 <?php echo $status['dot']; ?> rounded-full"></span>
                                            <?php echo $status['text']; ?>
                                        </span>
                                    </div>
                                    
                                    <!-- Created -->
                                    <div class="col-span-2">
                                        <p class="text-sm text-gray-900"><?php echo date('d.m.Y', strtotime($app['application_date'])); ?></p>
                                    </div>
                                    
                                    <!-- Updated -->
                                    <div class="col-span-1">
                                        <p class="text-sm text-gray-500">
                                            <?php 
                                            $updated = strtotime($app['updated_at'] ?? $app['application_date']);
                                            $now = time();
                                            $diff = $now - $updated;
                                            
                                            if ($diff < 3600) {
                                                echo 'Just now';
                                            } elseif ($diff < 86400) {
                                                echo 'Today, ' . date('H:i', $updated);
                                            } else {
                                                echo date('d.m.Y', $updated);
                                            }
                                            ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                            
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="p-16 text-center">
                                <svg class="w-20 h-20 text-gray-300 mx-auto mb-4" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" clip-rule="evenodd"/>
                                </svg>
                                <p class="text-gray-500 font-medium mb-4">No applications found</p>
                                <a href="application_new.php" class="inline-block px-6 py-3 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700">
                                    Create First Application
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                </div>
            </div>
            
        </div>
        
    </div>
    
    <!-- Overlay -->
    <div id="overlay" class="overlay" onclick="closeDetails()"></div>
    
    <!-- Details Side Panel -->
    <div id="detailsPanel" class="details-panel">
        <div class="sticky top-0 bg-white border-b border-gray-200 p-6 flex items-center justify-between z-10">
            <h3 class="text-xl font-bold text-gray-900">Application Details</h3>
            <button onclick="closeDetails()" class="p-2 hover:bg-gray-100 rounded-lg transition-colors">
                <svg class="w-6 h-6 text-gray-500" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/>
                </svg>
            </button>
        </div>
        
        <div id="detailsContent" class="p-6">
            <!-- Content will be loaded here -->
        </div>
    </div>
    
    <script>
        // Initialize Charts
        const statusCtx = document.getElementById('statusChart').getContext('2d');
        const statusChart = new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: ['Pending', 'Approved', 'Rejected', 'Cancelled'],
                datasets: [{
                    data: [<?php echo $pending_count; ?>, <?php echo $approved_count; ?>, <?php echo $rejected_count; ?>, <?php echo $cancelled_count; ?>],
                    backgroundColor: ['#eab308', '#22c55e', '#ef4444', '#6b7280'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            padding: 15,
                            font: { size: 12, family: 'Inter' }
                        }
                    }
                }
            }
        });
        
        const trendCtx = document.getElementById('trendChart').getContext('2d');
        const trendChart = new Chart(trendCtx, {
            type: 'line',
            data: {
                labels: [<?php 
                    $labels = array_map(function($item) { return "'" . $item['month'] . "'"; }, $monthly_data);
                    echo implode(',', $labels);
                ?>],
                datasets: [{
                    label: 'Applications',
                    data: [<?php 
                        $counts = array_map(function($item) { return $item['count']; }, $monthly_data);
                        echo implode(',', $counts);
                    ?>],
                    borderColor: '#3b82f6',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    fill: true,
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { 
                            stepSize: 1,
                            font: { size: 11 }
                        },
                        grid: { color: '#f1f5f9' }
                    },
                    x: {
                        ticks: { font: { size: 11 } },
                        grid: { display: false }
                    }
                }
            }
        });
        
        let currentFilter = 'all';
        
        function filterApplications(status) {
            currentFilter = status;
            
            // Update filter item styles
            document.querySelectorAll('.filter-item').forEach(item => {
                item.classList.remove('active');
            });
            event.target.closest('.filter-item').classList.add('active');
            
            // Apply both filter and search
            applyFiltersAndSearch();
        }
        
        function searchApplications() {
            applyFiltersAndSearch();
        }
        
        function applyFiltersAndSearch() {
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            const rows = document.querySelectorAll('.app-row');
            
            rows.forEach(row => {
                const rowStatus = row.dataset.status;
                const clientName = row.dataset.clientName;
                const loanId = row.dataset.appId;
                const loanAmount = row.dataset.loanAmount;
                const contact = row.dataset.contact;
                
                // Check status filter
                const statusMatch = currentFilter === 'all' || rowStatus === currentFilter;
                
                // Check search term
                const searchMatch = searchTerm === '' || 
                    clientName.includes(searchTerm) ||
                    loanId.includes(searchTerm) ||
                    loanAmount.includes(searchTerm) ||
                    contact.includes(searchTerm);
                
                // Show row only if both conditions are met
                if (statusMatch && searchMatch) {
                    row.classList.remove('hidden');
                } else {
                    row.classList.add('hidden');
                }
            });
        }
        
        function showDetails(appData) {
            const totalInterest = (parseFloat(appData.loan_amount) * parseFloat(appData.interest_rate)) / 100;
            const totalAmount = parseFloat(appData.loan_amount) + totalInterest;
            
            const statusConfig = {
                'pending': '<span class="status-badge bg-yellow-50 text-yellow-700 border border-yellow-200"><span class="w-2 h-2 bg-yellow-500 rounded-full"></span>Pending</span>',
                'approved': '<span class="status-badge bg-green-50 text-green-700 border border-green-200"><span class="w-2 h-2 bg-green-500 rounded-full"></span>Approved</span>',
                'rejected': '<span class="status-badge bg-red-50 text-red-700 border border-red-200"><span class="w-2 h-2 bg-red-500 rounded-full"></span>Rejected</span>',
                'cancelled': '<span class="status-badge bg-gray-50 text-gray-700 border border-gray-200"><span class="w-2 h-2 bg-gray-500 rounded-full"></span>Cancelled</span>'
            };
            
            let paymentAmount = 0;
            if (appData.payment_frequency === 'daily') {
                paymentAmount = totalAmount / appData.term_days;
            } else {
                paymentAmount = totalAmount / appData.term_months;
            }
            
            const detailsHTML = `
                <div class="space-y-6">
                    
                    <!-- Header -->
                    <div class="text-center pb-6 border-b border-gray-200">
                        ${statusConfig[appData.application_status]}
                        <h3 class="text-2xl font-bold text-gray-900 mt-4 mb-2">${appData.first_name} ${appData.last_name}</h3>
                        <p class="text-gray-500">Application #${appData.application_id}</p>
                        <p class="text-sm text-gray-400">${new Date(appData.application_date).toLocaleDateString('en-US', {year: 'numeric', month: 'long', day: 'numeric'})}</p>
                    </div>
                    
                    <!-- Loan Summary -->
                    <div class="bg-gradient-to-br from-blue-500 to-blue-600 rounded-xl p-6 text-white">
                        <p class="text-sm opacity-90 mb-2">Total Loan Amount</p>
                        <p class="text-4xl font-bold mb-4">₱${totalAmount.toLocaleString('en-PH', {minimumFractionDigits: 2})}</p>
                        <div class="grid grid-cols-2 gap-4 pt-4 border-t border-white border-opacity-20">
                            <div>
                                <p class="text-xs opacity-75">Principal</p>
                                <p class="text-lg font-semibold">₱${parseFloat(appData.loan_amount).toLocaleString('en-PH', {minimumFractionDigits: 2})}</p>
                            </div>
                            <div>
                                <p class="text-xs opacity-75">Interest (${appData.interest_rate}%)</p>
                                <p class="text-lg font-semibold">₱${totalInterest.toLocaleString('en-PH', {minimumFractionDigits: 2})}</p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Payment Details -->
                    <div class="bg-gray-50 rounded-xl p-6 border border-gray-200">
                        <h4 class="font-bold text-gray-900 mb-4">Payment Schedule</h4>
                        <div class="space-y-3">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Frequency</span>
                                <span class="font-semibold text-gray-900 capitalize">${appData.payment_frequency}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Payment Amount</span>
                                <span class="font-bold text-emerald-600">₱${paymentAmount.toLocaleString('en-PH', {minimumFractionDigits: 2})}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Number of Payments</span>
                                <span class="font-semibold text-gray-900">${appData.payment_frequency === 'daily' ? appData.term_days : appData.term_months} payments</span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Client Info -->
                    <div class="bg-gray-50 rounded-xl p-6 border border-gray-200">
                        <h4 class="font-bold text-gray-900 mb-4">Client Information</h4>
                        <div class="space-y-3">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Contact Number</span>
                                <span class="font-medium text-gray-900">${appData.contact_number}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Credit Score</span>
                                <span class="font-bold text-purple-600">${appData.credit_score}</span>
                            </div>
                        </div>
                    </div>
                    
                    ${appData.loan_purpose ? `
                    <div class="bg-gray-50 rounded-xl p-6 border border-gray-200">
                        <h4 class="font-bold text-gray-900 mb-3">Loan Purpose</h4>
                        <p class="text-gray-700">${appData.loan_purpose}</p>
                    </div>
                    ` : ''}
                    
                    ${appData.collateral_description ? `
                    <div class="bg-gray-50 rounded-xl p-6 border border-gray-200">
                        <h4 class="font-bold text-gray-900 mb-3">Collateral</h4>
                        <p class="text-gray-700 mb-2">${appData.collateral_description}</p>
                        ${appData.collateral_value ? `
                        <div class="flex justify-between pt-3 border-t border-gray-200">
                            <span class="text-gray-600">Estimated Value</span>
                            <span class="font-bold text-gray-900">₱${parseFloat(appData.collateral_value).toLocaleString('en-PH', {minimumFractionDigits: 2})}</span>
                        </div>
                        ` : ''}
                    </div>
                    ` : ''}
                    
                    ${appData.admin_notes ? `
                    <div class="bg-blue-50 rounded-xl p-6 border border-blue-200">
                        <h4 class="font-bold text-blue-900 mb-3">Admin Notes</h4>
                        <p class="text-blue-700">${appData.admin_notes}</p>
                    </div>
                    ` : ''}
                    
                    ${appData.rejection_reason ? `
                    <div class="bg-red-50 rounded-xl p-6 border border-red-200">
                        <h4 class="font-bold text-red-900 mb-3">Rejection Reason</h4>
                        <p class="text-red-700">${appData.rejection_reason}</p>
                    </div>
                    ` : ''}
                    
                    <!-- Actions -->
                    ${appData.application_status === 'pending' ? `
                    <div class="flex gap-3">
                        <a href="application_approve.php?id=${appData.application_id}" class="flex-1 px-6 py-3 bg-green-600 text-white rounded-xl hover:bg-green-700 transition-colors text-center font-semibold">
                            Approve
                        </a>
                        <a href="application_reject.php?id=${appData.application_id}" class="flex-1 px-6 py-3 bg-red-600 text-white rounded-xl hover:bg-red-700 transition-colors text-center font-semibold">
                            Reject
                        </a>
                    </div>
                    ` : ''}
                    
                    <div class="flex gap-3">
                        <a href="client_edit.php?id=${appData.client_id}" class="flex-1 px-6 py-3 bg-gray-100 text-gray-700 rounded-xl hover:bg-gray-200 transition-colors text-center font-medium">
                            View Client
                        </a>
                        <a href="application_edit.php?id=${appData.application_id}" class="flex-1 px-6 py-3 bg-blue-600 text-white rounded-xl hover:bg-blue-700 transition-colors text-center font-medium">
                            Edit
                        </a>
                    </div>
                </div>
            `;
            
            document.getElementById('detailsContent').innerHTML = detailsHTML;
            document.getElementById('detailsPanel').classList.add('open');
            document.getElementById('overlay').classList.add('active');
            
            // Update selected row
            document.querySelectorAll('.app-row').forEach(row => row.classList.remove('selected'));
            event.currentTarget.classList.add('selected');
        }
        
        function closeDetails() {
            document.getElementById('detailsPanel').classList.remove('open');
            document.getElementById('overlay').classList.remove('active');
            document.querySelectorAll('.app-row').forEach(row => row.classList.remove('selected'));
        }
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