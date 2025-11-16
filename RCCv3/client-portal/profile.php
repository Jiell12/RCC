<?php
/**
 * Client Portal - Profile
 */
require_once 'auth_check.php';

$db = getDB();
$client_id = $_SESSION['client_id'];

// Get client info
$stmt = $db->prepare("SELECT * FROM clients WHERE client_id = ?");
$stmt->execute([$client_id]);
$client = $stmt->fetch();

// Handle logout
if (isset($_GET['logout'])) {
    // Log activity
    if (function_exists('logActivity')) {
        logActivity('logout', 'Client logged out from portal');
    }
    
    // Clear session
    session_destroy();
    
    // Redirect to client portal login
    header("Location: ../client-portal/login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <title>Profile - RCC</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        * { font-family: -apple-system, BlinkMacSystemFont, 'SF Pro Display', sans-serif; -webkit-font-smoothing: antialiased; }
        body { background: #f5f5f7; }
        .gradient-purple { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
    </style>
</head>
<body class="pb-20">
    
    <!-- Header -->
    <div class="gradient-purple text-white p-6 rounded-b-3xl">
        <div class="flex flex-col items-center">
            <div class="w-24 h-24 bg-white bg-opacity-20 rounded-full flex items-center justify-center mb-4">
                <span class="text-4xl font-semibold"><?php echo strtoupper(substr($client['first_name'], 0, 1) . substr($client['last_name'], 0, 1)); ?></span>
            </div>
            <h1 class="text-2xl font-semibold"><?php echo htmlspecialchars($client['first_name'] . ' ' . $client['last_name']); ?></h1>
            <p class="text-white text-opacity-80 text-sm mt-1">Client ID: <?php echo $client['client_id']; ?></p>
        </div>
    </div>
    
    <div class="p-4 space-y-4 mt-4">
        
        <!-- Credit Score Card -->
        <div class="bg-white rounded-2xl p-6 shadow-sm">
            <h3 class="font-semibold text-gray-900 mb-4">Credit Score</h3>
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-4xl font-semibold text-purple-600"><?php echo $client['credit_score']; ?></p>
                    <p class="text-sm text-gray-500 mt-1"><?php echo ucfirst($client['score_trend'] ?? 'stable'); ?></p>
                </div>
                <div class="text-right">
                    <p class="text-sm text-gray-500">Last updated</p>
                    <p class="text-sm font-medium"><?php echo $client['last_score_update'] ? date('M d, Y', strtotime($client['last_score_update'])) : 'Not yet'; ?></p>
                </div>
            </div>
        </div>
        
        <!-- Personal Information -->
        <div class="bg-white rounded-2xl shadow-sm divide-y divide-gray-100">
            <div class="p-4">
                <h3 class="font-semibold text-gray-900 mb-3">Personal Information</h3>
            </div>
            <div class="p-4 flex items-center justify-between">
                <span class="text-sm text-gray-500">Email</span>
                <span class="text-sm font-medium"><?php echo htmlspecialchars($client['email'] ?? 'N/A'); ?></span>
            </div>
            <div class="p-4 flex items-center justify-between">
                <span class="text-sm text-gray-500">Contact</span>
                <span class="text-sm font-medium"><?php echo htmlspecialchars($client['contact_number']); ?></span>
            </div>
            <div class="p-4 flex items-center justify-between">
                <span class="text-sm text-gray-500">Date of Birth</span>
                <span class="text-sm font-medium"><?php echo date('M d, Y', strtotime($client['date_of_birth'])); ?></span>
            </div>
            <div class="p-4 flex items-center justify-between">
                <span class="text-sm text-gray-500">Address</span>
                <span class="text-sm font-medium text-right"><?php echo htmlspecialchars($client['city'] . ', ' . $client['province']); ?></span>
            </div>
        </div>
        
        <!-- Employment Information -->
        <div class="bg-white rounded-2xl shadow-sm divide-y divide-gray-100">
            <div class="p-4">
                <h3 class="font-semibold text-gray-900 mb-3">Employment</h3>
            </div>
            <div class="p-4 flex items-center justify-between">
                <span class="text-sm text-gray-500">Occupation</span>
                <span class="text-sm font-medium"><?php echo htmlspecialchars($client['occupation'] ?? 'N/A'); ?></span>
            </div>
            <div class="p-4 flex items-center justify-between">
                <span class="text-sm text-gray-500">Employer</span>
                <span class="text-sm font-medium"><?php echo htmlspecialchars($client['employer_name'] ?? 'N/A'); ?></span>
            </div>
            <div class="p-4 flex items-center justify-between">
                <span class="text-sm text-gray-500">Monthly Income</span>
                <span class="text-sm font-medium">₱<?php echo number_format($client['monthly_income'] ?? 0, 2); ?></span>
            </div>
        </div>
        
        <!-- Account Actions -->
        <div class="bg-white rounded-2xl shadow-sm divide-y divide-gray-100">
            <a href="?logout=1" class="p-4 flex items-center justify-between text-red-600">
                <span class="text-sm font-medium">Sign Out</span>
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                </svg>
            </a>
        </div>
        
        <p class="text-center text-xs text-gray-400 py-4">
            Rosario Community Credit v1.0<br>
            Member since <?php echo date('M Y', strtotime($client['created_at'])); ?>
        </p>
        
    </div>
    
    <?php include 'bottom_nav.php'; ?>
    
</body>
</html>