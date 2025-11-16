<?php
/**
 * Loan Applications Management
 * Loan Management System - Rosario, Batangas
 * Design: Clean modern interface with sidebar and analytics
 */

require_once '../config/database.php';
require_once '../config/auth.php';

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();

// Check if disbursement_status column exists
$column_check = $db->query("
    SELECT column_name 
    FROM information_schema.columns 
    WHERE table_name = 'loan_applications' 
    AND column_name = 'disbursement_status'
")->fetch();

$has_disbursement_column = (bool)$column_check;

// Get all loan applications
$query = "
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
    ORDER BY la.application_date DESC
";

$stmt = $db->query($query);
$applications = $stmt->fetchAll();

// Get statistics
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Applications - RCC Lending</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        
        * {
            font-family: 'Inter', sans-serif;
        }
        
        body {
            background: #f8f9fa;
        }
        
        .sidebar {
            position: fixed;
            left: 0;
            top: 64px;
            bottom: 0;
            width: 240px;
            background: white;
            border-right: 1px solid #e5e7eb;
            padding: 24px 16px;
            overflow-y: auto;
        }
        
        .main-content {
            margin-left: 240px;
            padding: 24px;
        }
        
        .filter-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 16px;
            border-radius: 8px;
            cursor: pointer;
            margin-bottom: 4px;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s;
        }
        
        .filter-item:hover {
            background: #f3f4f6;
        }
        
        .filter-item.active {
            background: #3b82f6;
            color: white;
        }
        
        .filter-item .count {
            background: white;
            color: #3b82f6;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .filter-item.active .count {
            background: rgba(255, 255, 255, 0.2);
            color: white;
        }
        
        .filter-item .dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            margin-right: 8px;
        }
        
        .card {
            background: white;
            border-radius: 12px;
            padding: 24px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            border: 1px solid #e5e7eb;
        }
        
        .table-row {
            border-bottom: 1px solid #f3f4f6;
            padding: 16px 0;
            transition: background 0.2s;
        }
        
        .table-row:hover {
            background: #fafafa;
        }
        
        .badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .badge-pending {
            background: #fef3c7;
            color: #92400e;
        }
        
        .badge-approved {
            background: #d1fae5;
            color: #065f46;
        }
        
        .badge-rejected {
            background: #fee2e2;
            color: #991b1b;
        }
        
        .badge-cancelled {
            background: #f3f4f6;
            color: #6b7280;
        }
        
        .details-panel {
            position: fixed;
            top: 0;
            right: -600px;
            width: 600px;
            height: 100vh;
            background: white;
            box-shadow: -4px 0 20px rgba(0, 0, 0, 0.1);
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
        
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            backdrop-filter: blur(4px);
        }
        
        .modal.active {
            display: flex;
        }
        
        .modal-content {
            background: white;
            border-radius: 16px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }
        
        .spinner {
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 0.8s linear infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    
    <!-- Navigation -->
    <nav class="bg-[#1e293b] text-white fixed top-0 left-0 right-0 z-50">
        <div class="px-6 py-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-8">
                    <h1 class="text-lg font-bold">RCC</h1>
                    <div class="flex gap-6 text-sm">
                        <a href="dashboard.php" class="text-gray-400 hover:text-white transition-colors">Dashboard</a>
                        <a href="loans.php" class="text-gray-400 hover:text-white transition-colors">Loans</a>
                        <a href="clients.php" class="text-gray-400 hover:text-white transition-colors">Clients</a>
                        <a href="applications.php" class="text-white border-b-2 border-white pb-1">Applications</a>
                        <a href="payments.php" class="text-gray-400 hover:text-white transition-colors">Payments</a>
                    </div>
                </div>
                <div class="relative">
                    <button id="profileBtn" class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center focus:outline-none">
                        <span class="text-sm font-bold">
                            <?php echo strtoupper(substr($admin_name, 0, 1)); ?>
                        </span>
                    </button>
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

    <!-- Sidebar -->
    <div class="sidebar" style="margin-top: 64px;">
        <a href="application_new.php" class="w-full bg-blue-600 text-white px-4 py-2.5 rounded-lg font-semibold text-sm hover:bg-blue-700 transition-colors flex items-center justify-center gap-2 mb-6">
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 3a1 1 0 011 1v5h5a1 1 0 110 2h-5v5a1 1 0 11-2 0v-5H4a1 1 0 110-2h5V4a1 1 0 011-1z" clip-rule="evenodd"/>
            </svg>
            Create Application
        </a>
        
        <div class="mb-6">
            <div class="filter-item active" data-filter="all">
                <span>All</span>
                <span class="count"><?php echo $total_count; ?></span>
            </div>
            
            <div class="filter-item" data-filter="pending">
                <span class="flex items-center">
                    <span class="dot bg-yellow-500"></span>
                    Pending
                </span>
                <span class="count"><?php echo $pending_count; ?></span>
            </div>
            
            <div class="filter-item" data-filter="approved">
                <span class="flex items-center">
                    <span class="dot bg-green-500"></span>
                    Approved
                </span>
                <span class="count"><?php echo $approved_count; ?></span>
            </div>
            
            <div class="filter-item" data-filter="rejected">
                <span class="flex items-center">
                    <span class="dot bg-red-500"></span>
                    Rejected
                </span>
                <span class="count"><?php echo $rejected_count; ?></span>
            </div>
            
            <div class="filter-item" data-filter="cancelled">
                <span class="flex items-center">
                    <span class="dot bg-gray-500"></span>
                    Cancelled
                </span>
                <span class="count"><?php echo $cancelled_count; ?></span>
            </div>
        </div>
        
        <div>
            <h3 class="text-xs font-semibold text-gray-500 uppercase mb-3">UPDATE DATE</h3>
            <div class="filter-item" data-date="today">
                <span>Today</span>
            </div>
            <div class="filter-item" data-date="yesterday">
                <span>Yesterday</span>
            </div>
            <div class="filter-item" data-date="week">
                <span>This week</span>
            </div>
            <div class="filter-item" data-date="all">
                <span>All time</span>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content" style="margin-top: 64px;">
        <div class="flex items-center justify-between mb-6">
            <h1 class="text-2xl font-bold text-gray-900">All applications today</h1>
            <div class="relative">
                <input 
                    type="text" 
                    id="searchInput"
                    placeholder="Search by name, ID, amount..." 
                    class="pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent w-80 text-sm"
                >
                <svg class="w-4 h-4 text-gray-400 absolute left-3 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <!-- Pie Chart -->
            <div class="card">
                <h3 class="text-base font-bold text-gray-900 mb-4">Application Status</h3>
                <div class="flex items-center justify-center" style="height: 300px;">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
            
            <!-- Line Chart -->
            <div class="card">
                <h3 class="text-base font-bold text-gray-900 mb-4">Applications Trend (6 Months)</h3>
                <div style="height: 300px;">
                    <canvas id="trendChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Applications Table -->
        <div class="card">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead>
                        <tr class="text-left text-xs font-semibold text-gray-500 uppercase border-b">
                            <th class="pb-3">LOAN</th>
                            <th class="pb-3">CLIENT</th>
                            <th class="pb-3">AMOUNT</th>
                            <th class="pb-3">TERMS</th>
                            <th class="pb-3">STATUS</th>
                            <th class="pb-3">CREATED</th>
                            <th class="pb-3">UPDATED</th>
                        </tr>
                    </thead>
                    <tbody id="applicationsTable">
                        <?php if (count($applications) > 0): ?>
                            <?php foreach ($applications as $app): 
                                $fullName = $app['first_name'] . ' ' . $app['last_name'];
                                $statusClass = '';
                                $statusText = '';
                                switch($app['application_status']) {
                                    case 'pending':
                                        $statusClass = 'badge-pending';
                                        $statusText = 'Pending';
                                        break;
                                    case 'approved':
                                        $statusClass = 'badge-approved';
                                        $statusText = 'Approved';
                                        break;
                                    case 'rejected':
                                        $statusClass = 'badge-rejected';
                                        $statusText = 'Rejected';
                                        break;
                                    default:
                                        $statusClass = 'badge-cancelled';
                                        $statusText = 'Cancelled';
                                }
                            ?>
                            <tr class="table-row cursor-pointer" 
                                data-status="<?php echo $app['application_status']; ?>"
                                data-disbursement="<?php echo $app['disbursement_status'] ?? 'pending'; ?>"
                                data-app-id="<?php echo $app['application_id']; ?>"
                                data-client-name="<?php echo strtolower($fullName); ?>"
                                onclick='showDetails(<?php echo json_encode($app); ?>)'>
                                <td class="py-4">
                                    <div class="font-semibold text-gray-900">#<?php echo $app['application_id']; ?></div>
                                </td>
                                <td class="py-4">
                                    <div class="font-medium text-gray-900"><?php echo htmlspecialchars($fullName); ?></div>
                                </td>
                                <td class="py-4">
                                    <div class="font-bold text-gray-900">₱<?php echo number_format($app['loan_amount'], 0); ?></div>
                                    <div class="text-xs text-gray-500"><?php echo $app['interest_rate']; ?>% interest</div>
                                </td>
                                <td class="py-4">
                                    <div class="font-medium text-gray-900">
                                        <?php 
                                        if ($app['payment_frequency'] == 'daily') {
                                            echo $app['term_days'] . ' days';
                                        } else {
                                            echo $app['term_months'] . ' months';
                                        }
                                        ?>
                                    </div>
                                    <div class="text-xs text-gray-500 capitalize"><?php echo $app['payment_frequency']; ?></div>
                                </td>
                                <td class="py-4">
                                    <div class="flex flex-col gap-2">
                                        <span class="badge <?php echo $statusClass; ?>"><?php echo $statusText; ?></span>
                                        <?php if ($has_disbursement_column && $app['application_status'] === 'approved'): ?>
                                            <?php
                                            $disbStatus = $app['disbursement_status'] ?? 'pending';
                                            $disbClass = '';
                                            $disbText = '';
                                            switch($disbStatus) {
                                                case 'ready':
                                                    $disbClass = 'badge-approved';
                                                    $disbText = '● Ready';
                                                    break;
                                                case 'disbursed':
                                                    $disbClass = 'badge-approved';
                                                    $disbText = '✓ Disbursed';
                                                    break;
                                                default:
                                                    $disbClass = 'badge-pending';
                                                    $disbText = '○ Pending';
                                            }
                                            ?>
                                            <span class="badge <?php echo $disbClass; ?>"><?php echo $disbText; ?></span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="py-4">
                                    <div class="text-sm text-gray-900"><?php echo date('m.d.Y', strtotime($app['application_date'])); ?></div>
                                </td>
                                <td class="py-4">
                                    <div class="text-sm text-gray-500">Just now</div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-12">
                                    <div class="text-gray-500">No applications found</div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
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

    <!-- Disbursement Modal -->
    <div id="disbursementModal" class="modal">
        <div class="modal-content">
            <div class="border-b border-gray-200 p-6">
                <h3 class="text-lg font-semibold text-gray-900">Confirm Disbursement</h3>
                <p class="text-sm text-gray-500 mt-1">Review and confirm the disbursement details</p>
            </div>
            <div class="p-6">
                <div id="modalDetails" class="bg-gray-50 rounded-lg p-4 mb-6 border border-gray-200">
                    <!-- Disbursement details will be loaded here -->
                </div>
                <div class="flex gap-3">
                    <button onclick="closeModal()" class="flex-1 px-4 py-2.5 border border-gray-300 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-50 transition-colors">
                        Cancel
                    </button>
                    <button id="confirmDisbursement" class="flex-1 px-4 py-2.5 bg-blue-600 text-white text-sm font-semibold rounded-lg hover:bg-blue-700 transition-colors flex items-center justify-center gap-2">
                        <span>Confirm Disbursement</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Profile dropdown
        document.getElementById('profileBtn').addEventListener('click', function(e) {
            e.stopPropagation();
            document.getElementById('profileMenu').classList.toggle('hidden');
        });

        document.addEventListener('click', function(e) {
            const menu = document.getElementById('profileMenu');
            const btn = document.getElementById('profileBtn');
            if (!menu.contains(e.target) && !btn.contains(e.target)) {
                menu.classList.add('hidden');
            }
        });

        // Sidebar filters
        document.querySelectorAll('.filter-item[data-filter]').forEach(item => {
            item.addEventListener('click', function() {
                document.querySelectorAll('.filter-item[data-filter]').forEach(i => i.classList.remove('active'));
                this.classList.add('active');
                filterApplications(this.dataset.filter);
            });
        });

        function filterApplications(status) {
            const rows = document.querySelectorAll('.table-row');
            rows.forEach(row => {
                if (status === 'all' || row.dataset.status === status) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        // Search functionality
        document.getElementById('searchInput').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = document.querySelectorAll('.table-row');
            
            rows.forEach(row => {
                const clientName = row.dataset.clientName;
                const appId = row.dataset.appId;
                
                if (clientName.includes(searchTerm) || appId.includes(searchTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });

        // Charts
        const statusCtx = document.getElementById('statusChart').getContext('2d');
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: ['Pending', 'Approved', 'Rejected', 'Cancelled'],
                datasets: [{
                    data: [<?php echo $pending_count; ?>, <?php echo $approved_count; ?>, <?php echo $rejected_count; ?>, <?php echo $cancelled_count; ?>],
                    backgroundColor: ['#eab308', '#10b981', '#ef4444', '#6b7280'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            usePointStyle: true,
                            padding: 20
                        }
                    }
                },
                cutout: '60%'
            }
        });

        const trendCtx = document.getElementById('trendChart').getContext('2d');
        new Chart(trendCtx, {
            type: 'line',
            data: {
                labels: ['Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov'],
                datasets: [{
                    label: 'Applications',
                    data: [0, 0, 0, 0, 0, <?php echo $total_count; ?>],
                    borderColor: '#3b82f6',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });

        function showDetails(appData) {
            const totalInterest = (parseFloat(appData.loan_amount) * parseFloat(appData.interest_rate)) / 100;
            const disbursementAmount = parseFloat(appData.loan_amount) - totalInterest;
            
            const statusClass = appData.application_status === 'pending' ? 'badge-pending' : 
                               appData.application_status === 'approved' ? 'badge-approved' :
                               appData.application_status === 'rejected' ? 'badge-rejected' : 'badge-cancelled';
            const statusText = appData.application_status.charAt(0).toUpperCase() + appData.application_status.slice(1);
            
            // Disbursement status display
            let disbursementHTML = '';
            if (appData.application_status === 'approved') {
                const disbStatus = appData.disbursement_status || 'pending';
                const disbClass = disbStatus === 'ready' ? 'badge-approved' : 
                                 disbStatus === 'disbursed' ? 'badge-approved' : 'badge-pending';
                const disbText = disbStatus === 'ready' ? '● Ready' : 
                                disbStatus === 'disbursed' ? '✓ Disbursed' : '○ Pending';
                disbursementHTML = `<span class="badge ${disbClass}">${disbText}</span>`;
            }
            
            let paymentAmount = 0;
            if (appData.payment_frequency === 'daily') {
                paymentAmount = parseFloat(appData.loan_amount) / appData.term_days;
            } else {
                paymentAmount = parseFloat(appData.loan_amount) / appData.term_months;
            }
            
            const detailsHTML = `
                <div class="space-y-6">
                    <div class="text-center pb-6 border-b">
                        <div class="flex items-center justify-center gap-2 mb-3">
                            <span class="badge ${statusClass}">${statusText}</span>
                            ${disbursementHTML}
                        </div>
                        <h3 class="text-2xl font-bold text-gray-900 mb-2">${appData.first_name} ${appData.last_name}</h3>
                        <p class="text-gray-500">Application #${appData.application_id}</p>
                        <p class="text-sm text-gray-400 mt-1">${new Date(appData.application_date).toLocaleDateString('en-US', {year: 'numeric', month: 'long', day: 'numeric'})}</p>
                    </div>
                    
                    <div class="bg-blue-50 rounded-lg p-6 border border-blue-100">
                        <p class="text-sm text-gray-600 mb-2">Total Loan Amount</p>
                        <p class="text-3xl font-bold text-gray-900 mb-4">₱${parseFloat(appData.loan_amount).toLocaleString('en-PH', {minimumFractionDigits: 2})}</p>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <p class="text-xs text-gray-500">Principal</p>
                                <p class="text-lg font-semibold">₱${parseFloat(appData.loan_amount).toLocaleString('en-PH', {minimumFractionDigits: 2})}</p>
                            </div>
                            <div>
                                <p class="text-xs text-gray-500">Interest (${appData.interest_rate}%)</p>
                                <p class="text-lg font-semibold">₱${totalInterest.toLocaleString('en-PH', {minimumFractionDigits: 2})}</p>
                            </div>
                        </div>
                        ${appData.application_status === 'approved' ? `
                        <div class="mt-4 pt-4 border-t border-blue-200">
                            <p class="text-xs text-gray-500">Amount to Disburse</p>
                            <p class="text-xl font-bold text-green-600">₱${disbursementAmount.toLocaleString('en-PH', {minimumFractionDigits: 2})}</p>
                        </div>
                        ` : ''}
                    </div>
                    
                    <div class="bg-gray-50 rounded-lg p-5 border border-gray-200">
                        <h4 class="font-bold text-gray-900 mb-4">Payment Schedule</h4>
                        <div class="space-y-3">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Frequency</span>
                                <span class="font-semibold capitalize">${appData.payment_frequency}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Payment Amount</span>
                                <span class="font-bold text-green-600">₱${paymentAmount.toLocaleString('en-PH', {minimumFractionDigits: 2})}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Number of Payments</span>
                                <span class="font-semibold">${appData.payment_frequency === 'daily' ? appData.term_days : appData.term_months} payments</span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-gray-50 rounded-lg p-5 border border-gray-200">
                        <h4 class="font-bold text-gray-900 mb-4">Client Information</h4>
                        <div class="space-y-3">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Contact Number</span>
                                <span class="font-medium">${appData.contact_number}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Credit Score</span>
                                <span class="font-bold text-purple-600">${appData.credit_score}</span>
                            </div>
                        </div>
                    </div>
                    
                    ${appData.loan_purpose ? `
                    <div class="bg-gray-50 rounded-lg p-5 border border-gray-200">
                        <h4 class="font-bold text-gray-900 mb-3">Loan Purpose</h4>
                        <p class="text-gray-700">${appData.loan_purpose}</p>
                    </div>
                    ` : ''}
                    
                    ${appData.collateral_description ? `
                    <div class="bg-gray-50 rounded-lg p-5 border border-gray-200">
                        <h4 class="font-bold text-gray-900 mb-3">Collateral</h4>
                        <p class="text-gray-700 mb-3">${appData.collateral_description}</p>
                        ${appData.collateral_value ? `
                        <div class="flex justify-between pt-3 border-t border-gray-200">
                            <span class="text-gray-600">Estimated Value</span>
                            <span class="font-bold">₱${parseFloat(appData.collateral_value).toLocaleString('en-PH', {minimumFractionDigits: 2})}</span>
                        </div>
                        ` : ''}
                    </div>
                    ` : ''}
                    
                    ${appData.admin_notes ? `
                    <div class="bg-blue-50 rounded-lg p-5 border border-blue-200">
                        <h4 class="font-bold text-blue-900 mb-3">Admin Notes</h4>
                        <p class="text-blue-700">${appData.admin_notes}</p>
                    </div>
                    ` : ''}
                    
                    ${appData.rejection_reason ? `
                    <div class="bg-red-50 rounded-lg p-5 border border-red-200">
                        <h4 class="font-bold text-red-900 mb-3">Rejection Reason</h4>
                        <p class="text-red-700">${appData.rejection_reason}</p>
                    </div>
                    ` : ''}
                    
                    <div class="space-y-3 pt-4">
                        ${appData.application_status === 'pending' ? `
                        <div class="grid grid-cols-2 gap-3">
                            <a href="application_approve.php?id=${appData.application_id}" 
                               class="px-4 py-2.5 bg-green-600 text-white rounded-lg hover:bg-green-700 text-center font-semibold">
                                Approve
                            </a>
                            <a href="application_reject.php?id=${appData.application_id}" 
                               class="px-4 py-2.5 bg-red-600 text-white rounded-lg hover:bg-red-700 text-center font-semibold">
                                Reject
                            </a>
                        </div>
                        ` : ''}
                        
                        ${appData.application_status === 'approved' && appData.disbursement_status === 'ready' ? `
                        <button onclick="showDisbursementModal(${appData.application_id}, ${parseFloat(appData.loan_amount)}, ${parseFloat(appData.interest_rate)})" 
                                class="w-full px-4 py-2.5 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-semibold">
                            Process Disbursement
                        </button>
                        ` : ''}
                        
                        ${appData.application_status === 'approved' && (!appData.disbursement_status || appData.disbursement_status === 'pending') ? `
                        <div class="bg-amber-50 border border-amber-200 rounded-lg p-4">
                            <p class="text-amber-700 text-sm text-center">
                                This application is approved but not yet ready for disbursement.
                            </p>
                        </div>
                        ` : ''}
                        
                        <div class="grid grid-cols-2 gap-3">
                            <a href="client_edit.php?id=${appData.client_id}" 
                               class="px-4 py-2.5 bg-gray-100 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-200 text-center font-medium">
                                View Client
                            </a>
                            <a href="application_edit.php?id=${appData.application_id}" 
                               class="px-4 py-2.5 bg-gray-900 text-white rounded-lg hover:bg-gray-800 text-center font-medium">
                                Edit
                            </a>
                        </div>
                    </div>
                </div>
            `;
            
            document.getElementById('detailsContent').innerHTML = detailsHTML;
            document.getElementById('detailsPanel').classList.add('open');
            document.getElementById('overlay').classList.add('active');
        }
        
        function closeDetails() {
            document.getElementById('detailsPanel').classList.remove('open');
            document.getElementById('overlay').classList.remove('active');
        }

        function showDisbursementModal(appId, principal, interestRate) {
            const interestAmount = (principal * interestRate) / 100;
            const disbursementAmount = principal - interestAmount;
            
            document.getElementById('modalDetails').innerHTML = `
                <div class="space-y-3">
                    <div class="flex justify-between">
                        <span class="text-gray-600">Principal:</span>
                        <span class="font-semibold">₱${principal.toLocaleString('en-PH', {minimumFractionDigits: 2})}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-gray-600">Interest Deducted:</span>
                        <span class="font-semibold text-red-600">- ₱${interestAmount.toLocaleString('en-PH', {minimumFractionDigits: 2})}</span>
                    </div>
                    <div class="flex justify-between pt-3 border-t">
                        <span class="font-semibold">Amount to Disburse:</span>
                        <span class="font-bold text-green-600">₱${disbursementAmount.toLocaleString('en-PH', {minimumFractionDigits: 2})}</span>
                    </div>
                </div>
            `;
            
            document.getElementById('disbursementModal').classList.add('active');
            
            document.getElementById('confirmDisbursement').onclick = function() {
                processDisbursement(appId);
            };
        }

        function closeModal() {
            document.getElementById('disbursementModal').classList.remove('active');
        }

function processDisbursement(appId) {
    const button = document.getElementById('confirmDisbursement');
    const originalContent = button.innerHTML;
    
    button.disabled = true;
    button.innerHTML = '<div class="spinner"></div><span>Processing...</span>';
    button.style.opacity = '0.8';

    fetch('disbursement_process.php', {
        method: 'POST',
        headers: { 
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: `id=${appId}`
    })
    .then(response => response.text())
    .then(data => {
        console.log('Response:', data); // Debug log
        
        // More flexible success check
        if (data.trim().includes('success') || data.includes('Loan disbursed successfully')) {
            // Success state
            button.innerHTML = `
                <svg class="w-5 h-5 inline" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                </svg>
                <span>Success!</span>
            `;
            button.style.backgroundColor = '#10b981';
            button.style.opacity = '1';
            
            // Extract the success message for notification
            let successMessage = 'Disbursement processed successfully!';
            if (data.includes('success:')) {
                successMessage = data.split('success:')[1]?.trim() || successMessage;
            } else if (data.includes('Loan disbursed successfully')) {
                successMessage = data.split('Loan disbursed successfully')[1]?.trim();
                successMessage = 'Loan disbursed successfully' + (successMessage ? successMessage : '!');
            }
            
            setTimeout(() => {
                closeModal();
                showNotification(successMessage, 'success');
                setTimeout(() => window.location.reload(), 1500);
            }, 800);
        } else {
            throw new Error(data);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        
        // Extract error message
        let errorMessage = 'Error processing disbursement. Please try again.';
        if (error.message) {
            if (error.message.startsWith('error:')) {
                errorMessage = error.message.split(':')[1]?.trim() || errorMessage;
            } else if (error.message.includes('error:')) {
                errorMessage = error.message.split('error:')[1]?.trim() || errorMessage;
            } else {
                // Use the raw error message if it doesn't contain 'error:'
                errorMessage = error.message;
            }
        }
        
        // Error state
        button.innerHTML = `
            <svg class="w-5 h-5 inline" fill="currentColor" viewBox="0 0 20 20">
                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
            </svg>
            <span>Failed</span>
        `;
        button.style.backgroundColor = '#ef4444';
        button.style.opacity = '1';
        
        showNotification(errorMessage, 'error');
        
        // Reset button after 2 seconds
        setTimeout(() => {
            button.innerHTML = originalContent;
            button.disabled = false;
            button.style.backgroundColor = '#3b82f6';
            button.style.opacity = '1';
        }, 2000);
    });
}

        function showNotification(message, type) {
            const notification = document.createElement('div');
            notification.style.cssText = `
                position: fixed;
                top: 24px;
                right: 24px;
                padding: 16px 24px;
                border-radius: 12px;
                background: ${type === 'success' ? '#10b981' : '#ef4444'};
                color: white;
                font-weight: 500;
                box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2);
                z-index: 3000;
                display: flex;
                align-items: center;
                gap: 12px;
                animation: slideIn 0.3s ease;
            `;
            
            const icon = type === 'success' 
                ? '<svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>'
                : '<svg class="w-6 h-6" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/></svg>';
            
            notification.innerHTML = `${icon}<span>${message}</span>`;
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.style.animation = 'slideOut 0.3s ease';
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        document.getElementById('disbursementModal').addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });
        
        // Add animation styles
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideIn {
                from {
                    opacity: 0;
                    transform: translateX(100px);
                }
                to {
                    opacity: 1;
                    transform: translateX(0);
                }
            }
            @keyframes slideOut {
                to {
                    opacity: 0;
                    transform: translateX(100px);
                }
            }
        `;
        document.head.appendChild(style);
    </script>
    <!-- PDF Preview Modal -->
    <div id="pdfPreviewModal" class="modal">
        <div style="background: white; border-radius: 16px; width: 90%; max-width: 900px; max-height: 90vh; display: flex; flex-direction: column; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);">
            <!-- Header -->
            <div style="background: linear-gradient(135deg, #1e40af 0%, #1e3a8a 100%); color: white; padding: 20px 24px; border-radius: 16px 16px 0 0; display: flex; align-items: center; justify-content: space-between;">
                <div style="display: flex; align-items: center; gap: 16px;">
                    <div style="width: 48px; height: 48px; background: rgba(255,255,255,0.2); border-radius: 12px; display: flex; align-items: center; justify-center;">
                        <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                    </div>
                    <div>
                        <h2 style="font-size: 20px; font-weight: bold; margin: 0;">Loan Agreement Document</h2>
                        <p id="pdfClientName" style="opacity: 0.9; font-size: 14px; margin: 4px 0 0 0;">Ready for review</p>
                    </div>
                </div>
                <button onclick="closePDFPreview()" style="background: rgba(255,255,255,0.2); border: none; color: white; padding: 8px; border-radius: 8px; cursor: pointer; transition: all 0.2s;">
                    <svg style="width: 24px; height: 24px;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            
            <!-- Action Bar -->
            <div style="background: #f8f9fa; border-bottom: 1px solid #e5e7eb; padding: 16px 24px; display: flex; align-items: center; justify-content: space-between;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <span id="agreementNumber" style="background: #dbeafe; color: #1e40af; padding: 6px 12px; border-radius: 8px; font-weight: 600; font-size: 13px;"></span>
                    <span style="color: #6b7280;">•</span>
                    <span id="disbursementInfo" style="color: #374151; font-weight: 500; font-size: 14px;"></span>
                </div>
                <div style="display: flex; gap: 12px;">
                    <button onclick="printPDF()" style="background: #374151; color: white; padding: 10px 20px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; font-size: 14px; transition: all 0.2s;">
                        <svg style="width: 18px; height: 18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                        </svg>
                        Print
                    </button>
                    <button onclick="downloadPDF()" style="background: #10b981; color: white; padding: 10px 20px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 8px; font-size: 14px; transition: all 0.2s;">
                        <svg style="width: 18px; height: 18px;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        Download
                    </button>
                </div>
            </div>
            
            <!-- PDF Viewer -->
            <div style="flex: 1; padding: 16px; background: #f3f4f6; overflow: hidden;">
                <iframe id="pdfViewer" style="width: 100%; height: 100%; background: white; border: none; border-radius: 8px; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);"></iframe>
            </div>
            
            <!-- Footer -->
            <div style="background: #f8f9fa; border-top: 1px solid #e5e7eb; padding: 16px 24px; border-radius: 0 0 16px 16px; display: flex; align-items: center; justify-content: space-between;">
                <p style="font-size: 13px; color: #6b7280; margin: 0;">✓ Document generated and stored in cloud storage</p>
                <button onclick="closePDFPreview()" style="background: #3b82f6; color: white; padding: 10px 24px; border: none; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 14px; transition: all 0.2s;">
                    Done
                </button>
            </div>
        </div>
    </div>

    <script>
        let currentPDFUrl = null;
        let currentAgreementData = null;

        function showPDFPreview(result) {
            currentPDFUrl = result.pdf_url;
            currentAgreementData = result;
            
            // Set modal content
            document.getElementById('pdfClientName').textContent = `Loan Agreement for ${result.client_name}`;
            document.getElementById('agreementNumber').textContent = result.agreement_number;
            document.getElementById('disbursementInfo').textContent = `₱${result.disbursement_amount} disbursed`;
            
            // Load PDF in iframe
            document.getElementById('pdfViewer').src = result.pdf_url;
            
            // Show modal
            document.getElementById('pdfPreviewModal').classList.add('active');
        }

        function closePDFPreview() {
            document.getElementById('pdfPreviewModal').classList.remove('active');
            
            // Refresh page after closing
            setTimeout(() => {
                window.location.reload();
            }, 300);
        }

        function printPDF() {
            if (currentPDFUrl) {
                // Create a new window to print the PDF
                const printWindow = window.open(currentPDFUrl, '_blank');
                
                if (printWindow) {
                    printWindow.addEventListener('load', function() {
                        printWindow.print();
                    });
                } else {
                    // Fallback: try iframe print
                    const iframe = document.getElementById('pdfViewer');
                    try {
                        iframe.contentWindow.focus();
                        iframe.contentWindow.print();
                    } catch (e) {
                        // If that fails, open in new tab
                        window.open(currentPDFUrl, '_blank');
                        showNotification('Please use your browser\'s print function (Ctrl+P)', 'info');
                    }
                }
            }
        }

        function downloadPDF() {
            if (currentPDFUrl && currentAgreementData) {
                const link = document.createElement('a');
                link.href = currentPDFUrl;
                link.download = `${currentAgreementData.agreement_number}.pdf`;
                link.target = '_blank';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            }
        }

        // Update processDisbursement function to show PDF preview
        function processDisbursement(appId) {
            const button = document.getElementById('confirmDisbursement');
            const originalContent = button.innerHTML;
            
            button.disabled = true;
            button.innerHTML = '<div class="spinner"></div><span>Processing...</span>';
            button.style.opacity = '0.8';

            fetch('disbursement_process.php', {
                method: 'POST',
                headers: { 
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `id=${appId}`
            })
            .then(response => response.json())
            .then(result => {
                console.log('Response:', result);
                
                if (result.status === 'success') {
                    // Success state
                    button.innerHTML = `
                        <svg class="w-5 h-5 inline" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                        </svg>
                        <span>Success!</span>
                    `;
                    button.style.backgroundColor = '#10b981';
                    button.style.opacity = '1';
                    
                    setTimeout(() => {
                        closeModal();
                        closeDetails();
                        showNotification(result.message, 'success');
                        
                        // Show PDF preview modal
                        setTimeout(() => {
                            showPDFPreview(result);
                        }, 500);
                    }, 800);
                } else {
                    throw new Error(result.message || 'Disbursement failed');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                
                // Error state
                button.innerHTML = `
                    <svg class="w-5 h-5 inline" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                    </svg>
                    <span>Failed</span>
                `;
                button.style.backgroundColor = '#ef4444';
                button.style.opacity = '1';
                
                showNotification(error.message, 'error');
                
                // Reset button after 2 seconds
                setTimeout(() => {
                    button.innerHTML = originalContent;
                    button.disabled = false;
                    button.style.backgroundColor = '#3b82f6';
                    button.style.opacity = '1';
                }, 2000);
            });
        }

        // Close PDF preview when clicking outside
        document.getElementById('pdfPreviewModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closePDFPreview();
            }
        });
    </script>
</body>
</html>
</body>
</html>