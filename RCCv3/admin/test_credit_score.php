<?php
/**
 * Test Credit Score Calculator
 * Rosario Community Credit - Loan Management System
 */

require_once '../config/database.php';
require_once '../config/auth.php';

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();

// Include the credit score calculator
require_once 'credit_score_calculator.php';

$test_results = [];
$selected_client = null;

// Handle test calculation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_calculate'])) {
    $client_id = $_POST['client_id'];
    
    try {
        $calculator = new CreditScoreCalculator($db);
        $new_score = $calculator->calculateCreditScore($client_id);
        
        // Get the client details
        $stmt = $db->prepare("SELECT * FROM clients WHERE client_id = ?");
        $stmt->execute([$client_id]);
        $selected_client = $stmt->fetch();
        
        // Get latest score history
        $stmt = $db->prepare("
            SELECT * FROM credit_score_history 
            WHERE client_id = ? 
            ORDER BY calculation_date DESC 
            LIMIT 1
        ");
        $stmt->execute([$client_id]);
        $latest_score = $stmt->fetch();
        
        $test_results = [
            'success' => true,
            'client' => $selected_client,
            'score' => $latest_score
        ];
        
    } catch (Exception $e) {
        $test_results = [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

// Get all clients for dropdown
$stmt = $db->query("
    SELECT client_id, first_name, last_name, credit_score 
    FROM clients 
    ORDER BY last_name, first_name
");
$clients = $stmt->fetchAll();

// Get recent score calculations
$stmt = $db->query("
    SELECT 
        csh.*,
        c.first_name,
        c.last_name
    FROM credit_score_history csh
    JOIN clients c ON csh.client_id = c.client_id
    ORDER BY calculation_date DESC
    LIMIT 10
");
$recent_calculations = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Credit Score AI - RCC</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                        <a href="clients.php" class="text-gray-400 hover:text-white transition-colors">Clients</a>
                        <a href="test_credit_score.php" class="text-white font-medium">Test Credit Score</a>
                    </div>
                </div>
                <div class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center">
                    <span class="text-sm font-bold"><?php echo strtoupper(substr($admin_name, 0, 1)); ?></span>
                </div>
            </div>
        </div>
    </nav>
    
    <div class="max-w-7xl mx-auto p-8">
        
        <!-- Header -->
        <div class="mb-8">
            <h1 class="text-3xl font-bold text-gray-900 mb-2">Credit Score AI - Testing Lab</h1>
            <p class="text-gray-600">Test the AI credit scoring algorithm and see component breakdown</p>
        </div>
        
        <!-- Test Calculator Card -->
        <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
            <h2 class="text-xl font-bold text-gray-900 mb-4">Calculate Credit Score</h2>
            
            <form method="POST" class="max-w-2xl">
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Select Client</label>
                    <select name="client_id" required class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                        <option value="">-- Choose a client --</option>
                        <?php foreach ($clients as $client): ?>
                        <option value="<?php echo $client['client_id']; ?>">
                            <?php echo htmlspecialchars($client['first_name'] . ' ' . $client['last_name']); ?> 
                            (Current Score: <?php echo $client['credit_score']; ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <button type="submit" name="test_calculate" class="px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-semibold flex items-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                    </svg>
                    Calculate Credit Score
                </button>
            </form>
        </div>
        
        <!-- Test Results -->
        <?php if (!empty($test_results)): ?>
        <div class="mb-6">
            <?php if ($test_results['success']): ?>
            
            <!-- Success Result -->
            <div class="bg-green-50 border border-green-200 rounded-xl p-6 mb-6">
                <div class="flex items-center gap-3 mb-4">
                    <svg class="w-6 h-6 text-green-600" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                    </svg>
                    <h3 class="text-lg font-bold text-green-900">Credit Score Calculated Successfully!</h3>
                </div>
                <p class="text-green-700">
                    Client: <strong><?php echo htmlspecialchars($test_results['client']['first_name'] . ' ' . $test_results['client']['last_name']); ?></strong>
                </p>
            </div>
            
            <!-- Score Display -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                
                <!-- Score Card -->
                <div class="bg-gradient-to-br from-blue-500 to-blue-600 rounded-xl p-8 text-white">
                    <div class="flex items-center justify-between mb-6">
                        <div>
                            <p class="text-sm opacity-90 mb-1">Credit Score</p>
                            <p class="text-5xl font-bold"><?php echo $test_results['score']['new_score']; ?></p>
                        </div>
                        <div class="w-20 h-20 bg-white bg-opacity-20 rounded-full flex items-center justify-center">
                            <svg class="w-10 h-10" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M2 11a1 1 0 011-1h2a1 1 0 011 1v5a1 1 0 01-1 1H3a1 1 0 01-1-1v-5zM8 7a1 1 0 011-1h2a1 1 0 011 1v9a1 1 0 01-1 1H9a1 1 0 01-1-1V7zM14 4a1 1 0 011-1h2a1 1 0 011 1v12a1 1 0 01-1 1h-2a1 1 0 01-1-1V4z"/>
                            </svg>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4 pt-6 border-t border-white border-opacity-20">
                        <div>
                            <p class="text-xs opacity-75 mb-1">Previous Score</p>
                            <p class="text-2xl font-bold"><?php echo $test_results['score']['old_score'] ?? 'N/A'; ?></p>
                        </div>
                        <div>
                            <p class="text-xs opacity-75 mb-1">Change</p>
                            <p class="text-2xl font-bold flex items-center gap-1">
                                <?php 
                                $change = $test_results['score']['change_amount'];
                                if ($change > 0) {
                                    echo '<span class="text-green-300">+' . $change . '</span>';
                                } elseif ($change < 0) {
                                    echo '<span class="text-red-300">' . $change . '</span>';
                                } else {
                                    echo '<span class="text-gray-200">0</span>';
                                }
                                ?>
                            </p>
                        </div>
                    </div>
                </div>
                
                <!-- Score Rating -->
                <div class="bg-white rounded-xl border border-gray-200 p-6">
                    <h3 class="font-bold text-gray-900 mb-4">Score Rating</h3>
                    <?php 
                    $score = $test_results['score']['new_score'];
                    if ($score >= 800) {
                        $rating = 'Excellent';
                        $color = 'emerald';
                        $description = 'Outstanding credit. Eligible for best rates.';
                    } elseif ($score >= 700) {
                        $rating = 'Very Good';
                        $color = 'green';
                        $description = 'Above average. Eligible for most loans.';
                    } elseif ($score >= 650) {
                        $rating = 'Good';
                        $color = 'blue';
                        $description = 'Good credit. May need collateral.';
                    } elseif ($score >= 600) {
                        $rating = 'Fair';
                        $color = 'yellow';
                        $description = 'Fair credit. Higher interest rates.';
                    } elseif ($score >= 550) {
                        $rating = 'Poor';
                        $color = 'orange';
                        $description = 'Poor credit. Limited loan options.';
                    } else {
                        $rating = 'Very Poor';
                        $color = 'red';
                        $description = 'Very poor credit. Approval unlikely.';
                    }
                    ?>
                    <div class="mb-4">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-2xl font-bold text-<?php echo $color; ?>-600"><?php echo $rating; ?></span>
                            <span class="px-3 py-1 bg-<?php echo $color; ?>-100 text-<?php echo $color; ?>-700 rounded-full text-sm font-semibold">
                                <?php echo $score; ?>/900
                            </span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-3">
                            <div class="bg-<?php echo $color; ?>-600 h-3 rounded-full" style="width: <?php echo ($score / 900) * 100; ?>%"></div>
                        </div>
                    </div>
                    <p class="text-sm text-gray-600"><?php echo $description; ?></p>
                    
                    <div class="mt-6 pt-6 border-t border-gray-200">
                        <h4 class="font-semibold text-gray-900 mb-3">Calculation Details</h4>
                        <div class="space-y-2 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Method:</span>
                                <span class="font-medium text-gray-900"><?php echo ucfirst($test_results['score']['calculation_method']); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Date:</span>
                                <span class="font-medium text-gray-900"><?php echo date('M d, Y g:i A', strtotime($test_results['score']['calculation_date'])); ?></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Bonuses:</span>
                                <span class="font-medium text-green-600">+<?php echo $test_results['score']['bonuses']; ?> pts</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">Penalties:</span>
                                <span class="font-medium text-red-600">-<?php echo $test_results['score']['penalties']; ?> pts</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Component Breakdown -->
            <div class="bg-white rounded-xl border border-gray-200 p-6 mb-6">
                <h3 class="text-lg font-bold text-gray-900 mb-6">Score Component Breakdown</h3>
                
                <div class="space-y-4">
                    
                    <!-- Payment History -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-gray-900">Payment History</span>
                                <span class="text-xs text-gray-500">(40% weight)</span>
                            </div>
                            <span class="font-bold text-gray-900"><?php echo number_format($test_results['score']['payment_history_score'], 2); ?> / 40</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-blue-600 h-2 rounded-full" style="width: <?php echo ($test_results['score']['payment_history_score'] / 40) * 100; ?>%"></div>
                        </div>
                    </div>
                    
                    <!-- Balance Ratio -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-gray-900">Balance Ratio</span>
                                <span class="text-xs text-gray-500">(25% weight)</span>
                            </div>
                            <span class="font-bold text-gray-900"><?php echo number_format($test_results['score']['balance_ratio_score'], 2); ?> / 25</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-green-600 h-2 rounded-full" style="width: <?php echo ($test_results['score']['balance_ratio_score'] / 25) * 100; ?>%"></div>
                        </div>
                    </div>
                    
                    <!-- Completion Rate -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-gray-900">Completion Rate</span>
                                <span class="text-xs text-gray-500">(15% weight)</span>
                            </div>
                            <span class="font-bold text-gray-900"><?php echo number_format($test_results['score']['completion_rate_score'], 2); ?> / 15</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-purple-600 h-2 rounded-full" style="width: <?php echo ($test_results['score']['completion_rate_score'] / 15) * 100; ?>%"></div>
                        </div>
                    </div>
                    
                    <!-- Consistency -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-gray-900">Payment Consistency</span>
                                <span class="text-xs text-gray-500">(10% weight)</span>
                            </div>
                            <span class="font-bold text-gray-900"><?php echo number_format($test_results['score']['consistency_score'], 2); ?> / 10</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-yellow-600 h-2 rounded-full" style="width: <?php echo ($test_results['score']['consistency_score'] / 10) * 100; ?>%"></div>
                        </div>
                    </div>
                    
                    <!-- Credit Mix -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-gray-900">Credit Mix</span>
                                <span class="text-xs text-gray-500">(5% weight)</span>
                            </div>
                            <span class="font-bold text-gray-900"><?php echo number_format($test_results['score']['credit_mix_score'], 2); ?> / 5</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-indigo-600 h-2 rounded-full" style="width: <?php echo ($test_results['score']['credit_mix_score'] / 5) * 100; ?>%"></div>
                        </div>
                    </div>
                    
                    <!-- Recent Behavior -->
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-gray-900">Recent Behavior</span>
                                <span class="text-xs text-gray-500">(5% weight)</span>
                            </div>
                            <span class="font-bold text-gray-900"><?php echo number_format($test_results['score']['recent_behavior_score'], 2); ?> / 5</span>
                        </div>
                        <div class="w-full bg-gray-200 rounded-full h-2">
                            <div class="bg-pink-600 h-2 rounded-full" style="width: <?php echo ($test_results['score']['recent_behavior_score'] / 5) * 100; ?>%"></div>
                        </div>
                    </div>
                    
                </div>
                
                <!-- Total Score Calculation -->
                <div class="mt-6 pt-6 border-t-2 border-gray-200">
                    <div class="flex items-center justify-between text-lg">
                        <span class="font-bold text-gray-900">Base Score (out of 100)</span>
                        <span class="font-bold text-gray-900">
                            <?php 
                            $base_score = $test_results['score']['payment_history_score'] +
                                         $test_results['score']['balance_ratio_score'] +
                                         $test_results['score']['completion_rate_score'] +
                                         $test_results['score']['consistency_score'] +
                                         $test_results['score']['credit_mix_score'] +
                                         $test_results['score']['recent_behavior_score'];
                            echo number_format($base_score, 2);
                            ?>
                        </span>
                    </div>
                    <div class="mt-2 text-sm text-gray-600">
                        <p>Scaled to 300-900 range: <?php echo 300 + ($base_score * 6); ?></p>
                        <p>Plus Bonuses (+<?php echo $test_results['score']['bonuses']; ?>), Minus Penalties (-<?php echo $test_results['score']['penalties']; ?>)</p>
                        <p class="font-semibold text-blue-600 mt-1">Final Score: <?php echo $test_results['score']['new_score']; ?></p>
                    </div>
                </div>
            </div>
            
            <?php else: ?>
            
            <!-- Error Result -->
            <div class="bg-red-50 border border-red-200 rounded-xl p-6">
                <div class="flex items-center gap-3">
                    <svg class="w-6 h-6 text-red-600" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                    </svg>
                    <div>
                        <h3 class="text-lg font-bold text-red-900">Calculation Error</h3>
                        <p class="text-red-700 mt-1"><?php echo htmlspecialchars($test_results['error']); ?></p>
                    </div>
                </div>
            </div>
            
            <?php endif; ?>
        </div>
        <?php endif; ?>
        
        <!-- Recent Calculations -->
        <div class="bg-white rounded-xl border border-gray-200">
            <div class="px-6 py-4 border-b border-gray-200">
                <h2 class="text-lg font-bold text-gray-900">Recent Credit Score Calculations</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Client</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Old Score</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">New Score</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Change</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Method</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Date</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        <?php foreach ($recent_calculations as $calc): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-6 py-4">
                                <p class="font-medium text-gray-900"><?php echo htmlspecialchars($calc['first_name'] . ' ' . $calc['last_name']); ?></p>
                                <p class="text-sm text-gray-500">ID: <?php echo $calc['client_id']; ?></p>
                            </td>
                            <td class="px-6 py-4 text-gray-900"><?php echo $calc['old_score'] ?? 'N/A'; ?></td>
                            <td class="px-6 py-4">
                                <span class="font-bold text-lg text-gray-900"><?php echo $calc['new_score']; ?></span>
                            </td>
                            <td class="px-6 py-4">
                                <?php 
                                $change = $calc['change_amount'];
                                if ($change > 0) {
                                    echo '<span class="text-green-600 font-semibold">+' . $change . '</span>';
                                } elseif ($change < 0) {
                                    echo '<span class="text-red-600 font-semibold">' . $change . '</span>';
                                } else {
                                    echo '<span class="text-gray-500">0</span>';
                                }
                                ?>
                            </td>
                            <td class="px-6 py-4">
                                <span class="px-2 py-1 bg-blue-100 text-blue-700 rounded text-xs font-medium">
                                    <?php echo ucfirst($calc['calculation_method']); ?>
                                </span>
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-600">
                                <?php echo date('M d, Y g:i A', strtotime($calc['calculation_date'])); ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
    </div>
    
</body>
</html>