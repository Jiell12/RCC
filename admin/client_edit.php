<?php
/**
 * Edit Client
 * Loan Management System - Rosario, Batangas
 */

require_once '../config/database.php';
require_once '../config/auth.php';

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();

$errors = [];
$success = false;
$client_id = $_GET['id'] ?? null;

if (!$client_id) {
    header("Location: clients.php");
    exit;
}

// Get client data
$stmt = $db->prepare("
    SELECT c.*, u.username, u.email as user_email, u.is_active
    FROM clients c
    LEFT JOIN users u ON c.user_id = u.user_id
    WHERE c.client_id = ?
");
$stmt->execute([$client_id]);
$client = $stmt->fetch();

if (!$client) {
    header("Location: clients.php");
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate required fields
    $required_fields = ['first_name', 'last_name', 'date_of_birth', 
                        'gender', 'civil_status', 'contact_number', 'street_address', 'barangay'];
    
    foreach ($required_fields as $field) {
        if (empty($_POST[$field])) {
            $errors[] = ucwords(str_replace('_', ' ', $field)) . " is required";
        }
    }
    
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            // Update users table
            if (!empty($_POST['password'])) {
                $stmt = $db->prepare("
                    UPDATE users 
                    SET email = ?, is_active = ?
                    WHERE user_id = ?
                ");
                $stmt->execute([
                    $_POST['email'] ?? null,
                    isset($_POST['is_active']) ? 1 : 0,
                    $client['user_id']
                ]);
                
                // Update password if provided
                $stmt = $db->prepare("UPDATE users SET password = MD5(?) WHERE user_id = ?");
                $stmt->execute([$_POST['password'], $client['user_id']]);
            } else {
                $stmt = $db->prepare("
                    UPDATE users 
                    SET email = ?, is_active = ?
                    WHERE user_id = ?
                ");
                $stmt->execute([
                    $_POST['email'] ?? null,
                    isset($_POST['is_active']) ? 1 : 0,
                    $client['user_id']
                ]);
            }
            
            // Update clients table
            $stmt = $db->prepare("
                UPDATE clients SET
                    first_name = ?,
                    middle_name = ?,
                    last_name = ?,
                    date_of_birth = ?,
                    gender = ?,
                    civil_status = ?,
                    contact_number = ?,
                    email = ?,
                    street_address = ?,
                    barangay = ?,
                    city = ?,
                    province = ?,
                    zip_code = ?,
                    occupation = ?,
                    employer_name = ?,
                    employment_status = ?,
                    id_type = ?,
                    id_number = ?,
                    credit_score = ?,
                    co_maker_name = ?,
                    co_maker_contact = ?,
                    co_maker_address = ?,
                    co_maker_relationship = ?,
                    updated_at = CURRENT_TIMESTAMP
                WHERE client_id = ?
            ");
            
            $stmt->execute([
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
                $_POST['co_maker_relationship'] ?? null,
                $client_id
            ]);
            
            // Log activity
            $stmt = $db->prepare("
                INSERT INTO activity_logs (user_id, action_type, table_affected, record_id, description)
                VALUES (?, 'UPDATE', 'clients', ?, ?)
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                $client_id,
                "Updated client: " . $_POST['first_name'] . " " . $_POST['last_name']
            ]);
            
            $db->commit();
            $success = true;
            
            // Redirect after success
            header("Location: clients.php?updated=1");
            exit;
            
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Error updating client: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Client - Rosario Lending</title>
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
                <h1 class="text-3xl font-bold text-gray-900">Edit Client</h1>
            </div>
            <p class="text-gray-500 ml-8">Update client information for <?php echo htmlspecialchars($client['first_name'] . ' ' . $client['last_name']); ?></p>
        </div>
        
        <!-- Success Message -->
        <?php if ($success): ?>
        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4 mb-6">
            <div class="flex items-start gap-3">
                <svg class="w-5 h-5 text-emerald-600 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                </svg>
                <div class="flex-1">
                    <p class="font-semibold text-emerald-900">Client updated successfully!</p>
                </div>
            </div>
        </div>
        <?php endif; ?>
        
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
        <form method="POST" action="">
            
            <!-- Account Information -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-6">Account Information</h2>
                <div class="grid grid-cols-3 gap-6">
                    <div>
                        <label class="form-label">Username</label>
                        <input type="text" value="<?php echo htmlspecialchars($client['username']); ?>" class="form-input bg-gray-50" disabled>
                        <p class="text-xs text-gray-500 mt-1">Username cannot be changed</p>
                    </div>
                    <div>
                        <label class="form-label">New Password</label>
                        <input type="password" name="password" class="form-input" placeholder="Leave blank to keep current">
                        <p class="text-xs text-gray-500 mt-1">Only fill if changing password</p>
                    </div>
                    <div>
                        <label class="form-label flex items-center gap-2">
                            <span>Account Status</span>
                        </label>
                        <label class="flex items-center gap-3 mt-3">
                            <input type="checkbox" name="is_active" <?php echo $client['is_active'] ? 'checked' : ''; ?> class="w-5 h-5 text-blue-600 rounded focus:ring-2 focus:ring-blue-500">
                            <span class="text-sm font-medium text-gray-700">Account is Active</span>
                        </label>
                    </div>
                </div>
            </div>
            
            <!-- Personal Information -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-6">Personal Information</h2>
                <div class="grid grid-cols-3 gap-6 mb-6">
                    <div>
                        <label class="form-label required-mark">First Name</label>
                        <input type="text" name="first_name" required value="<?php echo htmlspecialchars($client['first_name']); ?>" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">Middle Name</label>
                        <input type="text" name="middle_name" value="<?php echo htmlspecialchars($client['middle_name'] ?? ''); ?>" class="form-input">
                    </div>
                    <div>
                        <label class="form-label required-mark">Last Name</label>
                        <input type="text" name="last_name" required value="<?php echo htmlspecialchars($client['last_name']); ?>" class="form-input">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-6">
                    <div>
                        <label class="form-label required-mark">Date of Birth</label>
                        <input type="date" name="date_of_birth" required value="<?php echo htmlspecialchars($client['date_of_birth']); ?>" class="form-input">
                    </div>
                    <div>
                        <label class="form-label required-mark">Gender</label>
                        <select name="gender" required class="form-select">
                            <option value="">Select gender</option>
                            <option value="Male" <?php echo ($client['gender'] == 'Male') ? 'selected' : ''; ?>>Male</option>
                            <option value="Female" <?php echo ($client['gender'] == 'Female') ? 'selected' : ''; ?>>Female</option>
                            <option value="Other" <?php echo ($client['gender'] == 'Other') ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label required-mark">Civil Status</label>
                        <select name="civil_status" required class="form-select">
                            <option value="">Select status</option>
                            <option value="Single" <?php echo ($client['civil_status'] == 'Single') ? 'selected' : ''; ?>>Single</option>
                            <option value="Married" <?php echo ($client['civil_status'] == 'Married') ? 'selected' : ''; ?>>Married</option>
                            <option value="Widowed" <?php echo ($client['civil_status'] == 'Widowed') ? 'selected' : ''; ?>>Widowed</option>
                            <option value="Separated" <?php echo ($client['civil_status'] == 'Separated') ? 'selected' : ''; ?>>Separated</option>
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
                        <input type="text" name="contact_number" required value="<?php echo htmlspecialchars($client['contact_number']); ?>" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" value="<?php echo htmlspecialchars($client['email'] ?? ''); ?>" class="form-input">
                    </div>
                </div>
            </div>
            
            <!-- Address Information -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-6">Address Information</h2>
                <div class="mb-6">
                    <label class="form-label required-mark">Street Address</label>
                    <input type="text" name="street_address" required value="<?php echo htmlspecialchars($client['street_address']); ?>" class="form-input">
                </div>
                <div class="grid grid-cols-4 gap-6">
                    <div>
                        <label class="form-label required-mark">Barangay</label>
                        <input type="text" name="barangay" required value="<?php echo htmlspecialchars($client['barangay']); ?>" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">City</label>
                        <input type="text" name="city" value="<?php echo htmlspecialchars($client['city']); ?>" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">Province</label>
                        <input type="text" name="province" value="<?php echo htmlspecialchars($client['province']); ?>" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">Zip Code</label>
                        <input type="text" name="zip_code" value="<?php echo htmlspecialchars($client['zip_code'] ?? ''); ?>" class="form-input">
                    </div>
                </div>
            </div>
            
            <!-- Employment Information -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-6">Employment Information</h2>
                <div class="grid grid-cols-2 gap-6 mb-6">
                    <div>
                        <label class="form-label">Occupation</label>
                        <input type="text" name="occupation" value="<?php echo htmlspecialchars($client['occupation'] ?? ''); ?>" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">Employer Name</label>
                        <input type="text" name="employer_name" value="<?php echo htmlspecialchars($client['employer_name'] ?? ''); ?>" class="form-input">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-6">
                    <div>
                        <label class="form-label">Employment Status</label>
                        <select name="employment_status" class="form-select">
                            <option value="">Select status</option>
                            <option value="Employed" <?php echo ($client['employment_status'] == 'Employed') ? 'selected' : ''; ?>>Employed</option>
                            <option value="Self-Employed" <?php echo ($client['employment_status'] == 'Self-Employed') ? 'selected' : ''; ?>>Self-Employed</option>
                            <option value="Unemployed" <?php echo ($client['employment_status'] == 'Unemployed') ? 'selected' : ''; ?>>Unemployed</option>
                            <option value="Retired" <?php echo ($client['employment_status'] == 'Retired') ? 'selected' : ''; ?>>Retired</option>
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
                            <option value="Driver's License" <?php echo ($client['id_type'] == "Driver's License") ? 'selected' : ''; ?>>Driver's License</option>
                            <option value="SSS" <?php echo ($client['id_type'] == 'SSS') ? 'selected' : ''; ?>>SSS</option>
                            <option value="UMID" <?php echo ($client['id_type'] == 'UMID') ? 'selected' : ''; ?>>UMID</option>
                            <option value="PhilHealth" <?php echo ($client['id_type'] == 'PhilHealth') ? 'selected' : ''; ?>>PhilHealth</option>
                            <option value="Postal ID" <?php echo ($client['id_type'] == 'Postal ID') ? 'selected' : ''; ?>>Postal ID</option>
                            <option value="Voter's ID" <?php echo ($client['id_type'] == "Voter's ID") ? 'selected' : ''; ?>>Voter's ID</option>
                            <option value="National ID" <?php echo ($client['id_type'] == 'National ID') ? 'selected' : ''; ?>>National ID</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">ID Number</label>
                        <input type="text" name="id_number" value="<?php echo htmlspecialchars($client['id_number'] ?? ''); ?>" class="form-input">
                    </div>
                </div>
            </div>
            
            <!-- Credit Score -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-2">Credit Score</h2>
                <p class="text-sm text-gray-500 mb-6">Update the client's credit score (300-850)</p>
                <div class="max-w-xs">
                    <label class="form-label">Credit Score</label>
                    <input type="number" name="credit_score" min="300" max="850" value="<?php echo htmlspecialchars($client['credit_score'] ?? 600); ?>" class="form-input">
                </div>
            </div>
            
            <!-- Co-Maker Information -->
            <div class="form-section">
                <h2 class="text-xl font-bold text-gray-900 mb-2">Co-Maker Information</h2>
                <p class="text-sm text-gray-500 mb-6">Optional - Provide co-maker details if applicable</p>
                <div class="grid grid-cols-2 gap-6 mb-6">
                    <div>
                        <label class="form-label">Co-Maker Name</label>
                        <input type="text" name="co_maker_name" value="<?php echo htmlspecialchars($client['co_maker_name'] ?? ''); ?>" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">Co-Maker Contact</label>
                        <input type="text" name="co_maker_contact" value="<?php echo htmlspecialchars($client['co_maker_contact'] ?? ''); ?>" class="form-input">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-6">
                    <div>
                        <label class="form-label">Co-Maker Address</label>
                        <input type="text" name="co_maker_address" value="<?php echo htmlspecialchars($client['co_maker_address'] ?? ''); ?>" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">Relationship</label>
                        <input type="text" name="co_maker_relationship" value="<?php echo htmlspecialchars($client['co_maker_relationship'] ?? ''); ?>" class="form-input">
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
                            <path d="M7.707 10.293a1 1 0 10-1.414 1.414l3 3a1 1 0 001.414 0l3-3a1 1 0 00-1.414-1.414L11 11.586V6h5a2 2 0 012 2v7a2 2 0 01-2 2H4a2 2 0 01-2-2V8a2 2 0 012-2h5v5.586l-1.293-1.293zM9 4a1 1 0 012 0v2H9V4z"/>
                        </svg>
                        Save Changes
                    </button>
                </div>
            </div>
            
        </form>
        
    </div>
    
</body>
</html>