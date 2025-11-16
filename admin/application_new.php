<?php
/**
 * New Loan Application
 * Loan Management System - Rosario, Batangas
 * Updated: Interest deducted before disbursement
 */

require_once '../config/database.php';
require_once '../config/auth.php';

requireAdmin();

$admin_name = getCurrentUsername();
$db = getDB();

$errors = [];
$success = false;

// Get all active clients for dropdown
$stmt = $db->query("
    SELECT client_id, first_name, last_name, credit_score 
    FROM clients 
    ORDER BY first_name, last_name
");
$clients = $stmt->fetchAll();

// Get default interest rate from settings
$stmt = $db->query("SELECT setting_value FROM system_settings WHERE setting_key = 'default_interest_rate'");
$default_interest_rate = $stmt->fetch()['setting_value'] ?? 5.00;

// Default values
$default_amount = 25000;
$default_term_days = 100;
$default_term_months = 1;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate required fields
    $required_fields = ['client_id', 'loan_amount', 'interest_rate', 'payment_frequency'];
    
    foreach ($required_fields as $field) {
        if (empty($_POST[$field])) {
            $errors[] = ucwords(str_replace('_', ' ', $field)) . " is required";
        }
    }
    
    // Validate term based on payment frequency
    if ($_POST['payment_frequency'] === 'daily' && empty($_POST['term_days'])) {
        $errors[] = "Term in days is required for daily payments";
    }
    if ($_POST['payment_frequency'] === 'monthly' && empty($_POST['term_months'])) {
        $errors[] = "Term in months is required for monthly payments";
    }
    
    if (empty($errors)) {
        try {
            $db->beginTransaction();
            
            // Calculate interest deduction (interest is deducted upfront)
            $principal = floatval($_POST['loan_amount']);
            $interestRate = floatval($_POST['interest_rate']) / 100;
            $interestAmount = $principal * $interestRate;
            $disbursementAmount = $principal - $interestAmount;
            
            // Insert loan application
            $stmt = $db->prepare("
                INSERT INTO loan_applications (
                    client_id, loan_amount, interest_rate, 
                    term_days, term_months, payment_frequency,
                    loan_purpose, collateral_description,
                    application_status, application_date, admin_notes
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', CURRENT_TIMESTAMP, ?)
            ");
            
            $stmt->execute([
                $_POST['client_id'],
                $_POST['loan_amount'],
                $_POST['interest_rate'],
                $_POST['payment_frequency'] === 'daily' ? $_POST['term_days'] : null,
                $_POST['payment_frequency'] === 'monthly' ? $_POST['term_months'] : null,
                $_POST['payment_frequency'],
                $_POST['loan_purpose'] ?? null,
                $_POST['collateral_description'] ?? null,
                $_POST['admin_notes'] ?? null
            ]);
            
            $application_id = $db->lastInsertId();
            
            // Log activity
            $stmt = $db->prepare("
                INSERT INTO activity_logs (user_id, action_type, table_affected, record_id, description)
                VALUES (?, 'CREATE', 'loan_applications', ?, ?)
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                $application_id,
                "Created loan application #" . $application_id . " - Disbursement: ₱" . number_format($disbursementAmount, 2)
            ]);
            
            $db->commit();
            
            // Redirect to applications page
            header("Location: applications.php?success=1");
            exit;
            
        } catch (Exception $e) {
            $db->rollBack();
            $errors[] = "Error creating application: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>New Application - Rosario Lending</title>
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
        
        .calculation-preview {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 16px;
            padding: 24px;
            color: white;
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.3);
        }
        
        .calc-item {
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(10px);
            border-radius: 12px;
            padding: 16px;
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        .highlight-amount {
            background: rgba(255, 255, 255, 0.25);
            border: 2px solid rgba(255, 255, 255, 0.4);
        }
        
        /* Loading Animation */
        .loader {
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-top: 3px solid white;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            animation: spin 0.8s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .fade-in {
            animation: fadeIn 0.4s ease-out;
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
                        <a href="applications.php" class="text-white font-medium">Applications</a>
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
    <div class="max-w-6xl mx-auto p-8">
        
        <!-- Header -->
        <div class="mb-8">
            <div class="flex items-center gap-3 mb-2">
                <a href="applications.php" class="text-gray-400 hover:text-gray-600">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                    </svg>
                </a>
                <h1 class="text-3xl font-bold text-gray-900">New Loan Application</h1>
            </div>
            <p class="text-gray-500 ml-8">Create a new loan application for a client</p>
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
        
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            
            <!-- Left Column - Form -->
            <div class="lg:col-span-2">
                <form method="POST" action="" id="loanForm">
                    
                    <!-- Client Selection -->
                    <div class="form-section">
                        <h2 class="text-xl font-bold text-gray-900 mb-6">Client Information</h2>
                        <div>
                            <label class="form-label required-mark">Select Client</label>
                            <select name="client_id" required class="form-select">
                                <option value="">-- Select Client --</option>
                                <?php foreach ($clients as $client): ?>
                                <option value="<?php echo $client['client_id']; ?>" data-credit-score="<?php echo $client['credit_score']; ?>">
                                    <?php echo htmlspecialchars($client['first_name'] . ' ' . $client['last_name']); ?> 
                                    (Credit Score: <?php echo $client['credit_score']; ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="text-xs text-gray-500 mt-2">Select the client applying for the loan</p>
                        </div>
                    </div>
                    
                    <!-- Loan Details -->
                    <div class="form-section">
                        <h2 class="text-xl font-bold text-gray-900 mb-6">Loan Details</h2>
                        <div class="grid grid-cols-2 gap-6 mb-6">
                            <div>
                                <label class="form-label required-mark">Loan Amount (Principal)</label>
                                <input type="number" name="loan_amount" id="loan_amount" required step="0.01" min="1000" 
                                       value="<?php echo $default_amount; ?>"
                                       class="form-input" placeholder="25000.00" oninput="calculateLoanDetails()">
                            </div>
                            <div>
                                <label class="form-label required-mark">Interest Rate (%)</label>
                                <input type="number" name="interest_rate" id="interest_rate" required step="0.01" min="0" max="10"
                                       value="<?php echo $default_interest_rate; ?>" 
                                       class="form-input" placeholder="5.00" oninput="calculateLoanDetails()">
                                <p class="text-xs text-gray-500 mt-1">Interest deducted before disbursement</p>
                            </div>
                        </div>
                        
                        <div class="grid grid-cols-2 gap-6">
                            <div>
                                <label class="form-label required-mark">Payment Frequency</label>
                                <select name="payment_frequency" id="payment_frequency" required class="form-select" onchange="toggleTermFields(this.value)">
                                    <option value="">-- Select --</option>
                                    <option value="daily">Daily</option>
                                    <option value="monthly">Monthly</option>
                                </select>
                            </div>
                            <div id="term_days_field" style="display: none;">
                                <label class="form-label">Term (Days)</label>
                                <input type="number" name="term_days" id="term_days" min="1" 
                                       value="<?php echo $default_term_days; ?>"
                                       class="form-input" placeholder="100" oninput="calculateLoanDetails()">
                            </div>
                            <div id="term_months_field" style="display: none;">
                                <label class="form-label">Term (Months)</label>
                                <input type="number" name="term_months" id="term_months" min="1" 
                                       value="<?php echo $default_term_months; ?>"
                                       class="form-input" placeholder="1" oninput="calculateLoanDetails()">
                            </div>
                        </div>
                    </div>
                    
                    <!-- Loan Purpose -->
                    <div class="form-section">
                        <h2 class="text-xl font-bold text-gray-900 mb-6">Purpose & Collateral</h2>
                        <div class="mb-6">
                            <label class="form-label">Loan Purpose</label>
                            <textarea name="loan_purpose" rows="3" class="form-input" 
                                      placeholder="Describe the purpose of this loan..."></textarea>
                        </div>
                        
                        <div>
                            <label class="form-label">Collateral Description</label>
                            <textarea name="collateral_description" rows="3" class="form-input" 
                                      placeholder="Describe the collateral (if any)..."></textarea>
                        </div>
                    </div>
                    
                    <!-- Admin Notes -->
                    <div class="form-section">
                        <h2 class="text-xl font-bold text-gray-900 mb-6">Admin Notes</h2>
                        <textarea name="admin_notes" rows="4" class="form-input" 
                                  placeholder="Internal notes about this application (optional)..."></textarea>
                    </div>
                    
                    <!-- Submit Buttons -->
                    <div class="flex items-center justify-between pt-6">
                        <a href="applications.php" class="px-6 py-3 text-gray-600 hover:text-gray-900 font-medium transition-colors">
                            ← Back to Applications
                        </a>
                        <div class="flex gap-4">
                            <a href="applications.php" class="px-8 py-3 border-2 border-gray-300 text-gray-700 rounded-lg font-semibold hover:bg-gray-50 transition-colors">
                                Cancel
                            </a>
                            <button type="submit" id="submitBtn" class="px-8 py-3 bg-emerald-600 text-white rounded-lg font-semibold hover:bg-emerald-700 transition-colors flex items-center gap-2">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                </svg>
                                <span id="btnText">Create Application</span>
                                <div id="btnLoader" class="loader hidden"></div>
                            </button>
                        </div>
                    </div>
                    
                </form>
            </div>
            
            <!-- Right Column - Calculation Preview -->
            <div class="lg:col-span-1">
                <div class="sticky top-8">
                    <div id="calculationPreview" class="calculation-preview">
                        <div class="flex items-center justify-between mb-6">
                            <h3 class="text-xl font-bold">Loan Summary</h3>
                            <div id="calcLoader" class="loader" style="display: none;"></div>
                        </div>
                        
                        <div id="previewContent" class="space-y-4 opacity-50">
                            <div class="calc-item">
                                <p class="text-xs text-white/70 mb-1">Principal Amount</p>
                                <p class="text-2xl font-bold" id="preview_principal">₱25,000.00</p>
                            </div>
                            
                            <div class="calc-item">
                                <p class="text-xs text-white/70 mb-1">Interest Rate</p>
                                <p class="text-lg font-semibold" id="preview_rate">5.00%</p>
                            </div>
                            
                            <div class="calc-item">
                                <p class="text-xs text-white/70 mb-1">Interest Amount (Deducted)</p>
                                <p class="text-xl font-bold text-red-200" id="preview_interest">- ₱1,250.00</p>
                            </div>
                            
                            <div class="calc-item highlight-amount">
                                <p class="text-xs text-white/90 mb-1 font-semibold">💰 Amount to Disburse</p>
                                <p class="text-3xl font-bold" id="preview_disbursement">₱23,750.00</p>
                                <p class="text-xs text-white/70 mt-1">This is what the client receives</p>
                            </div>
                            
                            <div class="calc-item">
                                <p class="text-xs text-white/70 mb-1">Payment Term</p>
                                <p class="text-lg font-semibold" id="preview_term">-</p>
                            </div>
                            
                            <div class="calc-item">
                                <p class="text-xs text-white/70 mb-1">Payment Schedule</p>
                                <p class="text-lg font-semibold" id="preview_schedule">-</p>
                            </div>
                            
                            <div class="calc-item">
                                <p class="text-xs text-white/70 mb-1">Payment Per Period</p>
                                <p class="text-2xl font-bold" id="preview_payment">₱0.00</p>
                            </div>
                        </div>
                        
                        <div class="mt-6 p-4 bg-white/10 rounded-lg border border-white/20">
                            <p class="text-xs text-white/80 leading-relaxed">
                                <strong>💡 Note:</strong> Interest is deducted from the principal before disbursement. The client receives the disbursement amount but pays back the full principal amount.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
            
        </div>
    </div>
    
    <script>
        let calculationTimeout;
        
        function toggleTermFields(frequency) {
            const daysField = document.getElementById('term_days_field');
            const monthsField = document.getElementById('term_months_field');
            const daysInput = document.querySelector('[name="term_days"]');
            const monthsInput = document.querySelector('[name="term_months"]');
            
            if (frequency === 'daily') {
                daysField.style.display = 'block';
                monthsField.style.display = 'none';
                daysInput.required = true;
                monthsInput.required = false;
            } else if (frequency === 'monthly') {
                daysField.style.display = 'none';
                monthsField.style.display = 'block';
                daysInput.required = false;
                monthsInput.required = true;
            } else {
                daysField.style.display = 'none';
                monthsField.style.display = 'none';
                daysInput.required = false;
                monthsInput.required = false;
            }
            
            calculateLoanDetails();
        }
        
        function calculateLoanDetails() {
            // Show loader
            document.getElementById('calcLoader').style.display = 'block';
            document.getElementById('previewContent').style.opacity = '0.5';
            
            // Clear previous timeout
            clearTimeout(calculationTimeout);
            
            // Debounce calculation
            calculationTimeout = setTimeout(() => {
                const principal = parseFloat(document.getElementById('loan_amount').value) || 0;
                const interestRate = parseFloat(document.getElementById('interest_rate').value) || 0;
                const frequency = document.getElementById('payment_frequency').value;
                const termDays = parseInt(document.getElementById('term_days').value) || 0;
                const termMonths = parseInt(document.getElementById('term_months').value) || 0;
                
                if (principal > 0 && interestRate > 0) {
                    // Calculate interest (deducted upfront)
                    const interestAmount = principal * (interestRate / 100);
                    const disbursementAmount = principal - interestAmount;
                    
                    // Update preview
                    document.getElementById('preview_principal').textContent = '₱' + principal.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    document.getElementById('preview_rate').textContent = interestRate.toFixed(2) + '%';
                    document.getElementById('preview_interest').textContent = '- ₱' + interestAmount.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    document.getElementById('preview_disbursement').textContent = '₱' + disbursementAmount.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    
                    // Calculate payment schedule
                    let paymentPerPeriod = 0;
                    let termText = '-';
                    let scheduleText = '-';
                    
                    if (frequency === 'daily' && termDays > 0) {
                        paymentPerPeriod = principal / termDays;
                        termText = termDays + ' days';
                        scheduleText = 'Daily payments';
                    } else if (frequency === 'monthly' && termMonths > 0) {
                        paymentPerPeriod = principal / termMonths;
                        termText = termMonths + ' month' + (termMonths > 1 ? 's' : '');
                        scheduleText = 'Monthly payments';
                    }
                    
                    document.getElementById('preview_term').textContent = termText;
                    document.getElementById('preview_schedule').textContent = scheduleText;
                    document.getElementById('preview_payment').textContent = '₱' + paymentPerPeriod.toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                    
                    // Animate preview
                    document.getElementById('previewContent').classList.remove('opacity-50');
                    document.getElementById('previewContent').classList.add('fade-in', 'opacity-100');
                } else {
                    document.getElementById('previewContent').classList.add('opacity-50');
                    document.getElementById('previewContent').classList.remove('opacity-100');
                }
                
                // Hide loader
                setTimeout(() => {
                    document.getElementById('calcLoader').style.display = 'none';
                }, 300);
            }, 500);
        }
        
        // Form submission with loading
        document.getElementById('loanForm').addEventListener('submit', function(e) {
            const submitBtn = document.getElementById('submitBtn');
            const btnText = document.getElementById('btnText');
            const btnLoader = document.getElementById('btnLoader');
            
            // Show loading state
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-75', 'cursor-not-allowed');
            btnText.textContent = 'Creating...';
            btnLoader.classList.remove('hidden');
        });
        
        // Calculate on page load with default values
        window.addEventListener('load', function() {
            calculateLoanDetails();
        });
    </script>
    
</body>
</html>