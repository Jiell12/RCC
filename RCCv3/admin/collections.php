<?php
/**
 * Collections Management
 * Loan Management System - Rosario, Batangas
 */

require_once '../config/database.php';
require_once '../config/auth.php';

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();

// Get all active loans with payment schedules
$stmt = $db->query("
    SELECT 
        l.loan_id,
        l.principal_amount,
        l.outstanding_balance,
        l.payment_frequency,
        l.daily_payment,
        l.monthly_payment,
        c.client_id,
        c.first_name,
        c.last_name,
        c.contact_number,
        c.email,
        c.street_address,
        c.city,
        c.province,
        (SELECT MIN(due_date) 
         FROM payment_schedule 
         WHERE loan_id = l.loan_id 
         AND payment_status IN ('pending', 'partial')) as next_due_date
    FROM loans l
    JOIN clients c ON l.client_id = c.client_id
    WHERE l.loan_status = 'active'
    ORDER BY c.last_name, c.first_name
");
$collections = $stmt->fetchAll();

// Get statistics
$stmt = $db->query("SELECT COUNT(*) as count FROM loans WHERE loan_status = 'active'");
$total_active = $stmt->fetch()['count'];

$stmt = $db->query("SELECT COALESCE(SUM(outstanding_balance), 0) as total FROM loans WHERE loan_status = 'active'");
$total_outstanding = $stmt->fetch()['total'];

// Get first client for default display
$selectedClient = $collections[0] ?? null;
$selectedClientId = $_GET['client_id'] ?? ($selectedClient ? $selectedClient['client_id'] : null);

if ($selectedClientId) {
    foreach ($collections as $client) {
        if ($client['client_id'] == $selectedClientId) {
            $selectedClient = $client;
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Collections - Rosario Lending</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
        
        .client-item {
            transition: all 0.2s ease;
        }
        
        .client-item:hover {
            background: #f9fafb;
        }
        
        .client-item.active {
            background: #f0fdf4;
            border-left: 3px solid #10b981;
        }
    </style>
</head>
<body class="bg-gray-50">
    
    <!-- Sidebar Navigation -->
    <?php include 'includes/sidebar.php'; ?>
    
    <!-- Main Content -->
    <div class="ml-64 flex h-screen">
        
        <!-- Left Panel - Clients List -->
        <div class="w-[450px] bg-white border-r border-gray-200 flex flex-col">
            <!-- Header -->
            <div class="border-b border-gray-200 p-6">
                <h1 class="text-2xl font-bold text-gray-900 mb-4">Collections</h1>
                
                <!-- Search -->
                <div class="mb-4">
                    <div class="relative">
                        <input type="text" id="searchClients" placeholder="ID or name" 
                               class="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:border-transparent text-sm"
                               onkeyup="filterClients()">
                        <svg class="w-5 h-5 text-gray-400 absolute left-3 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                    </div>
                </div>
                
                <!-- Filter Tabs -->
                <div class="flex gap-2 mb-4">
                    <button onclick="filterByStatus('all')" class="status-filter flex-1 px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm font-semibold">
                        All
                    </button>
                    <button onclick="filterByStatus('call-ongoing')" class="status-filter flex-1 px-4 py-2 bg-gray-100 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-200">
                        Call ongoing
                    </button>
                    <button onclick="filterByStatus('initiated')" class="status-filter flex-1 px-4 py-2 bg-gray-100 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-200">
                        Initiated
                    </button>
                </div>
            </div>
            
            <!-- Table Header -->
            <div class="border-b border-gray-200 bg-gray-50">
                <table class="w-full">
                    <thead>
                        <tr>
                            <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600">#</th>
                            <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600">Name ↓</th>
                            <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600">Loan amount</th>
                            <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600">Overdue debt</th>
                            <th class="text-left py-3 px-4 text-xs font-semibold text-gray-600">Call info</th>
                            <th class="py-3 px-4"></th>
                        </tr>
                    </thead>
                </table>
            </div>
            
            <!-- Clients List -->
            <div class="flex-1 overflow-y-auto" id="clientsList">
                <?php if (empty($collections)): ?>
                <div class="p-8 text-center">
                    <svg class="w-12 h-12 text-gray-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                    <p class="text-gray-500 text-sm">No active loans for collection</p>
                </div>
                <?php else: ?>
                <table class="w-full">
                    <tbody>
                        <?php foreach ($collections as $index => $client): 
                            $isActive = ($selectedClient && $selectedClient['client_id'] == $client['client_id']);
                        ?>
                        <tr class="client-item border-b border-gray-100 cursor-pointer <?php echo $isActive ? 'active' : ''; ?>" 
                            data-client-id="<?php echo $client['client_id']; ?>"
                            data-name="<?php echo htmlspecialchars($client['first_name'] . ' ' . $client['last_name']); ?>"
                            onclick="selectClient(<?php echo $client['client_id']; ?>)">
                            <td class="py-4 px-4 text-sm text-gray-500"><?php echo $index + 1; ?></td>
                            <td class="py-4 px-4">
                                <div class="font-semibold text-gray-900 text-sm"><?php echo htmlspecialchars($client['first_name'] . ' ' . $client['last_name']); ?></div>
                                <div class="text-xs text-gray-500 mt-0.5">
                                    <span class="inline-block px-2 py-0.5 bg-green-100 text-green-700 rounded text-xs font-medium">
                                        Call ongoing
                                    </span>
                                </div>
                            </td>
                            <td class="py-4 px-4 text-sm font-semibold text-gray-900">₱<?php echo number_format($client['principal_amount'], 2); ?></td>
                            <td class="py-4 px-4 text-sm font-semibold text-red-600">₱<?php echo number_format($client['outstanding_balance'], 2); ?></td>
                            <td class="py-4 px-4 text-sm text-gray-600"><?php echo htmlspecialchars($client['contact_number']); ?></td>
                            <td class="py-4 px-4">
                                <button class="text-gray-400 hover:text-gray-600">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                        <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z"/>
                                    </svg>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Right Panel - Borrower Details -->
        <div class="flex-1 overflow-y-auto bg-gray-50">
            <?php if ($selectedClient): ?>
            
            <div class="p-8">
                <!-- Borrower Card -->
                <div class="bg-white rounded-xl border border-gray-200 p-8">
                    <div class="flex items-start justify-between mb-6">
                        <div class="flex items-center gap-6">
                            <!-- Avatar -->
                            <div class="w-20 h-20 bg-gradient-to-br from-emerald-500 to-emerald-600 rounded-2xl flex items-center justify-center">
                                <span class="text-white font-bold text-3xl">
                                    <?php echo strtoupper(substr($selectedClient['first_name'], 0, 1)); ?>
                                </span>
                            </div>
                            
                            <!-- Info -->
                            <div>
                                <div class="flex items-center gap-3 mb-2">
                                    <h2 class="text-2xl font-bold text-gray-900">
                                        <?php echo htmlspecialchars($selectedClient['first_name'] . ' ' . $selectedClient['last_name']); ?>
                                    </h2>
                                </div>
                                <span class="inline-block px-3 py-1 bg-green-100 text-green-700 rounded-full text-sm font-semibold">
                                    Call ongoing
                                </span>
                                <p class="text-sm text-gray-600 mt-2">
                                    <?php echo htmlspecialchars($selectedClient['city'] . ', ' . $selectedClient['province']); ?>
                                </p>
                            </div>
                        </div>
                        
                        <!-- Actions Menu -->
                        <button class="p-2 hover:bg-gray-100 rounded-lg">
                            <svg class="w-6 h-6 text-gray-400" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z"/>
                            </svg>
                        </button>
                    </div>
                    
                    <!-- Contact Section -->
                    <div class="mb-6">
                        <h3 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
                            <span class="w-2 h-2 bg-green-500 rounded-full"></span>
                            <span class="w-2 h-2 bg-green-500 rounded-full"></span>
                            Contacts
                        </h3>
                        <div class="space-y-2">
                            <div class="flex items-center gap-3 text-sm">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                                </svg>
                                <span class="font-semibold text-gray-900"><?php echo htmlspecialchars($selectedClient['contact_number']); ?></span>
                            </div>
                            <?php if ($selectedClient['email']): ?>
                            <div class="flex items-center gap-3 text-sm">
                                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                </svg>
                                <span class="font-semibold text-gray-900"><?php echo htmlspecialchars($selectedClient['email']); ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <!-- Comment Section -->
                    <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
                        <h3 class="text-sm font-semibold text-gray-700 mb-2">Comment</h3>
                        <p class="text-sm text-gray-700">
                            Borrower promised to pay on the <?php echo date('jS', strtotime($selectedClient['next_due_date'] ?? 'today')); ?> of <?php echo date('F', strtotime($selectedClient['next_due_date'] ?? 'today')); ?>.
                        </p>
                    </div>
                    
                    <!-- More Details Button -->
                    <button onclick="window.location.href='loans.php?id=<?php echo $selectedClient['loan_id']; ?>'" 
                            class="w-full mt-6 px-6 py-3 bg-gray-900 hover:bg-gray-800 text-white rounded-lg font-semibold transition-colors">
                        More details
                    </button>
                </div>
                
                <!-- Loan Summary -->
                <div class="mt-6 bg-white rounded-xl border border-gray-200 p-6">
                    <h3 class="text-lg font-bold text-gray-900 mb-4">Loan Summary</h3>
                    <div class="grid grid-cols-2 gap-6">
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Loan Amount</p>
                            <p class="text-xl font-bold text-gray-900">₱<?php echo number_format($selectedClient['principal_amount'], 2); ?></p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Outstanding Balance</p>
                            <p class="text-xl font-bold text-red-600">₱<?php echo number_format($selectedClient['outstanding_balance'], 2); ?></p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Payment Frequency</p>
                            <p class="text-base font-semibold text-gray-900 capitalize"><?php echo $selectedClient['payment_frequency']; ?></p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500 mb-1">Next Due Date</p>
                            <p class="text-base font-semibold text-gray-900">
                                <?php echo $selectedClient['next_due_date'] ? date('M d, Y', strtotime($selectedClient['next_due_date'])) : 'N/A'; ?>
                            </p>
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="mt-6 pt-6 border-t border-gray-200 flex gap-3">
                        <button onclick="window.location.href='payments.php?loan_id=<?php echo $selectedClient['loan_id']; ?>'" 
                                class="flex-1 px-6 py-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-semibold transition-colors">
                            Record Payment
                        </button>
                        <button class="px-6 py-3 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg font-semibold transition-colors">
                            Send Reminder
                        </button>
                    </div>
                </div>
            </div>
            
            <?php else: ?>
            <div class="flex items-center justify-center h-full">
                <div class="text-center">
                    <svg class="w-16 h-16 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                    <p class="text-gray-500 font-medium">Select a borrower to view details</p>
                </div>
            </div>
            <?php endif; ?>
        </div>
        
    </div>
    
    <script>
        function selectClient(clientId) {
            window.location.href = 'collections.php?client_id=' + clientId;
        }
        
        function filterClients() {
            const search = document.getElementById('searchClients').value.toLowerCase();
            const rows = document.querySelectorAll('.client-item');
            
            rows.forEach(row => {
                const name = row.dataset.name.toLowerCase();
                const clientId = row.dataset.clientId;
                
                if (name.includes(search) || clientId.includes(search)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }
        
        function filterByStatus(status) {
            // Update active filter button
            document.querySelectorAll('.status-filter').forEach(btn => {
                btn.classList.remove('bg-emerald-600', 'text-white');
                btn.classList.add('bg-gray-100', 'text-gray-700');
            });
            event.target.classList.add('bg-emerald-600', 'text-white');
            event.target.classList.remove('bg-gray-100', 'text-gray-700');
            
            // Filter logic here (all clients shown for now)
            const rows = document.querySelectorAll('.client-item');
            rows.forEach(row => {
                row.style.display = '';
            });
        }
    </script>
    
</body>
</html>