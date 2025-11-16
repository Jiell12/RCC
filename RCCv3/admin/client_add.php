<?php
/**
 * Add New Client
 * Loan Management System - Rosario, Batangas
 */

require_once '../config/database.php';
require_once '../config/auth.php';
require_once 'client_email.php';

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();

$errors = [];
$success = false;
$client_data = null;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate required fields
    $required_fields = ['username', 'password', 'first_name', 'last_name', 'date_of_birth', 
                        'gender', 'civil_status', 'contact_number', 'street_address', 'barangay'];
    
    foreach ($required_fields as $field) {
        if (empty($_POST[$field])) {
            $errors[] = ucwords(str_replace('_', ' ', $field)) . " is required";
        }
    }
    
    // Validate username format
    if (!empty($_POST['username'])) {
        if (strlen($_POST['username']) < 4) {
            $errors[] = "Username must be at least 4 characters long";
        }
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $_POST['username'])) {
            $errors[] = "Username can only contain letters, numbers, and underscores";
        }
    }
    
    // Validate password strength
    if (!empty($_POST['password'])) {
        if (strlen($_POST['password']) < 6) {
            $errors[] = "Password must be at least 6 characters long";
        }
    }
    
    // Validate email format
    if (!empty($_POST['email']) && !filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address";
    }
    
    // Validate contact number format
    if (!empty($_POST['contact_number'])) {
        $contact = preg_replace('/[^0-9+]/', '', $_POST['contact_number']);
        if (strlen($contact) < 10) {
            $errors[] = "Please enter a valid contact number";
        }
    }
    
    // Validate date of birth (must be at least 18 years old)
    if (!empty($_POST['date_of_birth'])) {
        $dob = new DateTime($_POST['date_of_birth']);
        $today = new DateTime();
        $age = $today->diff($dob)->y;
        if ($age < 18) {
            $errors[] = "Client must be at least 18 years old";
        }
    }
    
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            // Check if username already exists
            $stmt = $db->prepare("SELECT user_id FROM users WHERE username = ?");
            $stmt->execute([$_POST['username']]);
            if ($stmt->fetch()) {
                $errors[] = "This username is already taken. Please choose a different username";
                $db->rollBack();
            } else {
                
                // Check if email already exists (if provided)
                if (!empty($_POST['email'])) {
                    $stmt = $db->prepare("SELECT client_id FROM clients WHERE email = ?");
                    $stmt->execute([$_POST['email']]);
                    if ($stmt->fetch()) {
                        $errors[] = "This email address is already registered in the system";
                        $db->rollBack();
                    }
                }
                
                // Check if contact number already exists
                if (empty($errors)) {
                    $stmt = $db->prepare("SELECT client_id FROM clients WHERE contact_number = ?");
                    $stmt->execute([$_POST['contact_number']]);
                    if ($stmt->fetch()) {
                        $errors[] = "This contact number is already registered in the system";
                        $db->rollBack();
                    }
                }
                
                // Check if ID number already exists (if provided)
                if (empty($errors) && !empty($_POST['id_number'])) {
                    $stmt = $db->prepare("SELECT client_id FROM clients WHERE id_number = ?");
                    $stmt->execute([$_POST['id_number']]);
                    if ($stmt->fetch()) {
                        $errors[] = "This ID number is already registered in the system";
                        $db->rollBack();
                    }
                }
                
                if (empty($errors)) {
                    // Store password for email before hashing
                    $plain_password = $_POST['password'];
                    
                    // Insert into users table
                    $stmt = $db->prepare("
                        INSERT INTO users (username, password, user_type, email, is_active)
                        VALUES (?, MD5(?), 'client', ?, true)
                    ");
                    $stmt->execute([
                        $_POST['username'],
                        $_POST['password'],
                        $_POST['email'] ?? null
                    ]);
                    
                    $user_id = $db->lastInsertId();
                    
                    // Insert into clients table
                    $stmt = $db->prepare("
                        INSERT INTO clients (
                            user_id, first_name, middle_name, last_name, date_of_birth,
                            gender, civil_status, contact_number, email,
                            street_address, barangay, city, province, zip_code,
                            occupation, employer_name, employment_status,
                            id_type, id_number, credit_score,
                            co_maker_name, co_maker_contact, co_maker_address, co_maker_relationship
                        ) VALUES (
                            ?, ?, ?, ?, ?,
                            ?, ?, ?, ?,
                            ?, ?, ?, ?,
                            ?, ?, ?, ?,
                            ?, ?, ?,
                            ?, ?, ?, ?
                        )
                    ");
                    
                    $stmt->execute([
                        $user_id,
                        $_POST['first_name'],
                        $_POST['middle_name'] ?? null,
                        $_POST['last_name'],
                        $_POST['date_of_birth'],
                        $_POST['gender'],
                        $_POST['civil_status'],
                        $_POST['contact_number'],
                        $_POST['email'] ?? null,
                        $_POST['street_address'],
                        $_POST['barangay'],
                        $_POST['city'] ?? 'Rosario',
                        $_POST['province'] ?? 'Batangas',
                        $_POST['zip_code'] ?? '4106',
                        $_POST['occupation'] ?? null,
                        $_POST['employer_name'] ?? null,
                        $_POST['employment_status'] ?? null,
                        $_POST['id_type'] ?? null,
                        $_POST['id_number'] ?? null,
                        $_POST['credit_score'] ?? 600,
                        $_POST['co_maker_name'] ?? null,
                        $_POST['co_maker_contact'] ?? null,
                        $_POST['co_maker_address'] ?? null,
                        $_POST['co_maker_relationship'] ?? null
                    ]);
                    
                    $client_id = $db->lastInsertId();
                    
                    // Log activity
                    $stmt = $db->prepare("
                        INSERT INTO activity_logs (user_id, action_type, table_affected, record_id, description)
                        VALUES (?, 'CREATE', 'clients', ?, ?)
                    ");
                    $stmt->execute([
                        $_SESSION['user_id'],
                        $client_id,
                        "Added new client: " . $_POST['first_name'] . " " . $_POST['last_name']
                    ]);
                    
                    $db->commit();
                    
                    // Store client data for success message
                    $client_data = [
                        'name' => $_POST['first_name'] . ' ' . $_POST['last_name'],
                        'username' => $_POST['username'],
                        'email' => $_POST['email'] ?? null
                    ];
                    
                    // Send welcome email if email is provided
                    if (!empty($_POST['email'])) {
                        $email_result = sendClientWelcomeEmail(
                            $_POST['email'],
                            $_POST['first_name'],
                            $_POST['last_name'],
                            $_POST['username'],
                            $plain_password
                        );
                        
                        // Optional: Send admin notification
                        // sendAdminNotification('admin@rosariocredit.com', $client_data['name'], $_POST['email'], $_POST['username']);
                    }
                    
                    $success = true;
                }
            }
            
        } catch (PDOException $e) {
            $db->rollBack();
            // Log the actual error for debugging
            error_log("Database error in client_add.php: " . $e->getMessage());
            // Show user-friendly error
            $errors[] = "Unable to create client account due to a system error. Please try again or contact support if the problem persists";
        } catch (Exception $e) {
            $db->rollBack();
            error_log("General error in client_add.php: " . $e->getMessage());
            $errors[] = "An unexpected error occurred. Please try again later";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Client - Rosario Lending</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        * { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif; }
        
        .form-section {
            background: white;
            border-radius: 16px;
            padding: 32px;
            margin-bottom: 24px;
            border: 1px solid #e5e7eb;
        }
        
        .form-label {
            display: block;
            font-size: 14px;
            font-weight: 500;
            color: #374151;
            margin-bottom: 8px;
        }
        
        .form-input, .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.2s;
        }
        
        .form-input:focus, .form-select:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        
        .required-mark::after {
            content: '*';
            color: #ef4444;
            margin-left: 4px;
        }
        
        /* Loading Overlay */
        .loading-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.75);
            z-index: 9999;
            align-items: center;
            justify-content: center;
        }
        
        .loading-overlay.active {
            display: flex;
        }
        
        .loading-content {
            background: white;
            padding: 40px;
            border-radius: 20px;
            text-align: center;
            max-width: 400px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }
        
        .loading-spinner {
            width: 60px;
            height: 60px;
            border: 4px solid #e5e7eb;
            border-top-color: #3b82f6;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 20px;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        /* Success Modal */
        .success-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.75);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.3s ease;
        }
        
        .success-modal.active {
            display: flex;
        }
        
        .success-content {
            background: white;
            padding: 40px;
            border-radius: 20px;
            text-align: center;
            max-width: 500px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: slideUp 0.4s ease;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        @keyframes slideUp {
            from { transform: translateY(30px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        
        .success-checkmark {
            width: 80px;
            height: 80px;
            margin: 0 auto 20px;
            background: #10b981;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            animation: scaleIn 0.5s ease;
        }
        
        @keyframes scaleIn {
            from { transform: scale(0); }
            to { transform: scale(1); }
        }
        
        .success-checkmark svg {
            width: 50px;
            height: 50px;
            color: white;
        }
    </style>
</head>
<body class="bg-gray-50">
    
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-content">
            <div class="loading-spinner"></div>
            <h3 class="text-xl font-bold text-gray-900 mb-2">Creating Client Account</h3>
            <p class="text-gray-600">Please wait while we process your request...</p>
        </div>
    </div>
    
    <!-- Success Modal -->
    <?php if ($success && $client_data): ?>
    <div class="success-modal active" id="successModal">
        <div class="success-content">
            <div class="success-checkmark">
                <svg fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                </svg>
            </div>
            <h2 class="text-2xl font-bold text-gray-900 mb-3">Client Added Successfully!</h2>
            <div class="bg-green-50 border border-green-200 rounded-lg p-4 mb-6">
                <p class="text-green-900 font-semibold mb-2"><?php echo htmlspecialchars($client_data['name']); ?></p>
                <p class="text-sm text-green-700">Username: <span class="font-mono font-semibold"><?php echo htmlspecialchars($client_data['username']); ?></span></p>
                <?php if ($client_data['email']): ?>
                <p class="text-sm text-green-700 mt-2">
                    <svg class="w-4 h-4 inline mr-1" fill="currentColor" viewBox="0 0 20 20">
                        <path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z"/>
                        <path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z"/>
                    </svg>
                    Welcome email sent to client
                </p>
                <?php endif; ?>
            </div>
            <button onclick="window.location.href='clients.php'" class="w-full px-6 py-3 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700 transition-colors">
                View All Clients
            </button>
            <button onclick="window.location.href='client_add.php'" class="w-full mt-3 px-6 py-3 border-2 border-gray-300 text-gray-700 rounded-lg font-semibold hover:bg-gray-50 transition-colors">
                Add Another Client
            </button>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Top Navigation -->
    <nav class="bg-gray-900 text-white">
        <div class="px-8 py-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-8">
                    <h1 class="text-lg font-bold">RCC</h1>
                    <div class="flex gap-6 text-sm">
                        <a href="dashboard.php" class="text-gray-400 hover:text-white transition-colors">Dashboard</a>
                        <a href="loans.php" class="text-gray-400 hover:text-white transition-colors">Loans</a>
                        <a href="clients.php" class="text-white font-medium">Clients</a>
                        <a href="applications.php" class="text-gray-400 hover:text-white transition-colors">Applications</a>
                        <a href="payments.php" class="text-gray-400 hover:text-white transition-colors">Payments</a>
                    </div>
                </div>
                <div class="w-10 h-10 bg-blue-500 rounded-full flex items-center justify-center">
                    <span class="text-sm font-bold"><?php echo strtoupper(substr($admin_name, 0, 1)); ?></span>
                </div>
            </div>
        </div>
    </nav>
    
    <!-- Main Content -->
    <div class="max-w-5xl mx-auto p-8">
        
        <!-- Page Header -->
        <div class="mb-8">
            <div class="flex items-center gap-3 mb-2">
                <a href="clients.php" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                    </svg>
                </a>
                <h1 class="text-3xl font-bold text-gray-900">Add New Client</h1>
            </div>
            <p class="text-gray-500 ml-8">Create a new client account in the system</p>
        </div>
        
        <!-- Error Messages -->
        <?php if (!empty($errors)): ?>
        <div class="bg-red-50 border border-red-200 rounded-xl p-4 mb-6">
            <div class="flex items-start gap-3">
                <svg class="w-5 h-5 text-red-600 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                </svg>
                <div class="flex-1">
                    <p class="font-semibold text-red-900 mb-2">Please correct the following errors:</p>
                    <ul class="list-disc list-inside text-red-700 text-sm space-y-1">
                        <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Form -->
        <form method="POST" action="" id="clientForm">
            
            <!-- Account Information -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-6">Account Information</h2>
                <div class="grid grid-cols-2 gap-6">
                    <div>
                        <label class="form-label required-mark">Username</label>
                        <input type="text" name="username" required value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" class="form-input" placeholder="Enter username">
                        <p class="text-xs text-gray-500 mt-1">Minimum 4 characters, letters, numbers, and underscores only</p>
                    </div>
                    <div>
                        <label class="form-label">Password</label>
                        <input type="password" name="password" required class="form-input" placeholder="Default: rcc123" value="rcc123">
                        <p class="text-xs text-gray-500 mt-1">Default password is rcc123 (client can change later)</p>
                    </div>
                </div>
            </div>
            
            <!-- Personal Information -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-6">Personal Information</h2>
                <div class="grid grid-cols-3 gap-6 mb-6">
                    <div>
                        <label class="form-label required-mark">First Name</label>
                        <input type="text" name="first_name" required value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>" class="form-input" placeholder="First name">
                    </div>
                    <div>
                        <label class="form-label">Middle Name</label>
                        <input type="text" name="middle_name" value="<?php echo htmlspecialchars($_POST['middle_name'] ?? ''); ?>" class="form-input" placeholder="Middle name">
                    </div>
                    <div>
                        <label class="form-label required-mark">Last Name</label>
                        <input type="text" name="last_name" required value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>" class="form-input" placeholder="Last name">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-6">
                    <div>
                        <label class="form-label required-mark">Date of Birth</label>
                        <input type="date" name="date_of_birth" required value="<?php echo htmlspecialchars($_POST['date_of_birth'] ?? ''); ?>" class="form-input" max="<?php echo date('Y-m-d', strtotime('-18 years')); ?>">
                        <p class="text-xs text-gray-500 mt-1">Must be at least 18 years old</p>
                    </div>
                    <div>
                        <label class="form-label required-mark">Gender</label>
                        <select name="gender" required class="form-select">
                            <option value="">Select gender</option>
                            <option value="Male" <?php echo (($_POST['gender'] ?? '') == 'Male') ? 'selected' : ''; ?>>Male</option>
                            <option value="Female" <?php echo (($_POST['gender'] ?? '') == 'Female') ? 'selected' : ''; ?>>Female</option>
                            <option value="Other" <?php echo (($_POST['gender'] ?? '') == 'Other') ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label required-mark">Civil Status</label>
                        <select name="civil_status" required class="form-select">
                            <option value="">Select status</option>
                            <option value="Single" <?php echo (($_POST['civil_status'] ?? '') == 'Single') ? 'selected' : ''; ?>>Single</option>
                            <option value="Married" <?php echo (($_POST['civil_status'] ?? '') == 'Married') ? 'selected' : ''; ?>>Married</option>
                            <option value="Widowed" <?php echo (($_POST['civil_status'] ?? '') == 'Widowed') ? 'selected' : ''; ?>>Widowed</option>
                            <option value="Separated" <?php echo (($_POST['civil_status'] ?? '') == 'Separated') ? 'selected' : ''; ?>>Separated</option>
                        </select>
                    </div>
                </div>
            </div>
            
            <!-- Contact Information -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-6">Contact Information</h2>
                <div class="grid grid-cols-2 gap-6">
                    <div>
                        <label class="form-label required-mark">Contact Number</label>
                        <input type="text" name="contact_number" required value="<?php echo htmlspecialchars($_POST['contact_number'] ?? ''); ?>" class="form-input" placeholder="+63 912 345 6789">
                        <p class="text-xs text-gray-500 mt-1">Must be unique in the system</p>
                    </div>
                    <div>
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" class="form-input" placeholder="email@example.com">
                        <p class="text-xs text-gray-500 mt-1">Required for account notifications</p>
                    </div>
                </div>
            </div>
            
            <!-- Address Information -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-6">Address Information</h2>
                <div class="mb-6">
                    <label class="form-label required-mark">Street Address</label>
                    <input type="text" name="street_address" required value="<?php echo htmlspecialchars($_POST['street_address'] ?? ''); ?>" class="form-input" placeholder="House No., Street Name">
                </div>
                <div class="grid grid-cols-4 gap-6">
                    <div>
                        <label class="form-label required-mark">Barangay</label>
                        <input type="text" name="barangay" required value="<?php echo htmlspecialchars($_POST['barangay'] ?? ''); ?>" class="form-input" placeholder="Barangay">
                    </div>
                    <div>
                        <label class="form-label">City</label>
                        <input type="text" name="city" value="<?php echo htmlspecialchars($_POST['city'] ?? 'Rosario'); ?>" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">Province</label>
                        <input type="text" name="province" value="<?php echo htmlspecialchars($_POST['province'] ?? 'Batangas'); ?>" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">Zip Code</label>
                        <input type="text" name="zip_code" value="<?php echo htmlspecialchars($_POST['zip_code'] ?? '4106'); ?>" class="form-input">
                    </div>
                </div>
            </div>
            
            <!-- Employment Information -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-6">Employment Information</h2>
                <div class="grid grid-cols-2 gap-6 mb-6">
                    <div>
                        <label class="form-label">Occupation</label>
                        <input type="text" name="occupation" value="<?php echo htmlspecialchars($_POST['occupation'] ?? ''); ?>" class="form-input" placeholder="e.g., Teacher, Driver">
                    </div>
                    <div>
                        <label class="form-label">Employer Name</label>
                        <input type="text" name="employer_name" value="<?php echo htmlspecialchars($_POST['employer_name'] ?? ''); ?>" class="form-input" placeholder="Company name">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-6">
                    
                    <div>
                        <label class="form-label">Employment Status</label>
                        <select name="employment_status" class="form-select">
                            <option value="">Select status</option>
                            <option value="Employed">Employed</option>
                            <option value="Self-Employed">Self-Employed</option>
                            <option value="Unemployed">Unemployed</option>
                            <option value="Retired">Retired</option>
                        </select>
                    </div>
                </div>
            </div>
            
            <!-- Identification -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-6">Identification</h2>
                <div class="grid grid-cols-2 gap-6">
                    <div>
                        <label class="form-label">ID Type</label>
                        <select name="id_type" class="form-select">
                            <option value="">Select ID type</option>
                            <option value="Driver's License">Driver's License</option>
                            <option value="SSS">SSS</option>
                            <option value="UMID">UMID</option>
                            <option value="PhilHealth">PhilHealth</option>
                            <option value="Postal ID">Postal ID</option>
                            <option value="Voter's ID">Voter's ID</option>
                            <option value="National ID">National ID</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">ID Number</label>
                        <input type="text" name="id_number" value="<?php echo htmlspecialchars($_POST['id_number'] ?? ''); ?>" class="form-input" placeholder="ID number">
                        <p class="text-xs text-gray-500 mt-1">Must be unique if provided</p>
                    </div>
                </div>
            </div>
            
            <!-- Co-Maker Information -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-2">Co-Maker Information</h2>
                <p class="text-sm text-gray-500 mb-6">Optional - Provide co-maker details if applicable</p>
                <div class="grid grid-cols-2 gap-6 mb-6">
                    <div>
                        <label class="form-label">Co-Maker Name</label>
                        <input type="text" name="co_maker_name" value="<?php echo htmlspecialchars($_POST['co_maker_name'] ?? ''); ?>" class="form-input" placeholder="Full name">
                    </div>
                    <div>
                        <label class="form-label">Co-Maker Contact</label>
                        <input type="text" name="co_maker_contact" value="<?php echo htmlspecialchars($_POST['co_maker_contact'] ?? ''); ?>" class="form-input" placeholder="Contact number">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-6">
                    <div>
                        <label class="form-label">Co-Maker Address</label>
                        <input type="text" name="co_maker_address" value="<?php echo htmlspecialchars($_POST['co_maker_address'] ?? ''); ?>" class="form-input" placeholder="Complete address">
                    </div>
                    <div>
                        <label class="form-label">Relationship</label>
                        <input type="text" name="co_maker_relationship" value="<?php echo htmlspecialchars($_POST['co_maker_relationship'] ?? ''); ?>" class="form-input" placeholder="e.g., Spouse, Parent, Sibling">
                    </div>
                </div>
            </div>
            
            <!-- Submit Buttons -->
            <div class="flex items-center justify-between pt-6">
                <a href="clients.php" class="px-6 py-3 text-gray-600 hover:text-gray-900 font-medium transition-colors">
                    ← Back to Clients
                </a>
                <div class="flex gap-4">
                    <a href="clients.php" class="px-8 py-3 border-2 border-gray-300 text-gray-700 rounded-lg font-semibold hover:bg-gray-50 transition-colors">
                        Cancel
                    </a>
                    <button type="submit" class="px-8 py-3 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700 transition-colors flex items-center gap-2">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                        </svg>
                        Add Client
                    </button>
                </div>
            </div>
            
        </form>
        
    </div>
    
    <script>
        // Show loading overlay on form submit
        document.getElementById('clientForm').addEventListener('submit', function(e) {
            // Check if form is valid
            if (this.checkValidity()) {
                document.getElementById('loadingOverlay').classList.add('active');
            }
        });
        
        // Auto-hide success modal after 10 seconds
        <?php if ($success): ?>
        setTimeout(function() {
            document.getElementById('successModal')?.classList.remove('active');
        }, 10000);
        <?php endif; ?>
    </script>
    
</body>
</html>