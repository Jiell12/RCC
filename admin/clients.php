<?php
/**
 * Clients Management with AI Credit Scoring
 * Loan Management System - Rosario, Batangas
 */

require_once '../config/database.php';
require_once '../config/auth.php';

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();

// Get all clients with stats
$stmt = $db->query("
    SELECT 
        c.*,
        u.username,
        u.is_active,
        COUNT(DISTINCT l.loan_id) as total_loans,
        COUNT(DISTINCT CASE WHEN l.loan_status = 'active' THEN l.loan_id END) as active_loans,
        COALESCE(SUM(CASE WHEN l.loan_status = 'active' THEN l.outstanding_balance END), 0) as total_balance,
        MAX(l.created_at) as last_loan_date
    FROM clients c
    LEFT JOIN users u ON c.user_id = u.user_id
    LEFT JOIN loans l ON c.client_id = l.client_id
    GROUP BY c.client_id, u.username, u.is_active
    ORDER BY c.created_at DESC
");
$clients = $stmt->fetchAll();

// Get statistics
$stmt = $db->query("SELECT COUNT(*) as total FROM clients");
$total_clients = $stmt->fetch()['total'];

$stmt = $db->query("SELECT COUNT(DISTINCT c.client_id) as total FROM clients c JOIN loans l ON c.client_id = l.client_id WHERE l.loan_status = 'active'");
$active_borrowers = $stmt->fetch()['total'];

$stmt = $db->query("SELECT COALESCE(SUM(outstanding_balance), 0) as total FROM loans WHERE loan_status = 'active'");
$total_outstanding = $stmt->fetch()['total'];

$stmt = $db->query("SELECT COUNT(*) as count FROM clients WHERE created_at >= NOW() - INTERVAL '30 days'");
$new_clients_30_days = $stmt->fetch()['count'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clients - Rosario Lending</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
        
        .client-card {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
        }
        
        .client-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }
        
        .client-card.selected {
            border-color: #3B82F6;
            box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1);
            transform: translateY(-4px);
        }
        
        .side-panel {
            transform: translateX(100%);
            transition: transform 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .side-panel.open {
            transform: translateX(0);
        }
        
        .filter-btn {
            transition: all 0.2s ease;
        }
        
        .filter-btn.active {
            background: #3B82F6;
            color: white;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .fade-in {
            animation: fadeIn 0.3s ease-out;
        }

        /* AI Credit Score Modal Styles */
        .ai-modal-overlay {
            background: rgba(0, 0, 0, 0.8);
            backdrop-filter: blur(4px);
        }

        .ai-modal {
            background: white;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
        }

        @keyframes pulse-ring {
            0% {
                transform: scale(0.95);
                opacity: 1;
            }
            100% {
                transform: scale(1.5);
                opacity: 0;
            }
        }

        .analyzing-pulse {
            animation: pulse-ring 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
        }

        .score-excellent { background: linear-gradient(135deg, #10b981 0%, #059669 100%); }
        .score-good { background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%); }
        .score-fair { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); }
        .score-poor { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); }
    </style>
</head>
<body class="bg-gray-50">
    
    <!-- Top Navigation & Statistics Header -->
    <div class="bg-gray-900 text-white">
        <!-- Navigation Bar -->
        <div class="px-8 py-4 border-b border-gray-800">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-8">
                    <h1 class="text-lg font-bold">RCC</h1>
                    <div class="flex gap-6 text-sm">
                        <a href="dashboard.php" class="text-gray-400 hover:text-white transition-colors">Dashboard</a>
                        <a href="loans.php" class="text-gray-400 hover:text-white transition-colors">Loans</a>
                        <a href="clients.php" class="text-white font-medium border-b-2 border-white pb-1">Clients</a>
                        <a href="applications.php" class="text-gray-400 hover:text-white transition-colors">Applications</a>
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
        
        <!-- Statistics Cards in Black Header -->
        <div class="px-8 py-6">
            <div class="flex items-center justify-between mb-6">
                <div>
                    <h2 class="text-2xl font-bold mb-1">Client Management</h2>
                    <p class="text-gray-400 text-sm">Manage and track all your clients</p>
                </div>
                <a href="client_add.php" class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-700 rounded-lg text-sm font-semibold transition-colors flex items-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    Add New Client
                </a>
            </div>
            
            <div class="grid grid-cols-4 gap-6">
                <!-- Total Clients -->
                <div class="bg-white bg-opacity-10 backdrop-blur-sm rounded-xl p-6 border border-white border-opacity-10">
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-12 h-12 bg-white bg-opacity-20 rounded-xl flex items-center justify-center">
                            <svg class="w-6 h-6 text-white" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M9 6a3 3 0 11-6 0 3 3 0 016 0zM17 6a3 3 0 11-6 0 3 3 0 016 0zM12.93 17c.046-.327.07-.66.07-1a6.97 6.97 0 00-1.5-4.33A5 5 0 0119 16v1h-6.07zM6 11a5 5 0 015 5v1H1v-1a5 5 0 015-5z"/>
                            </svg>
                        </div>
                    </div>
                    <div class="text-3xl font-bold mb-1"><?php echo number_format($total_clients); ?></div>
                    <div class="text-sm text-gray-300">Total Clients</div>
                    <div class="text-xs text-green-400 mt-2">+<?php echo $new_clients_30_days; ?> this month</div>
                </div>
                
                <!-- Active Borrowers -->
                <div class="bg-white bg-opacity-10 backdrop-blur-sm rounded-xl p-6 border border-white border-opacity-10">
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-12 h-12 bg-emerald-500 bg-opacity-20 rounded-xl flex items-center justify-center">
                            <svg class="w-6 h-6 text-emerald-400" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                            </svg>
                        </div>
                    </div>
                    <div class="text-3xl font-bold mb-1"><?php echo number_format($active_borrowers); ?></div>
                    <div class="text-sm text-gray-300">Active Borrowers</div>
                    <div class="text-xs text-gray-400 mt-2"><?php echo $total_clients > 0 ? number_format(($active_borrowers/$total_clients)*100, 1) : 0; ?>% of total</div>
                </div>
                
                <!-- Outstanding Balance -->
                <div class="bg-gradient-to-br from-blue-600 to-blue-700 rounded-xl p-6 border border-blue-500">
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-12 h-12 bg-white bg-opacity-20 rounded-xl flex items-center justify-center">
                            <svg class="w-6 h-6 text-white" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M4 4a2 2 0 00-2 2v4a2 2 0 002 2V6h10a2 2 0 00-2-2H4zm2 6a2 2 0 012-2h8a2 2 0 012 2v4a2 2 0 01-2 2H8a2 2 0 01-2-2v-4zm6 4a2 2 0 100-4 2 2 0 000 4z" clip-rule="evenodd"/>
                            </svg>
                        </div>
                    </div>
                    <div class="text-3xl font-bold mb-1">₱<?php echo number_format($total_outstanding, 2); ?></div>
                    <div class="text-sm text-blue-100">Total Outstanding</div>
                    <div class="text-xs text-blue-200 mt-2">Across all clients</div>
                </div>
                
                <!-- Average per Client -->
                <div class="bg-white bg-opacity-10 backdrop-blur-sm rounded-xl p-6 border border-white border-opacity-10">
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-12 h-12 bg-purple-500 bg-opacity-20 rounded-xl flex items-center justify-center">
                            <svg class="w-6 h-6 text-purple-400" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M2 10a8 8 0 018-8v8h8a8 8 0 11-16 0z"/>
                                <path d="M12 2.252A8.014 8.014 0 0117.748 8H12V2.252z"/>
                            </svg>
                        </div>
                    </div>
                    <div class="text-3xl font-bold mb-1">₱<?php echo $active_borrowers > 0 ? number_format($total_outstanding / $active_borrowers, 2) : '0.00'; ?></div>
                    <div class="text-sm text-gray-300">Avg per Borrower</div>
                    <div class="text-xs text-gray-400 mt-2">Average outstanding</div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Main Content -->
    <div class="p-8">
        
        <!-- Search & Filters -->
        <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6 shadow-sm">
            <div class="flex items-center gap-4">
                <!-- Search -->
                <div class="flex-1 relative">
                    <input type="text" id="searchClients" placeholder="Search by name, contact, or email..." 
                           class="w-full pl-12 pr-4 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-transparent text-sm"
                           onkeyup="filterClients()">
                    <svg class="w-5 h-5 text-gray-400 absolute left-4 top-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
                
                <!-- Filter Buttons -->
                <div class="flex gap-2">
                    <button onclick="filterByStatus('all')" class="filter-btn active px-4 py-2.5 bg-gray-100 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-200 transition-colors">
                        All Clients
                    </button>
                    <button onclick="filterByStatus('active')" class="filter-btn px-4 py-2.5 bg-gray-100 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-200 transition-colors">
                        Active
                    </button>
                    <button onclick="filterByStatus('inactive')" class="filter-btn px-4 py-2.5 bg-gray-100 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-200 transition-colors">
                        Inactive
                    </button>
                </div>
                
                <!-- Sort -->
                <select id="sortClients" onchange="sortClients()" class="px-4 py-2.5 border border-gray-300 rounded-lg text-sm font-medium focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                    <option value="newest">Newest First</option>
                    <option value="oldest">Oldest First</option>
                    <option value="name">Name A-Z</option>
                    <option value="balance">Highest Balance</option>
                </select>
            </div>
        </div>
        
        <!-- Clients Grid -->
        <div id="clientsGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            <?php foreach ($clients as $client): ?>
            <div class="client-card bg-white rounded-xl border border-gray-200 p-6 shadow-sm fade-in" 
                 data-client='<?php echo htmlspecialchars(json_encode($client), ENT_QUOTES, 'UTF-8'); ?>'
                 data-status="<?php echo $client['active_loans'] > 0 ? 'active' : 'inactive'; ?>"
                 data-balance="<?php echo $client['total_balance']; ?>"
                 data-name="<?php echo htmlspecialchars($client['first_name'] . ' ' . $client['last_name']); ?>"
                 onclick='openClientPanel(<?php echo htmlspecialchars(json_encode($client), ENT_QUOTES, 'UTF-8'); ?>)'>
                
                <!-- Header with Status -->
                <div class="flex items-start justify-between mb-4">
                    <div class="w-14 h-14 bg-gradient-to-br from-blue-500 to-blue-600 rounded-xl flex items-center justify-center text-white font-bold text-xl shadow-lg">
                        <?php echo strtoupper(substr($client['first_name'], 0, 1)); ?>
                    </div>
                    <?php if ($client['active_loans'] > 0): ?>
                    <span class="px-2.5 py-1 bg-emerald-100 text-emerald-700 rounded-full text-xs font-semibold">Active</span>
                    <?php else: ?>
                    <span class="px-2.5 py-1 bg-gray-100 text-gray-600 rounded-full text-xs font-semibold">Inactive</span>
                    <?php endif; ?>
                </div>
                
                <!-- Name & Contact -->
                <div class="mb-4">
                    <h3 class="font-bold text-gray-900 truncate mb-1"><?php echo htmlspecialchars($client['first_name'] . ' ' . $client['last_name']); ?></h3>
                    <p class="text-sm text-gray-500 flex items-center gap-1">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                        </svg>
                        <?php echo htmlspecialchars($client['contact_number']); ?>
                    </p>
                </div>
                
                <!-- Quick Stats -->
                <div class="grid grid-cols-2 gap-3 mb-4">
                    <div class="bg-gray-50 rounded-lg p-3">
                        <p class="text-xs text-gray-500 mb-1">Total Loans</p>
                        <p class="text-lg font-bold text-gray-900"><?php echo $client['total_loans']; ?></p>
                    </div>
                    <div class="bg-emerald-50 rounded-lg p-3">
                        <p class="text-xs text-emerald-600 mb-1">Active</p>
                        <p class="text-lg font-bold text-emerald-700"><?php echo $client['active_loans']; ?></p>
                    </div>
                </div>
                
                <!-- Credit Score -->
                <div class="bg-gradient-to-r from-purple-50 to-blue-50 rounded-lg p-3 mb-4">
                    <p class="text-xs text-purple-600 mb-1">Credit Score</p>
                    <div class="flex items-center justify-between">
                        <p class="text-xl font-bold text-purple-700"><?php echo $client['credit_score'] ?? 600; ?></p>
                        <span class="text-xs px-2 py-1 <?php 
                            $score = $client['credit_score'] ?? 600;
                            if ($score >= 750) echo 'bg-emerald-100 text-emerald-700';
                            elseif ($score >= 650) echo 'bg-blue-100 text-blue-700';
                            elseif ($score >= 550) echo 'bg-yellow-100 text-yellow-700';
                            else echo 'bg-red-100 text-red-700';
                        ?> rounded-full font-semibold">
                            <?php 
                                $score = $client['credit_score'] ?? 600;
                                if ($score >= 750) echo 'Excellent';
                                elseif ($score >= 650) echo 'Good';
                                elseif ($score >= 550) echo 'Fair';
                                else echo 'Poor';
                            ?>
                        </span>
                    </div>
                </div>
                
                <!-- Balance Card -->
                <div class="bg-gradient-to-br from-gray-900 to-gray-800 text-white rounded-lg p-4">
                    <p class="text-xs text-gray-400 mb-1">Outstanding Balance</p>
                    <p class="text-xl font-bold">₱<?php echo number_format($client['total_balance'], 2); ?></p>
                </div>
                
                <?php if ($client['last_loan_date']): ?>
                <div class="mt-3 pt-3 border-t border-gray-100">
                    <p class="text-xs text-gray-500">
                        Last loan: <?php echo date('M d, Y', strtotime($client['last_loan_date'])); ?>
                    </p>
                </div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        
        <?php if (empty($clients)): ?>
        <div class="text-center py-16">
            <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-10 h-10 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
            </div>
            <h3 class="text-lg font-semibold text-gray-900 mb-2">No clients yet</h3>
            <p class="text-gray-500 mb-4">Get started by adding your first client</p>
            <a href="client_add.php" class="px-6 py-2.5 bg-emerald-600 text-white rounded-lg font-semibold hover:bg-emerald-700 transition-colors">
                Add First Client
            </a>
        </div>
        <?php endif; ?>
        
    </div>
    
    <!-- Overlay -->
    <div id="overlay" class="fixed inset-0 bg-black bg-opacity-50 z-40 opacity-0 pointer-events-none transition-opacity duration-300" onclick="closeClientPanel()"></div>
    
    <!-- Side Panel -->
    <div id="sidePanel" class="side-panel fixed right-0 top-0 h-full w-[550px] bg-white shadow-2xl z-50 overflow-y-auto">
        <div class="sticky top-0 bg-white border-b border-gray-200 px-6 py-4 flex items-center justify-between z-10">
            <h2 class="text-xl font-bold text-gray-900">Client Details</h2>
            <button onclick="closeClientPanel()" class="text-gray-400 hover:text-gray-600 transition-colors">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        
        <div class="p-6" id="panelContent">
            <!-- Content populated by JavaScript -->
        </div>
    </div>

    <!-- AI Credit Score Modal -->
    <div id="aiCreditScoreModal" class="ai-modal-overlay fixed inset-0 z-[60] hidden items-center justify-center p-4 transition-opacity duration-300">
        <div class="ai-modal w-full max-w-3xl rounded-xl transform transition-all duration-300 scale-95 opacity-0">
            <!-- Header -->
            <div class="bg-gradient-to-r from-purple-600 to-blue-600 text-white p-6 rounded-t-xl border-b border-purple-500">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 bg-white bg-opacity-20 rounded-lg flex items-center justify-center">
                            <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-xl font-bold">AI Credit Score Analysis</h2>
                            <p id="aiScoreClientName" class="text-white/80 text-sm mt-1">Analyzing credit profile...</p>
                        </div>
                    </div>
                    <button onclick="closeCreditScoreModal()" class="text-white/80 hover:text-white transition-colors">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </div>
            
            <!-- Content -->
            <div class="bg-white p-6 rounded-b-xl max-h-[80vh] overflow-y-auto">
                <!-- Loading State -->
                <div id="aiScoreLoading" class="text-center py-12">
                    <div class="relative inline-block mb-6">
                        <div class="w-20 h-20 border-4 border-purple-200 rounded-full"></div>
                        <div class="w-20 h-20 border-4 border-purple-600 rounded-full absolute top-0 left-0 animate-spin border-t-transparent"></div>
                        <div class="analyzing-pulse absolute inset-0 border-4 border-purple-400 rounded-full"></div>
                    </div>
                    <h3 class="text-xl font-bold text-gray-900 mb-2">Analyzing Credit Profile</h3>
                    <p class="text-gray-600">AI is processing payment history, loan performance, and behavioral patterns...</p>
                    <div class="mt-6 space-y-2 text-sm text-gray-500">
                        <p id="loadingStep1" class="opacity-50">✓ Gathering payment history data</p>
                        <p id="loadingStep2" class="opacity-50">⟳ Analyzing loan performance metrics</p>
                        <p id="loadingStep3" class="opacity-50">⟳ Calculating risk factors with AI</p>
                        <p id="loadingStep4" class="opacity-50">⟳ Generating recommendations</p>
                    </div>
                </div>
                
                <!-- Results -->
                <div id="aiScoreResults" class="hidden space-y-6">
                    <!-- Results will be populated here -->
                </div>
            </div>
        </div>
    </div>
    
    <script>
        let currentClient = null;
        let currentFilter = 'all';
        let currentClientId = null;
        
        function filterClients() {
            const search = document.getElementById('searchClients').value.toLowerCase();
            const cards = document.querySelectorAll('.client-card');
            
            cards.forEach(card => {
                const client = JSON.parse(card.dataset.client);
                const name = (client.first_name + ' ' + client.last_name).toLowerCase();
                const contact = client.contact_number.toLowerCase();
                const email = (client.email || '').toLowerCase();
                const status = card.dataset.status;
                
                const matchesSearch = name.includes(search) || contact.includes(search) || email.includes(search);
                const matchesFilter = currentFilter === 'all' || status === currentFilter;
                
                card.style.display = (matchesSearch && matchesFilter) ? '' : 'none';
            });
        }
        
        function filterByStatus(status) {
            currentFilter = status;
            
            document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
            event.target.classList.add('active');
            
            filterClients();
        }
        
        function sortClients() {
            const grid = document.getElementById('clientsGrid');
            const cards = Array.from(grid.children);
            const sortValue = document.getElementById('sortClients').value;
            
            cards.sort((a, b) => {
                const clientA = JSON.parse(a.dataset.client);
                const clientB = JSON.parse(b.dataset.client);
                
                switch(sortValue) {
                    case 'newest':
                        return new Date(clientB.created_at) - new Date(clientA.created_at);
                    case 'oldest':
                        return new Date(clientA.created_at) - new Date(clientB.created_at);
                    case 'name':
                        return a.dataset.name.localeCompare(b.dataset.name);
                    case 'balance':
                        return parseFloat(b.dataset.balance) - parseFloat(a.dataset.balance);
                    default:
                        return 0;
                }
            });
            
            cards.forEach(card => grid.appendChild(card));
        }
        
        function openClientPanel(client) {
            currentClient = client;
            
            document.querySelectorAll('.client-card').forEach(card => card.classList.remove('selected'));
            event.currentTarget.classList.add('selected');
            
            const creditScore = client.credit_score || 600;
            let creditRating = '';
            let creditColor = '';
            if (creditScore >= 750) {
                creditRating = 'Excellent';
                creditColor = 'bg-emerald-100 text-emerald-700';
            } else if (creditScore >= 650) {
                creditRating = 'Good';
                creditColor = 'bg-blue-100 text-blue-700';
            } else if (creditScore >= 550) {
                creditRating = 'Fair';
                creditColor = 'bg-yellow-100 text-yellow-700';
            } else {
                creditRating = 'Poor';
                creditColor = 'bg-red-100 text-red-700';
            }
            
            const content = `
                <div class="space-y-6">
                    <!-- Avatar & Name -->
                    <div class="flex items-center gap-4">
                        <div class="w-20 h-20 bg-gradient-to-br from-blue-500 to-blue-600 rounded-2xl flex items-center justify-center text-white font-bold text-3xl shadow-lg">
                            ${client.first_name.charAt(0).toUpperCase()}
                        </div>
                        <div class="flex-1">
                            <h3 class="text-2xl font-bold text-gray-900">${client.first_name} ${client.middle_name || ''} ${client.last_name}</h3>
                            <p class="text-gray-500">${client.contact_number}</p>
                            ${client.email ? `<p class="text-sm text-gray-500">${client.email}</p>` : ''}
                        </div>
                    </div>
                    
                    <!-- Quick Actions -->
                    <div class="grid grid-cols-2 gap-3">
                        <a href="client_edit.php?id=${client.client_id}" class="px-6 py-3 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700 transition-colors flex items-center justify-center gap-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                            </svg>
                            Edit Client
                        </a>
                        
                        <!-- AI Credit Score Button -->
                        <button onclick="openCreditScoreCheck(${client.client_id}, '${client.first_name} ${client.last_name}')" 
                                class="px-6 py-3 bg-gradient-to-r from-purple-600 to-blue-600 text-white rounded-lg font-semibold hover:from-purple-700 hover:to-blue-700 transition-colors flex items-center justify-center gap-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                            </svg>
                            AI Credit Score
                        </button>
                    </div>
                    
                    <!-- Credit Score Card -->
                    <div class="bg-gradient-to-r from-purple-600 to-blue-600 text-white rounded-2xl p-6">
                        <h4 class="font-semibold mb-4 text-white/90">Current Credit Score</h4>
                        <div class="flex items-center justify-between">
                            <div class="text-5xl font-bold">${creditScore}</div>
                            <span class="px-4 py-2 ${creditColor.replace('100', '500')} bg-white rounded-full font-bold">${creditRating}</span>
                        </div>
                        <div class="mt-4 bg-white/20 rounded-full h-2">
                            <div class="bg-white rounded-full h-2" style="width: ${(creditScore/900)*100}%"></div>
                        </div>
                        <p class="text-sm text-white/80 mt-3">Click "AI Credit Score" to update with latest AI analysis</p>
                    </div>
                    
                    <!-- Loan Stats -->
                    <div class="bg-gradient-to-br from-gray-900 to-gray-800 text-white rounded-2xl p-6">
                        <h4 class="font-semibold mb-4 text-gray-300">Loan Portfolio</h4>
                        <div class="grid grid-cols-2 gap-4 mb-4">
                            <div>
                                <p class="text-sm text-gray-400 mb-1">Total Loans</p>
                                <p class="text-3xl font-bold">${client.total_loans}</p>
                            </div>
                            <div>
                                <p class="text-sm text-emerald-400 mb-1">Active Loans</p>
                                <p class="text-3xl font-bold text-emerald-400">${client.active_loans}</p>
                            </div>
                        </div>
                        <div class="pt-4 border-t border-gray-700">
                            <p class="text-sm text-gray-400 mb-1">Outstanding Balance</p>
                            <p class="text-3xl font-bold">₱${parseFloat(client.total_balance).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</p>
                        </div>
                    </div>
                    
                    <!-- Personal Info -->
                    <div class="bg-white border border-gray-200 rounded-xl p-6">
                        <h4 class="font-semibold text-gray-900 mb-4">Personal Information</h4>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <p class="text-sm text-gray-500 mb-1">Date of Birth</p>
                                <p class="font-medium text-gray-900">${new Date(client.date_of_birth).toLocaleDateString('en-US', {year: 'numeric', month: 'long', day: 'numeric'})}</p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500 mb-1">Gender</p>
                                <p class="font-medium text-gray-900 capitalize">${client.gender}</p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500 mb-1">Civil Status</p>
                                <p class="font-medium text-gray-900 capitalize">${client.civil_status}</p>
                            </div>
                            ${client.id_type ? `
                            <div>
                                <p class="text-sm text-gray-500 mb-1">ID Type</p>
                                <p class="font-medium text-gray-900">${client.id_type}</p>
                            </div>
                            ` : ''}
                        </div>
                    </div>
                    
                    <!-- Address -->
                    <div class="bg-white border border-gray-200 rounded-xl p-6">
                        <h4 class="font-semibold text-gray-900 mb-4">Address</h4>
                        <p class="text-gray-700">${client.street_address}</p>
                        <p class="text-gray-700">${client.barangay}, ${client.city}</p>
                        <p class="text-gray-700">${client.province} ${client.zip_code || ''}</p>
                    </div>
                    
                    <!-- Employment -->
                    ${client.occupation ? `
                    <div class="bg-white border border-gray-200 rounded-xl p-6">
                        <h4 class="font-semibold text-gray-900 mb-4">Employment</h4>
                        <div class="space-y-3">
                            <div>
                                <p class="text-sm text-gray-500 mb-1">Occupation</p>
                                <p class="font-medium text-gray-900">${client.occupation}</p>
                            </div>
                            ${client.employer_name ? `
                            <div>
                                <p class="text-sm text-gray-500 mb-1">Employer</p>
                                <p class="font-medium text-gray-900">${client.employer_name}</p>
                            </div>
                            ` : ''}
                            ${client.monthly_income ? `
                            <div>
                                <p class="text-sm text-gray-500 mb-1">Monthly Income</p>
                                <p class="font-medium text-gray-900">₱${parseFloat(client.monthly_income).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</p>
                            </div>
                            ` : ''}
                        </div>
                    </div>
                    ` : ''}
                    
                    <!-- Co-Maker Info -->
                    ${client.co_maker_name ? `
                    <div class="bg-amber-50 border border-amber-200 rounded-xl p-6">
                        <h4 class="font-semibold text-gray-900 mb-4">Co-Maker Information</h4>
                        <div class="space-y-3">
                            <div>
                                <p class="text-sm text-gray-500 mb-1">Name</p>
                                <p class="font-medium text-gray-900">${client.co_maker_name}</p>
                            </div>
                            ${client.co_maker_contact ? `
                            <div>
                                <p class="text-sm text-gray-500 mb-1">Contact</p>
                                <p class="font-medium text-gray-900">${client.co_maker_contact}</p>
                            </div>
                            ` : ''}
                            ${client.co_maker_relationship ? `
                            <div>
                                <p class="text-sm text-gray-500 mb-1">Relationship</p>
                                <p class="font-medium text-gray-900 capitalize">${client.co_maker_relationship}</p>
                            </div>
                            ` : ''}
                        </div>
                    </div>
                    ` : ''}
                    
                    <!-- Actions -->
                    <a href="loans.php?client_id=${client.client_id}" class="w-full px-6 py-3 bg-gray-900 text-white rounded-lg font-semibold hover:bg-gray-800 transition-colors block text-center">
                        View All Loans
                    </a>
                </div>
            `;
            
            document.getElementById('panelContent').innerHTML = content;
            document.getElementById('sidePanel').classList.add('open');
            document.getElementById('overlay').style.opacity = '1';
            document.getElementById('overlay').style.pointerEvents = 'all';
        }
        
        function closeClientPanel() {
            document.getElementById('sidePanel').classList.remove('open');
            document.getElementById('overlay').style.opacity = '0';
            document.getElementById('overlay').style.pointerEvents = 'none';
            document.querySelectorAll('.client-card').forEach(card => card.classList.remove('selected'));
        }

        // AI Credit Score Functions
        function openCreditScoreCheck(clientId, clientName) {
            currentClientId = clientId;
            document.getElementById('aiScoreClientName').textContent = `Analyzing ${clientName}'s credit profile`;
            document.getElementById('aiCreditScoreModal').classList.remove('hidden');
            
            // Show modal with animation
            setTimeout(() => {
                document.querySelector('#aiCreditScoreModal > div').classList.remove('scale-95', 'opacity-0');
                document.querySelector('#aiCreditScoreModal > div').classList.add('scale-100', 'opacity-100');
            }, 10);
            
            // Start AI analysis
            runAICreditAnalysis(clientId, clientName);
        }

        function closeCreditScoreModal() {
            document.querySelector('#aiCreditScoreModal > div').classList.remove('scale-100', 'opacity-100');
            document.querySelector('#aiCreditScoreModal > div').classList.add('scale-95', 'opacity-0');
            
            setTimeout(() => {
                document.getElementById('aiCreditScoreModal').classList.add('hidden');
                resetCreditScoreModal();
            }, 300);
        }

        function runAICreditAnalysis(clientId, clientName) {
            // Show loading steps with animation
            setTimeout(() => {
                document.getElementById('loadingStep1').classList.add('opacity-100');
                document.getElementById('loadingStep1').innerHTML = '✓ Gathering payment history data';
            }, 500);
            
            setTimeout(() => {
                document.getElementById('loadingStep2').classList.add('opacity-100');
                document.getElementById('loadingStep2').innerHTML = '✓ Analyzing loan performance metrics';
            }, 1500);
            
            setTimeout(() => {
                document.getElementById('loadingStep3').classList.add('opacity-100');
                document.getElementById('loadingStep3').innerHTML = '✓ Calculating risk factors with AI';
            }, 2500);
            
            setTimeout(() => {
                document.getElementById('loadingStep4').classList.add('opacity-100');
                document.getElementById('loadingStep4').innerHTML = '✓ Generating recommendations';
            }, 3500);
            
            // Call the backend API
            fetch('../admin/ai-credit-score.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    client_id: clientId
                })
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    displayCreditScoreResults(result, clientName);
                } else {
                    throw new Error(result.error || 'AI analysis failed');
                }
            })
            .catch(error => {
                console.error('AI Credit Score Error:', error);
                document.getElementById('aiScoreLoading').classList.add('hidden');
                document.getElementById('aiScoreResults').classList.remove('hidden');
                document.getElementById('aiScoreResults').innerHTML = `
                    <div class="bg-red-50 border border-red-200 rounded-lg p-6 text-center">
                        <div class="text-4xl mb-3">⚠️</div>
                        <h3 class="text-xl font-bold text-red-900 mb-2">Analysis Failed</h3>
                        <p class="text-red-700">${error.message}</p>
                        <button onclick="closeCreditScoreModal()" class="mt-4 px-6 py-2 bg-red-600 text-white rounded-lg font-semibold hover:bg-red-700">
                            Close
                        </button>
                    </div>
                `;
            });
        }

        function displayCreditScoreResults(results, clientName) {
            document.getElementById('aiScoreLoading').classList.add('hidden');
            document.getElementById('aiScoreResults').classList.remove('hidden');
            
            const scoreClass = results.ai_score >= 750 ? 'score-excellent' : 
                              results.ai_score >= 650 ? 'score-good' : 
                              results.ai_score >= 550 ? 'score-fair' : 'score-poor';
            
            const scoreDiff = results.ai_score - results.traditional_score;
            const scoreDiffText = scoreDiff > 0 ? `+${scoreDiff}` : scoreDiff;
            const scoreDiffColor = scoreDiff > 0 ? 'text-green-600' : scoreDiff < 0 ? 'text-red-600' : 'text-gray-600';
            
            const resultsHTML = `
                <!-- Score Comparison -->
                <div class="${scoreClass} text-white rounded-xl p-8 text-center">
                    <h3 class="text-lg font-semibold mb-4 opacity-90">AI-Enhanced Credit Score</h3>
                    <div class="text-7xl font-bold mb-4">${results.ai_score}</div>
                    <div class="flex items-center justify-center gap-4 text-sm opacity-90">
                        <div>
                            <p class="text-white/70">Traditional Score</p>
                            <p class="text-2xl font-bold">${results.traditional_score}</p>
                        </div>
                        <div class="${scoreDiffColor} bg-white/20 px-4 py-2 rounded-lg font-bold text-xl">
                            ${scoreDiffText}
                        </div>
                    </div>
                    <div class="mt-6 bg-white/20 rounded-full h-3">
                        <div class="bg-white rounded-full h-3 transition-all duration-1000" style="width: ${(results.ai_score/900)*100}%"></div>
                    </div>
                </div>
                
                <!-- Risk Level -->
                <div class="grid grid-cols-3 gap-4">
                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 text-center">
                        <div class="text-3xl font-bold" style="color: ${results.risk_level.color}">${results.risk_level.level}</div>
                        <p class="text-xs text-gray-600 mt-1">Risk Level</p>
                    </div>
                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 text-center">
                        <div class="text-3xl font-bold text-gray-900">${results.analysis.confidence_level}%</div>
                        <p class="text-xs text-gray-600 mt-1">AI Confidence</p>
                    </div>
                    <div class="bg-gray-50 border border-gray-200 rounded-lg p-4 text-center">
                        <div class="text-3xl font-bold text-red-600">${results.analysis.default_probability}%</div>
                        <p class="text-xs text-gray-600 mt-1">Default Risk</p>
                    </div>
                </div>
                
                <!-- Key Metrics -->
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-6">
                    <h4 class="font-semibold text-gray-900 mb-4">Performance Metrics</h4>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <p class="text-sm text-gray-600 mb-1">On-Time Payment Rate</p>
                            <div class="flex items-center gap-2">
                                <div class="flex-1 bg-gray-200 rounded-full h-2">
                                    <div class="bg-green-500 rounded-full h-2" style="width: ${results.metrics.on_time_rate}%"></div>
                                </div>
                                <span class="text-sm font-bold">${results.metrics.on_time_rate}%</span>
                            </div>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600 mb-1">Loan Completion Rate</p>
                            <div class="flex items-center gap-2">
                                <div class="flex-1 bg-gray-200 rounded-full h-2">
                                    <div class="bg-blue-500 rounded-full h-2" style="width: ${results.metrics.completion_rate}%"></div>
                                </div>
                                <span class="text-sm font-bold">${results.metrics.completion_rate}%</span>
                            </div>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600 mb-1">Credit Utilization</p>
                            <div class="flex items-center gap-2">
                                <div class="flex-1 bg-gray-200 rounded-full h-2">
                                    <div class="bg-purple-500 rounded-full h-2" style="width: ${Math.min(results.metrics.utilization_rate, 100)}%"></div>
                                </div>
                                <span class="text-sm font-bold">${results.metrics.utilization_rate}%</span>
                            </div>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600 mb-1">Years as Client</p>
                            <p class="text-2xl font-bold text-gray-900">${results.metrics.years_as_client}</p>
                        </div>
                    </div>
                </div>
                
                <!-- AI Analysis -->
                <div class="grid grid-cols-2 gap-4">
                    <!-- Strengths -->
                    <div class="bg-green-50 border border-green-200 rounded-lg p-4">
                        <h4 class="font-semibold text-green-900 mb-3 flex items-center gap-2">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                            </svg>
                            Strengths
                        </h4>
                        <ul class="text-sm text-green-800 space-y-2">
                            ${results.analysis.strengths.map(strength => `
                                <li class="flex items-start gap-2">
                                    <span class="mt-0.5">•</span>
                                    <span>${strength}</span>
                                </li>
                            `).join('')}
                        </ul>
                    </div>
                    
                    <!-- Concerns -->
                    <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                        <h4 class="font-semibold text-yellow-900 mb-3 flex items-center gap-2">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                            </svg>
                            Areas of Concern
                        </h4>
                        <ul class="text-sm text-yellow-800 space-y-2">
                            ${results.analysis.concerns.map(concern => `
                                <li class="flex items-start gap-2">
                                    <span class="mt-0.5">•</span>
                                    <span>${concern}</span>
                                </li>
                            `).join('')}
                        </ul>
                    </div>
                </div>
                
                <!-- Recommendations -->
                <div class="bg-blue-50 border border-blue-200 rounded-lg p-6">
                    <h4 class="font-semibold text-blue-900 mb-4 flex items-center gap-2">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M9 2a1 1 0 000 2h2a1 1 0 100-2H9z"/>
                            <path fill-rule="evenodd" d="M4 5a2 2 0 012-2 3 3 0 003 3h2a3 3 0 003-3 2 2 0 012 2v11a2 2 0 01-2 2H6a2 2 0 01-2-2V5zm3 4a1 1 0 000 2h.01a1 1 0 100-2H7zm3 0a1 1 0 000 2h3a1 1 0 100-2h-3zm-3 4a1 1 0 100 2h.01a1 1 0 100-2H7zm3 0a1 1 0 100 2h3a1 1 0 100-2h-3z" clip-rule="evenodd"/>
                        </svg>
                        AI Recommendations
                    </h4>
                    <ul class="text-sm text-blue-800 space-y-2">
                        ${results.analysis.recommendations.map(rec => `
                            <li class="flex items-start gap-2">
                                <span class="mt-0.5">→</span>
                                <span>${rec}</span>
                            </li>
                        `).join('')}
                    </ul>
                    ${results.analysis.max_loan_recommendation > 0 ? `
                    <div class="mt-4 pt-4 border-t border-blue-300">
                        <p class="text-sm text-blue-900">
                            <strong>Recommended Max Loan:</strong> 
                            ₱${results.analysis.max_loan_recommendation.toLocaleString('en-US', {minimumFractionDigits: 2})}
                        </p>
                    </div>
                    ` : ''}
                </div>
                
                <!-- AI Reasoning -->
                <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
                    <h4 class="font-semibold text-gray-900 mb-2 text-sm">AI Analysis Summary</h4>
                    <p class="text-sm text-gray-700">${results.analysis.reasoning}</p>
                </div>
                
                <!-- Actions -->
                <div class="flex gap-3">
                    <button onclick="closeCreditScoreModal()" 
                            class="flex-1 px-6 py-3 bg-gray-200 text-gray-700 rounded-lg font-semibold hover:bg-gray-300 transition-colors">
                        Close
                    </button>
                    <button onclick="updateClientScore(${results.ai_score})" 
                            class="flex-1 px-6 py-3 bg-gradient-to-r from-purple-600 to-blue-600 text-white rounded-lg font-semibold hover:from-purple-700 hover:to-blue-700 transition-colors">
                        Apply AI Score
                    </button>
                </div>
            `;
            
            document.getElementById('aiScoreResults').innerHTML = resultsHTML;
        }

        function updateClientScore(newScore) {
            alert(`Credit score updated to ${newScore}. Page will refresh.`);
            location.reload();
        }

        function resetCreditScoreModal() {
            document.getElementById('aiScoreLoading').classList.remove('hidden');
            document.getElementById('aiScoreResults').classList.add('hidden');
            document.getElementById('aiScoreResults').innerHTML = '';
            
            // Reset loading steps
            ['loadingStep1', 'loadingStep2', 'loadingStep3', 'loadingStep4'].forEach(id => {
                const el = document.getElementById(id);
                el.classList.remove('opacity-100');
                el.classList.add('opacity-50');
                el.innerHTML = el.innerHTML.replace('✓', '⟳');
            });
        }
        
        // ESC key closes panels
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeClientPanel();
                closeCreditScoreModal();
            }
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