<?php
session_start();
if (!isset($_SESSION['client_id'])) { header("Location: index.php"); exit; }
require_once '../config/database.php';
$db = getDB();
$client_id = $_SESSION['client_id'];

$stmt = $db->prepare("SELECT * FROM loans WHERE client_id = ? ORDER BY created_at DESC");
$stmt->execute([$client_id]);
$loans = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>My Loans - RCC</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        * { font-family: -apple-system, BlinkMacSystemFont, 'SF Pro Display', sans-serif; }
        body { background: #f5f5f7; }
    </style>
</head>
<body class="pb-20">
    
    <div class="bg-white border-b border-gray-200 p-4">
        <h1 class="text-2xl font-semibold">My Loans</h1>
        <p class="text-sm text-gray-500 mt-1">View all your loans</p>
    </div>
    
    <div class="p-4 space-y-3">
        <?php if (empty($loans)): ?>
        <div class="bg-white rounded-2xl p-8 text-center shadow-sm">
            <div class="w-16 h-16 mx-auto mb-4 bg-gray-100 rounded-full flex items-center justify-center">
                <svg class="w-8 h-8 text-gray-400" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M4 4a2 2 0 00-2 2v1h16V6a2 2 0 00-2-2H4z"/>
                    <path fill-rule="evenodd" d="M18 9H2v5a2 2 0 002 2h12a2 2 0 002-2V9z" clip-rule="evenodd"/>
                </svg>
            </div>
            <p class="text-gray-900 font-medium mb-2">No Loans Yet</p>
            <p class="text-sm text-gray-500">Contact your loan officer to apply</p>
        </div>
        <?php else: ?>
            <?php foreach ($loans as $loan): ?>
            <?php
            $progress = (($loan['principal_amount'] - $loan['outstanding_balance']) / $loan['principal_amount']) * 100;
            ?>
            <a href="loan_details.php?id=<?php echo $loan['loan_id']; ?>" class="block bg-white rounded-2xl p-4 shadow-sm">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <p class="font-medium text-gray-900">Loan #<?php echo $loan['loan_id']; ?></p>
                        <p class="text-xs text-gray-500"><?php echo ucfirst($loan['payment_frequency']); ?> Payment</p>
                    </div>
                    <span class="px-3 py-1 rounded-full text-xs font-medium
                        <?php echo $loan['loan_status'] === 'active' ? 'bg-green-100 text-green-700' : 
                                 ($loan['loan_status'] === 'completed' ? 'bg-blue-100 text-blue-700' : 'bg-red-100 text-red-700'); ?>">
                        <?php echo ucfirst($loan['loan_status']); ?>
                    </span>
                </div>
                <div class="grid grid-cols-2 gap-3 mb-3">
                    <div>
                        <p class="text-xs text-gray-500">Principal</p>
                        <p class="font-semibold">₱<?php echo number_format($loan['principal_amount'], 2); ?></p>
                    </div>
                    <div>
                        <p class="text-xs text-gray-500">Balance</p>
                        <p class="font-semibold text-orange-600">₱<?php echo number_format($loan['outstanding_balance'], 2); ?></p>
                    </div>
                </div>
                <div>
                    <div class="flex justify-between text-xs mb-1">
                        <span class="text-gray-500">Progress</span>
                        <span class="font-medium"><?php echo number_format($progress, 1); ?>%</span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-2">
                        <div class="bg-gradient-to-r from-purple-500 to-purple-600 h-2 rounded-full" style="width: <?php echo $progress; ?>%"></div>
                    </div>
                </div>
            </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <?php include 'bottom_nav.php'; ?>
    
</body>
</html>