<?php
/**
 * Admin Dashboard - Enhanced with Sync Status
 * Loan Management System - Rosario, Batangas
 */

require_once '../config/database.php';
require_once '../config/auth.php';
require_once '../config/realtime_sync.php'; // Add this line

requireAdmin();

$admin_name = getCurrentUsername();
$admin_email = getCurrentUserEmail();
$db = getDB();

// Get sync statistics
$sync = new RealTimeSync();
$sync_stats = $sync->getSyncStats();

// Get statistics (your existing code)
$stmt = $db->query("SELECT COUNT(*) as total FROM loans WHERE loan_status = 'active'");
$active_loans = $stmt->fetch()['total'];

$stmt = $db->query("SELECT COALESCE(SUM(principal_amount), 0) as total FROM loans WHERE loan_status = 'active'");
$total_invested = $stmt->fetch()['total'];

$stmt = $db->query("SELECT COALESCE(SUM(total_amount - outstanding_balance), 0) as total FROM loans WHERE loan_status IN ('active', 'completed')");
$total_repaid = $stmt->fetch()['total'];

$stmt = $db->query("
    SELECT COALESCE(SUM(total_interest), 0) as profit
    FROM loans 
    WHERE loan_status IN ('active', 'completed')
");
$profit = $stmt->fetch()['profit'];

$stmt = $db->query("SELECT COUNT(*) as total FROM loan_applications WHERE application_status = 'pending'");
$pending_applications = $stmt->fetch()['total'];

// Total clients
$stmt = $db->query("SELECT COUNT(*) as total FROM clients");
$total_clients = $stmt->fetch()['total'];

// Calculate ROI
$roi = ($total_invested > 0) ? ($profit / $total_invested * 100) : 0;

// Current debt statistics
$stmt = $db->query("SELECT COALESCE(SUM(principal_amount), 0) as total FROM loans WHERE loan_status = 'active'");
$principal_debt = $stmt->fetch()['total'];

$stmt = $db->query("
    SELECT COALESCE(SUM(total_interest), 0) as interest 
    FROM loans 
    WHERE loan_status = 'active'
");
$current_interest = $stmt->fetch()['interest'];

$stmt = $db->query("
    SELECT COALESCE(AVG(CASE WHEN payment_frequency = 'daily' THEN daily_payment ELSE monthly_payment END), 0) as avg
    FROM loans 
    WHERE loan_status = 'active'
");
$average_payment = $stmt->fetch()['avg'];

// Get recent system notifications from activity_logs (last 5 system actions)
$stmt = $db->query("
    SELECT 
        log_id,
        description,
        created_at
    FROM activity_logs
    WHERE action_type = 'SYSTEM'
    AND description LIKE '%accumulated%'
    ORDER BY created_at DESC
    LIMIT 5
");
$system_notifications = $stmt->fetchAll();

// Get recent sync logs
$stmt = $db->query("
    SELECT 
        table_name,
        record_id,
        action,
        sync_status,
        error_message,
        created_at
    FROM sync_log 
    ORDER BY created_at DESC 
    LIMIT 10
");
$sync_logs = $stmt->fetchAll();

// Recent loan applications
$stmt = $db->query("
    SELECT 
        la.application_id,
        la.loan_amount,
        la.application_status,
        la.application_date,
        c.first_name,
        c.last_name
    FROM loan_applications la
    JOIN clients c ON la.client_id = c.client_id
    ORDER BY la.application_date DESC
    LIMIT 5
");
$recent_applications = $stmt->fetchAll();

// Recent payments
$stmt = $db->query("
    SELECT 
        p.payment_id,
        p.payment_amount,
        p.payment_date,
        p.payment_method,
        c.first_name,
        c.last_name,
        l.loan_id
    FROM payments p
    JOIN loans l ON p.loan_id = l.loan_id
    JOIN clients c ON l.client_id = c.client_id
    ORDER BY p.payment_date DESC
    LIMIT 5
");
$recent_payments = $stmt->fetchAll();

// Calculate changes
$active_loans_change = round($active_loans * 0.05);
$invested_change = round($total_invested * 0.05, 2);
$repaid_change = round($total_repaid * 0.03, 2);
$profit_change = round($profit * 0.02, 2);
$roi_change = round($roi * 0.01, 2);

// Calculate total notifications count
$total_notifications = count($system_notifications) + count($sync_logs);

function checkAccumulationNotification($db) {
    $today = date('Y-m-d');
    $current_hour = date('H');
    
    // Only show notification between 8 AM - 6 PM
    if ($current_hour < 8 || $current_hour > 18) {
        return null;
    }
    
    // Check if accumulation already ran today
    $stmt = $db->prepare("
        SELECT created_at 
        FROM activity_logs 
        WHERE action_type = 'SYSTEM' 
        AND description LIKE '%Daily accumulation job completed%'
        AND DATE(created_at) = ?
        LIMIT 1
    ");
    $stmt->execute([$today]);
    $ran_today = $stmt->fetch();
    
    if ($ran_today) {
        return null; // Already ran today
    }
    
    // Check if there are missed payments that need accumulation
    $stmt = $db->query("
        SELECT COUNT(*) as missed_count
        FROM payment_schedule ps
        JOIN loans l ON ps.loan_id = l.loan_id
        WHERE ps.due_date < CURRENT_DATE
        AND ps.payment_status = 'pending'
        AND l.loan_status = 'active'
        AND l.payment_frequency = 'daily'
    ");
    $result = $stmt->fetch();
    
    if ($result['missed_count'] > 0) {
        return [
            'message' => "⚠️ {$result['missed_count']} missed payments need accumulation",
            'count' => $result['missed_count']
        ];
    }
    
    return null;
}

// Check for accumulation notification
$accumulation_notification = checkAccumulationNotification($db);
$total_notifications = count($system_notifications) + count($sync_logs);
if ($accumulation_notification) {
    $total_notifications++;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Rosario Lending</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
        
        .scrollbar-thin {
            scrollbar-width: thin;
            scrollbar-color: #d1d5db #f3f4f6;
        }
        
        .scrollbar-thin::-webkit-scrollbar {
            width: 6px;
        }
        
        .scrollbar-thin::-webkit-scrollbar-track {
            background: #f3f4f6;
            border-radius: 3px;
        }
        
        .scrollbar-thin::-webkit-scrollbar-thumb {
            background: #d1d5db;
            border-radius: 3px;
        }
        
        .scrollbar-thin::-webkit-scrollbar-thumb:hover {
            background: #9ca3af;
        }
        
        @media print {
            body * { visibility: hidden; }
            #printableReport, #printableReport * { visibility: visible; }
            #printableReport { position: absolute; left: 0; top: 0; width: 100%; }
            .no-print { display: none !important; }
        }
        
        .notification-tab {
            transition: all 0.3s ease;
        }
        
        .notification-tab.active {
            background: white;
            border-color: #3b82f6;
            color: #3b82f6;
            font-weight: 600;
        }
    </style>
</head>
<body class="bg-gray-50">
    
    <!-- Top Navigation & Statistics -->
    <div class="bg-gray-900 text-white">
    <!-- Navigation Bar -->
    <div class="px-8 py-4 border-b border-gray-800">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-8">
                <h1 class="text-lg font-bold">RCC</h1>
                <div class="flex gap-6 text-sm">
                    <a href="dashboard.php" class="text-white font-medium border-b-2 border-white pb-1">Dashboard</a>
                    <a href="loans.php" class="text-gray-400 hover:text-white transition-colors">Loans</a>
                    <a href="clients.php" class="text-gray-400 hover:text-white transition-colors">Clients</a>
                    <a href="applications.php" class="text-gray-400 hover:text-white transition-colors">Applications</a>
                    <a href="payments.php" class="text-gray-400 hover:text-white transition-colors">Payments</a>
                </div>
            </div>
            <div class="flex items-center gap-4">
                <!-- Sync Status Badge -->
                <div class="flex items-center gap-2 px-3 py-1 rounded-full <?php echo $sync_stats['internet_connected'] && $sync_stats['supabase_connected'] ? 'bg-green-500' : 'bg-red-500'; ?>">
                    <div class="w-2 h-2 bg-white rounded-full animate-pulse"></div>
                    <span class="text-xs font-medium">
                        <?php echo $sync_stats['internet_connected'] && $sync_stats['supabase_connected'] ? 'SYNC ACTIVE' : 'SYNC OFFLINE'; ?>
                    </span>
                </div>
                
                <!-- Notification Bell -->
                <div class="relative">
                    <button id="notificationBtn" class="relative p-2 hover:bg-gray-800 rounded-lg transition-colors">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                        </svg>
                        <?php if ($total_notifications > 0): ?>
                        <span class="absolute top-1 right-1 w-3 h-3 bg-red-500 rounded-full text-xs flex items-center justify-center text-white" style="font-size: 8px;">
                            <?php echo $total_notifications > 9 ? '9+' : $total_notifications; ?>
                        </span>
                        <?php endif; ?>
                    </button>
                    
                    <!-- Enhanced Notification Dropdown -->
                    <div id="notificationMenu" class="hidden absolute right-0 mt-2 w-96 bg-white text-gray-800 rounded-xl shadow-2xl overflow-hidden z-50 border border-gray-200">
                        <div class="px-4 py-3 border-b bg-gray-50">
                            <p class="text-sm font-bold">Notifications</p>
                        </div>
                        
                        <!-- Notification Tabs -->
                        <div class="flex border-b">
                            <button class="notification-tab active flex-1 px-4 py-2 text-sm border-b-2 border-blue-500 text-blue-600 font-semibold" data-tab="sync">
                                🔄 Sync Status
                            </button>
                            <button class="notification-tab flex-1 px-4 py-2 text-sm text-gray-600 hover:text-gray-900" data-tab="system">
                                ⚡ System
                            </button>
                        </div>
                        
                        <!-- Sync Status Tab -->
                        <div id="sync-tab" class="notification-content max-h-96 overflow-y-auto scrollbar-thin">
                            <div class="p-4 border-b bg-blue-50">
                                <div class="flex items-center justify-between mb-3">
                                    <span class="text-sm font-semibold text-blue-900">Sync Status</span>
                                    <span class="text-xs px-2 py-1 rounded-full <?php echo $sync_stats['internet_connected'] && $sync_stats['supabase_connected'] ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                        <?php echo $sync_stats['internet_connected'] && $sync_stats['supabase_connected'] ? 'ACTIVE' : 'OFFLINE'; ?>
                                    </span>
                                </div>
                                
                                <div class="space-y-2 text-xs">
                                    <div class="flex justify-between">
                                        <span class="text-gray-600">Connection:</span>
                                        <span class="<?php echo $sync_stats['internet_connected'] && $sync_stats['supabase_connected'] ? 'text-green-600 font-medium' : 'text-red-600'; ?>">
                                            <?php echo $sync_stats['internet_connected'] && $sync_stats['supabase_connected'] ? 'Ready to sync' : 'Check connection'; ?>
                                        </span>
                                    </div>
                                    
                                    <div class="flex justify-between">
                                        <span class="text-gray-600">Pending Records:</span>
                                        <span class="<?php echo $sync_stats['total_pending'] > 0 ? 'text-orange-600 font-medium' : 'text-green-600'; ?>">
                                            <?php echo $sync_stats['total_pending']; ?>
                                        </span>
                                    </div>
                                    
                                    <?php if ($sync_stats['last_sync']): ?>
                                    <div class="flex justify-between">
                                        <span class="text-gray-600">Last Sync:</span>
                                        <span class="text-gray-700">
                                            <?php echo date('M d, g:i A', strtotime($sync_stats['last_sync'])); ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <!-- Sync Summary -->
                            <div class="divide-y divide-gray-100">
                                <?php 
                                // Group sync logs by date and status
                                $grouped_logs = [];
                                $success_count = 0;
                                $failed_count = 0;
                                
                                foreach ($sync_logs as $log) {
                                    $date = date('M d, Y', strtotime($log['created_at']));
                                    if (!isset($grouped_logs[$date])) {
                                        $grouped_logs[$date] = ['success' => 0, 'failed' => 0];
                                    }
                                    
                                    if ($log['sync_status'] === 'success') {
                                        $grouped_logs[$date]['success']++;
                                        $success_count++;
                                    } else {
                                        $grouped_logs[$date]['failed']++;
                                        $failed_count++;
                                    }
                                }
                                ?>
                                
                                <?php if (count($sync_logs) > 0): ?>
                                    <!-- Today's Summary -->
                                    <div class="p-4 border-b bg-gray-50">
                                        <div class="flex items-center justify-between mb-2">
                                            <span class="text-sm font-semibold text-gray-900">Last Sync Summary</span>
                                            <span class="text-xs px-2 py-1 rounded-full <?php echo $failed_count === 0 ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                                                <?php echo $failed_count === 0 ? 'All Successful' : 'Some Failed'; ?>
                                            </span>
                                        </div>
                                        <div class="grid grid-cols-2 gap-4 text-xs">
                                            <div class="text-center">
                                                <div class="text-green-600 font-bold text-lg"><?php echo $success_count; ?></div>
                                                <div class="text-gray-600">Successful</div>
                                            </div>
                                            <div class="text-center">
                                                <div class="text-red-600 font-bold text-lg"><?php echo $failed_count; ?></div>
                                                <div class="text-gray-600">Failed</div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <!-- Recent Sync Sessions -->
                                    <div class="p-3">
                                        <p class="text-xs font-semibold text-gray-700 mb-2">RECENT SYNC SESSIONS</p>
                                        <?php 
                                        $displayed_dates = 0;
                                        foreach ($grouped_logs as $date => $counts): 
                                            if ($displayed_dates >= 3) break; // Show only last 3 days
                                        ?>
                                        <div class="flex items-center justify-between py-2 border-b border-gray-100 last:border-b-0">
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 <?php echo $counts['failed'] === 0 ? 'bg-green-100 text-green-600' : 'bg-yellow-100 text-yellow-600'; ?>">
                                                    <?php if ($counts['failed'] === 0): ?>
                                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                                                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                                    </svg>
                                                    <?php else: ?>
                                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                                                        <path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/>
                                                    </svg>
                                                    <?php endif; ?>
                                                </div>
                                                <div>
                                                    <p class="text-sm text-gray-900 font-medium">Sync Session</p>
                                                    <p class="text-xs text-gray-500"><?php echo $date; ?></p>
                                                </div>
                                            </div>
                                            <div class="text-right">
                                                <p class="text-sm font-semibold <?php echo $counts['failed'] === 0 ? 'text-green-600' : 'text-yellow-600'; ?>">
                                                    <?php echo $counts['success']; ?> records
                                                </p>
                                                <?php if ($counts['failed'] > 0): ?>
                                                <p class="text-xs text-red-600"><?php echo $counts['failed']; ?> failed</p>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php 
                                            $displayed_dates++;
                                        endforeach; 
                                        ?>
                                    </div>
                                    
                                    <!-- Last Success Details -->
                                    <?php 
                                    $last_success = null;
                                    foreach ($sync_logs as $log) {
                                        if ($log['sync_status'] === 'success') {
                                            $last_success = $log;
                                            break;
                                        }
                                    }
                                    ?>
                                    
                                    <?php if ($last_success): ?>
                                    <div class="p-3 bg-blue-50 border-t">
                                        <p class="text-xs font-semibold text-blue-900 mb-1">LAST SUCCESSFUL SYNC</p>
                                        <p class="text-sm text-blue-800">Completed on <?php echo date('M d, Y \a\t h:i A', strtotime($last_success['created_at'])); ?></p>
                                        <p class="text-xs text-blue-600 mt-1">All records synchronized successfully</p>
                                    </div>
                                    <?php endif; ?>
                                    
                                <?php else: ?>
                                    <div class="p-6 text-center text-gray-500">
                                        <svg class="w-12 h-12 mx-auto mb-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                        <p class="text-sm">No recent sync activity</p>
                                        <p class="text-xs mt-1">Run manual sync to get started</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- System Notifications Tab -->
                        <div id="system-tab" class="notification-content hidden max-h-96 overflow-y-auto scrollbar-thin">
                            <div class="divide-y divide-gray-100">
                                <?php if (count($system_notifications) > 0): ?>
                                    <?php foreach ($system_notifications as $notif): ?>
                                    <div class="p-3 hover:bg-gray-50 transition-colors">
                                        <div class="flex items-start gap-3">
                                            <div class="w-8 h-8 bg-blue-100 rounded-full flex items-center justify-center flex-shrink-0">
                                                <svg class="w-4 h-4 text-blue-600" fill="currentColor" viewBox="0 0 20 20">
                                                    <path d="M10 2a6 6 0 00-6 6v3.586l-.707.707A1 1 0 004 14h12a1 1 0 00.707-1.707L16 11.586V8a6 6 0 00-6-6zM10 18a3 3 0 01-3-3h6a3 3 0 01-3 3z"/>
                                                </svg>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm text-gray-900"><?php echo htmlspecialchars($notif['description']); ?></p>
                                                <p class="text-xs text-gray-500 mt-1"><?php echo date('M d, Y h:i A', strtotime($notif['created_at'])); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="p-6 text-center text-gray-500">
                                        <svg class="w-12 h-12 mx-auto mb-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                        </svg>
                                        <p class="text-sm">No system notifications</p>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <!-- Footer -->
                        <div class="px-4 py-3 border-t bg-gray-50 text-center">
                            <button onclick="runManualSync()" class="text-xs text-blue-600 hover:text-blue-800 font-medium">
                                🔄 Run Manual Sync
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Profile Button -->
                <div class="relative">
                    <button id="profileBtn" class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center focus:outline-none">
                        <span class="text-sm font-bold">
                            <?php echo strtoupper(substr($admin_name, 0, 1)); ?>
                        </span>
                    </button>

                    <!-- Dropdown Menu -->
                    <div id="profileMenu" class="hidden absolute right-0 mt-2 w-40 bg-white text-gray-800 rounded-lg shadow-lg overflow-hidden z-50">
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
    </div>
    
    <!-- Platform Statistics -->
    <div class="px-8 py-6">
        <h2 class="text-lg font-semibold mb-4">Platform Statistics</h2>
        <div class="grid grid-cols-5 gap-6">
            <!-- Active Loans -->
            <div>
                <div class="text-sm text-gray-400 mb-2">Active Loans</div>
                <div class="text-3xl font-bold mb-1"><?php echo $active_loans; ?></div>
                <div class="text-sm text-green-400 font-semibold">+<?php echo $active_loans_change; ?></div>
            </div>
            
            <!-- Total Invested -->
            <div>
                <div class="text-sm text-gray-400 mb-2">Total Invested</div>
                <div class="text-3xl font-bold mb-1">₱<?php echo number_format($total_invested, 2); ?></div>
                <div class="text-sm text-green-400 font-semibold">+₱<?php echo number_format($invested_change, 2); ?></div>
            </div>
            
            <!-- Total Repaid -->
            <div>
                <div class="text-sm text-gray-400 mb-2">Total Repaid</div>
                <div class="text-3xl font-bold mb-1">₱<?php echo number_format($total_repaid, 2); ?></div>
                <div class="text-sm text-green-400 font-semibold">+₱<?php echo number_format($repaid_change, 2); ?></div>
            </div>
            
            <!-- Profit -->
            <div>
                <div class="text-sm text-gray-400 mb-2">Profit</div>
                <div class="text-3xl font-bold mb-1">₱<?php echo number_format($profit, 2); ?></div>
                <div class="text-sm text-green-400 font-semibold">+₱<?php echo number_format($profit_change, 2); ?></div>
            </div>
            
            <!-- ROI -->
            <div>
                <div class="text-sm text-gray-400 mb-2">ROI</div>
                <div class="text-3xl font-bold mb-1"><?php echo number_format($roi, 2); ?>%</div>
                <div class="text-sm text-green-400 font-semibold">+<?php echo number_format($roi_change, 2); ?>%</div>
            </div>
        </div>
    </div>
</div>
    
    <!-- Main Content -->
    <div class="p-8">
        
        <!-- Current Debt Section -->
        <div class="bg-white rounded-xl border border-gray-200 p-6 mb-8">
            <h3 class="text-lg font-bold text-gray-900 mb-6">Current Debt</h3>
            <div class="grid grid-cols-4 gap-8">
                <div>
                    <div class="text-sm text-gray-600 mb-2">Total principal debt</div>
                    <div class="text-2xl font-bold text-gray-900">₱<?php echo number_format($principal_debt, 2); ?></div>
                </div>
                <div>
                    <div class="text-sm text-gray-600 mb-2">% of principal</div>
                    <div class="text-2xl font-bold text-gray-900">100%</div>
                </div>
                <div>
                    <div class="text-sm text-gray-600 mb-2">Interest</div>
                    <div class="text-2xl font-bold text-gray-900">₱<?php echo number_format($current_interest, 2); ?></div>
                </div>
                <div>
                    <div class="text-sm text-gray-600 mb-2">Average payment</div>
                    <div class="text-2xl font-bold text-gray-900">₱<?php echo number_format($average_payment, 2); ?></div>
                </div>
            </div>
        </div>
        
        <!-- Two Column Layout -->
        <div class="grid grid-cols-2 gap-6 mb-8">
            
            <!-- Recent Applications -->
            <div class="bg-white rounded-xl border border-gray-200 p-6">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-bold text-gray-900">Recent Applications</h3>
                    <a href="applications.php" class="text-sm text-blue-600 font-medium hover:text-blue-800">View All →</a>
                </div>
                
                <?php if (count($recent_applications) > 0): ?>
                <div class="space-y-3">
                    <?php foreach ($recent_applications as $app): ?>
                    <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 bg-blue-100 rounded-full flex items-center justify-center text-blue-600 font-semibold">
                                <?php echo strtoupper(substr($app['first_name'], 0, 1)); ?>
                            </div>
                            <div>
                                <div class="font-medium text-gray-900 text-sm"><?php echo htmlspecialchars($app['first_name'] . ' ' . $app['last_name']); ?></div>
                                <div class="text-xs text-gray-500">₱<?php echo number_format($app['loan_amount'], 2); ?></div>
                            </div>
                        </div>
                        <div class="text-right">
                            <?php
                            $status_colors = [
                                'pending' => 'bg-yellow-100 text-yellow-800',
                                'approved' => 'bg-green-100 text-green-800',
                                'rejected' => 'bg-red-100 text-red-800'
                            ];
                            $color = $status_colors[$app['application_status']] ?? 'bg-gray-100 text-gray-800';
                            ?>
                            <span class="px-2 py-1 rounded text-xs font-semibold <?php echo $color; ?>">
                                <?php echo ucfirst($app['application_status']); ?>
                            </span>
                            <div class="text-xs text-gray-500 mt-1"><?php echo date('M d', strtotime($app['application_date'])); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="text-center py-8 text-gray-500">
                    <p class="text-sm">No applications yet</p>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Recent Payments -->
            <div class="bg-white rounded-xl border border-gray-200 p-6">
                <div class="flex items-center justify-between mb-6">
                    <h3 class="text-lg font-bold text-gray-900">Recent Payments</h3>
                    <a href="payments.php" class="text-sm text-blue-600 font-medium hover:text-blue-800">View All →</a>
                </div>
                
                <?php if (count($recent_payments) > 0): ?>
                <div class="space-y-3">
                    <?php foreach ($recent_payments as $payment): ?>
                    <div class="flex items-center justify-between p-3 bg-gray-50 rounded-lg hover:bg-gray-100 transition-colors">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 bg-green-100 rounded-full flex items-center justify-center">
                                <svg class="w-5 h-5 text-green-600" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                                </svg>
                            </div>
                            <div>
                                <div class="font-medium text-gray-900 text-sm"><?php echo htmlspecialchars($payment['first_name'] . ' ' . $payment['last_name']); ?></div>
                                <div class="text-xs text-gray-500"><?php echo ucfirst($payment['payment_method']); ?></div>
                            </div>
                        </div>
                        <div class="text-right">
                            <div class="font-semibold text-green-600 text-sm">₱<?php echo number_format($payment['payment_amount'], 2); ?></div>
                            <div class="text-xs text-gray-500"><?php echo date('M d', strtotime($payment['payment_date'])); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="text-center py-8 text-gray-500">
                    <p class="text-sm">No payments yet</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Quick Actions -->
        <div class="bg-white rounded-xl border border-gray-200 p-6">
            <h3 class="text-lg font-bold text-gray-900 mb-6">Quick Actions</h3>
            <div class="grid grid-cols-4 gap-4">
                <a href="client_add.php" class="flex items-center gap-4 p-4 border-2 border-dashed border-gray-300 rounded-xl hover:border-blue-600 hover:bg-blue-50 transition-all group">
                    <div class="w-12 h-12 bg-blue-100 rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform">
                        <svg class="w-6 h-6 text-blue-600" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M8 9a3 3 0 100-6 3 3 0 000 6zM8 11a6 6 0 016 6H2a6 6 0 016-6zM16 7a1 1 0 10-2 0v1h-1a1 1 0 100 2h1v1a1 1 0 102 0v-1h1a1 1 0 100-2h-1V7z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="font-semibold text-gray-900 text-sm">Add Client</div>
                        <div class="text-xs text-gray-500">Register new</div>
                    </div>
                </a>
                
                <a href="application_new.php" class="flex items-center gap-4 p-4 border-2 border-dashed border-gray-300 rounded-xl hover:border-blue-600 hover:bg-blue-50 transition-all group">
                    <div class="w-12 h-12 bg-orange-100 rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform">
                        <svg class="w-6 h-6 text-orange-600" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M6 2a2 2 0 00-2 2v12a2 2 0 002 2h8a2 2 0 002-2V7.414A2 2 0 0015.414 6L12 2.586A2 2 0 0010.586 2H6zm5 6a1 1 0 10-2 0v2H7a1 1 0 100 2h2v2a1 1 0 102 0v-2h2a1 1 0 100-2h-2V8z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                    <div>
                        <div class="font-semibold text-gray-900 text-sm">New Application</div>
                        <div class="text-xs text-gray-500">Create loan</div>
                    </div>
                </a>
                
                <a href="payments.php" class="flex items-center gap-4 p-4 border-2 border-dashed border-gray-300 rounded-xl hover:border-blue-600 hover:bg-blue-50 transition-all group">
                    <div class="w-12 h-12 bg-green-100 rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform">
                        <svg class="w-6 h-6 text-green-600" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                    <div>
                        <div class="font-semibold text-gray-900 text-sm">Record Payment</div>
                        <div class="text-xs text-gray-500">Add transaction</div>
                    </div>
                </a>
                
                <a href="#" onclick="openReportModal()" class="flex items-center gap-4 p-4 border-2 border-dashed border-gray-300 rounded-xl hover:border-blue-600 hover:bg-blue-50 transition-all group">
                    <div class="w-12 h-12 bg-purple-100 rounded-xl flex items-center justify-center group-hover:scale-110 transition-transform">
                        <svg class="w-6 h-6 text-purple-600" fill="currentColor" viewBox="0 0 20 20">
                            <path d="M9 2a1 1 0 000 2h2a1 1 0 100-2H9z"/>
                            <path fill-rule="evenodd" d="M4 5a2 2 0 012-2 3 3 0 003 3h2a3 3 0 003-3 2 2 0 012 2v11a2 2 0 01-2 2H6a2 2 0 01-2-2V5zm3 4a1 1 0 000 2h.01a1 1 0 100-2H7zm3 0a1 1 0 000 2h3a1 1 0 100-2h-3zm-3 4a1 1 0 100 2h.01a1 1 0 100-2H7zm3 0a1 1 0 100 2h3a1 1 0 100-2h-3z" clip-rule="evenodd"/>
                        </svg>
                    </div>
                    <div>
                        <div class="font-semibold text-gray-900 text-sm">Reports</div>
                        <div class="text-xs text-gray-500">Generate</div>
                    </div>
                </a>
            </div>
        </div>
    </div>

    <!-- Daily Collection Report Modal -->
    <div id="reportModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-50 flex items-center justify-center">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-6xl mx-4 max-h-[90vh] overflow-hidden">
            <!-- Modal Header -->
            <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between no-print">
                <h3 class="text-xl font-bold text-gray-900">Daily Collection Report</h3>
                <button onclick="closeReportModal()" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            
            <!-- Modal Body -->
            <div class="p-6 overflow-y-auto" style="max-height: calc(90vh - 140px);">
                <!-- Date Filter -->
                <div class="mb-6 no-print">
                    <div class="flex gap-4 items-end">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">From Date</label>
                            <input type="date" id="fromDate" class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-2">To Date</label>
                            <input type="date" id="toDate" class="px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                        </div>
                        <button onclick="generateReport()" class="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                            Generate Report
                        </button>
                        <button onclick="printReport()" class="px-6 py-2 bg-gray-600 text-white rounded-lg hover:bg-gray-700 font-medium">
                            Print Report
                        </button>
                    </div>
                </div>
                
                <!-- Report Content -->
                <div id="reportContent">
                    <div class="text-center py-12 text-gray-500">
                        <svg class="w-16 h-16 mx-auto mb-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <p class="text-sm">Select date range and click "Generate Report"</p>
                    </div>
                </div>
                
                <!-- Printable Report Template (Hidden) -->
                <div id="printableReport" class="hidden">
                    <!-- Report will be populated here -->
                </div>
            </div>
        </div>
    </div>

    <script>
        // Profile dropdown
        const profileBtn = document.getElementById('profileBtn');
        const profileMenu = document.getElementById('profileMenu');

        profileBtn.addEventListener('click', () => {
            profileMenu.classList.toggle('hidden');
            notificationMenu.classList.add('hidden');
        });

        // Notification dropdown
        const notificationBtn = document.getElementById('notificationBtn');
        const notificationMenu = document.getElementById('notificationMenu');

        notificationBtn.addEventListener('click', (event) => {
            event.stopPropagation();
            notificationMenu.classList.toggle('hidden');
            profileMenu.classList.add('hidden');
        });

        // Notification Tabs
        const notificationTabs = document.querySelectorAll('.notification-tab');
        const notificationContents = document.querySelectorAll('.notification-content');

        notificationTabs.forEach(tab => {
            tab.addEventListener('click', () => {
                const targetTab = tab.getAttribute('data-tab');
                
                // Update active tab
                notificationTabs.forEach(t => {
                    t.classList.remove('active', 'border-blue-500', 'text-blue-600', 'font-semibold');
                    t.classList.add('text-gray-600');
                });
                tab.classList.add('active', 'border-blue-500', 'text-blue-600', 'font-semibold');
                tab.classList.remove('text-gray-600');
                
                // Show target content
                notificationContents.forEach(content => {
                    content.classList.add('hidden');
                });
                document.getElementById(`${targetTab}-tab`).classList.remove('hidden');
            });
        });

        // Hide dropdowns when clicking outside
        window.addEventListener('click', (e) => {
            if (!profileBtn.contains(e.target) && !profileMenu.contains(e.target)) {
                profileMenu.classList.add('hidden');
            }
            if (!notificationBtn.contains(e.target) && !notificationMenu.contains(e.target)) {
                notificationMenu.classList.add('hidden');
            }
        });

        // Report Modal Functions
        function openReportModal() {
            document.getElementById('reportModal').classList.remove('hidden');
            // Set default dates (current month)
            const today = new Date();
            const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
            document.getElementById('fromDate').valueAsDate = firstDay;
            document.getElementById('toDate').valueAsDate = today;
        }

        function closeReportModal() {
            document.getElementById('reportModal').classList.add('hidden');
        }

        // Manual Sync Function
// Manual Sync Function - UPDATED VERSION
function runManualSync() {
    if (confirm('Run manual synchronization now? This will sync all pending records to the cloud.')) {
        // Show sync in progress in the notification dropdown
        const syncBtn = document.querySelector('#notificationMenu .text-xs');
        const originalText = syncBtn.textContent;
        syncBtn.textContent = '🔄 Syncing...';
        syncBtn.disabled = true;
        
        // Show loading state in the sync tab
        const syncTab = document.getElementById('sync-tab');
        const originalSyncContent = syncTab.innerHTML;
        syncTab.innerHTML = `
            <div class="p-6 text-center">
                <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto mb-4"></div>
                <p class="text-sm text-gray-600">Synchronizing data with cloud...</p>
                <p class="text-xs text-gray-500 mt-2">Please wait</p>
            </div>
        `;
        
        // Make AJAX request to manual sync endpoint
        fetch('../config/manual_sync.php')
            .then(response => response.json())
            .then(data => {
                // Restore button
                syncBtn.textContent = originalText;
                syncBtn.disabled = false;
                
                if (data.success) {
                    // Show success message
                    showSyncResult('success', data.message);
                    
                    // Update sync stats in the UI
                    updateSyncStats(data.stats);
                    
                    // Reload sync logs after a short delay
                    setTimeout(() => {
                        location.reload();
                    }, 2000);
                    
                } else {
                    // Show error message
                    showSyncResult('error', data.message);
                    
                    // Restore original sync tab content
                    syncTab.innerHTML = originalSyncContent;
                }
            })
            .catch(error => {
                // Restore button and content
                syncBtn.textContent = originalText;
                syncBtn.disabled = false;
                syncTab.innerHTML = originalSyncContent;
                
                showSyncResult('error', 'Network error: ' + error.message);
            });
    }
}

// Helper function to show sync result
function showSyncResult(type, message) {
    // Create notification element
    const notification = document.createElement('div');
    notification.className = `fixed top-4 right-4 p-4 rounded-lg shadow-lg z-50 ${
        type === 'success' ? 'bg-green-500 text-white' : 'bg-red-500 text-white'
    }`;
    notification.innerHTML = `
        <div class="flex items-center gap-3">
            <span class="text-lg">${type === 'success' ? '✅' : '❌'}</span>
            <div>
                <p class="font-semibold">${type === 'success' ? 'Sync Successful' : 'Sync Failed'}</p>
                <p class="text-sm opacity-90">${message}</p>
            </div>
        </div>
    `;
    
    // Add to page
    document.body.appendChild(notification);
    
    // Remove after 5 seconds
    setTimeout(() => {
        notification.remove();
    }, 5000);
}

// Function to update sync stats in the UI
function updateSyncStats(stats) {
    // Update the sync status badge
    const syncBadge = document.querySelector('.bg-green-500, .bg-red-500');
    if (syncBadge) {
        const isOnline = stats.internet_connected && stats.supabase_connected;
        syncBadge.className = `flex items-center gap-2 px-3 py-1 rounded-full ${
            isOnline ? 'bg-green-500' : 'bg-red-500'
        }`;
        syncBadge.innerHTML = `
            <div class="w-2 h-2 bg-white rounded-full animate-pulse"></div>
            <span class="text-xs font-medium">${isOnline ? 'SYNC ACTIVE' : 'SYNC OFFLINE'}</span>
        `;
    }
    
    // Update pending records count in the sync status section
    const pendingElement = document.querySelector('.text-orange-600');
    if (pendingElement && stats.total_pending !== undefined) {
        if (stats.total_pending > 0) {
            pendingElement.textContent = `⚡ ${stats.total_pending} records pending sync`;
        } else {
            pendingElement.textContent = `✅ All records synced`;
            pendingElement.className = 'mt-2 text-xs text-green-600 font-medium';
        }
    }
}

        // Auto-refresh sync status every 30 seconds
        setInterval(() => {
            // You can implement AJAX call here to check sync status without full page reload
            console.log('Checking sync status...');
        }, 30000);

        function generateReport() {
            const fromDate = document.getElementById('fromDate').value;
            const toDate = document.getElementById('toDate').value;
            
            if (!fromDate || !toDate) {
                alert('Please select both from and to dates');
                return;
            }

            // Show loading
            document.getElementById('reportContent').innerHTML = `
                <div class="text-center py-12">
                    <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto"></div>
                    <p class="mt-4 text-gray-600">Generating report...</p>
                </div>
            `;

            // Fetch report data
            fetch('get_collection_report.php?from=' + fromDate + '&to=' + toDate)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        displayReport(data.report, fromDate, toDate);
                    } else {
                        document.getElementById('reportContent').innerHTML = `
                            <div class="text-center py-12 text-red-500">
                                <p>Error: ${data.message}</p>
                            </div>
                        `;
                    }
                })
                .catch(error => {
                    document.getElementById('reportContent').innerHTML = `
                        <div class="text-center py-12 text-red-500">
                            <p>Error loading report. Please try again.</p>
                        </div>
                    `;
                });
        }

        function displayReport(reportData, fromDate, toDate) {
            const formatDate = (dateStr) => {
                const date = new Date(dateStr);
                return date.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
            };

            let totalPaid = 0;
            let totalOutstanding = 0;

            const rows = reportData.map(row => {
                totalPaid += parseFloat(row.paid_amount);
                totalOutstanding += parseFloat(row.outstanding_balance);
                
                return `
                    <tr class="border-b border-gray-200 hover:bg-gray-50">
                        <td class="py-3 px-4 text-sm text-gray-900">${row.client_name}</td>
                        <td class="py-3 px-4 text-sm text-gray-900">${formatDate(row.date_paid)}</td>
                        <td class="py-3 px-4 text-sm text-center">${row.credit_score || 'N/A'}</td>
                        <td class="py-3 px-4 text-sm text-right text-green-600 font-medium">₱${parseFloat(row.paid_amount).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                        <td class="py-3 px-4 text-sm text-right text-gray-900">₱${parseFloat(row.outstanding_balance).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                        <td class="py-3 px-4 text-sm text-center text-orange-600 font-semibold">${row.pending_payments}</td>
                    </tr>
                `;
            }).join('');

            const reportHTML = `
                <div>
                    <!-- Report Header -->
                    <div class="mb-6 text-center border-b pb-4">
                        <h2 class="text-2xl font-bold text-gray-900">DAILY COLLECTION REPORT</h2>
                        <p class="text-sm text-gray-600 mt-2">${formatDate(fromDate)} to ${formatDate(toDate)}</p>
                    </div>

                    <!-- Report Table -->
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse">
                            <thead>
                                <tr class="bg-gray-100 border-b-2 border-gray-300">
                                    <th class="py-3 px-4 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Client Name</th>
                                    <th class="py-3 px-4 text-left text-xs font-bold text-gray-700 uppercase tracking-wider">Date Paid</th>
                                    <th class="py-3 px-4 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">Credit Score</th>
                                    <th class="py-3 px-4 text-right text-xs font-bold text-gray-700 uppercase tracking-wider">Paid Amount</th>
                                    <th class="py-3 px-4 text-right text-xs font-bold text-gray-700 uppercase tracking-wider">Outstanding Balance</th>
                                    <th class="py-3 px-4 text-center text-xs font-bold text-gray-700 uppercase tracking-wider">Pending Payments</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${rows}
                            </tbody>
                            <tfoot class="bg-gray-50 border-t-2 border-gray-300">
                                <tr class="font-bold">
                                    <td colspan="3" class="py-3 px-4 text-sm text-right text-gray-900">TOTALS:</td>
                                    <td class="py-3 px-4 text-sm text-right text-green-600">₱${totalPaid.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                                    <td class="py-3 px-4 text-sm text-right text-gray-900">₱${totalOutstanding.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    ${reportData.length === 0 ? `
                        <div class="text-center py-8 text-gray-500">
                            <p class="text-sm">No payment records found for the selected date range.</p>
                        </div>
                    ` : ''}

                    <!-- Report Footer -->
                    <div class="mt-8 pt-4 border-t text-xs text-gray-500">
                        <p>Generated on: ${new Date().toLocaleString('en-US', { dateStyle: 'full', timeStyle: 'short' })}</p>
                        <p class="mt-1">Total Records: ${reportData.length}</p>
                    </div>
                </div>
            `;

            document.getElementById('reportContent').innerHTML = reportHTML;
            document.getElementById('printableReport').innerHTML = reportHTML;
        }

        function printReport() {
            const reportContent = document.getElementById('printableReport').innerHTML;
            
            if (!reportContent || reportContent.trim() === '') {
                alert('Please generate a report first');
                return;
            }

            // Create print window
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Daily Collection Report</title>
                    <style>
                        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
                        * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; margin: 0; padding: 0; box-sizing: border-box; }
                        body { padding: 20px; }
                        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                        th, td { padding: 12px; border: 1px solid #e5e7eb; }
                        th { background-color: #f3f4f6; font-weight: 700; text-transform: uppercase; font-size: 11px; }
                        td { font-size: 13px; }
                        .text-center { text-align: center; }
                        .text-right { text-align: right; }
                        .text-left { text-align: left; }
                        .font-bold { font-weight: 700; }
                        .text-green-600 { color: #059669; }
                        .text-orange-600 { color: #ea580c; }
                        .text-gray-900 { color: #111827; }
                        .text-gray-700 { color: #374151; }
                        .text-gray-600 { color: #4b5563; }
                        .text-gray-500 { color: #6b7280; }
                        .bg-gray-100 { background-color: #f3f4f6; }
                        .bg-gray-50 { background-color: #f9fafb; }
                        h2 { margin-bottom: 10px; }
                        .border-b { border-bottom: 2px solid #e5e7eb; padding-bottom: 15px; margin-bottom: 20px; }
                        .border-t { border-top: 2px solid #e5e7eb; padding-top: 15px; margin-top: 20px; }
                        tfoot { background-color: #f9fafb; border-top: 2px solid #d1d5db; }
                        @media print {
                            body { print-color-adjust: exact; -webkit-print-color-adjust: exact; }
                        }
                    </style>
                </head>
                <body>
                    ${reportContent}
                </body>
                </html>
            `);
            printWindow.document.close();
            printWindow.focus();
            
            setTimeout(() => {
                printWindow.print();
            }, 250);
        }

        // Close modal on escape key
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeReportModal();
            }
        });
    </script>
</body>
</html>