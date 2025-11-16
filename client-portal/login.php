<?php
/**
 * Client Portal - Login (Apple-Inspired Clean Design)
 * Rosario Community Credit
 */
require_once '../config/database.php';
require_once '../config/auth.php';

// If already logged in as client, redirect to dashboard
if (isClient()) {
    header("Location: dashboard.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    
    if (empty($username) || empty($password)) {
        $error = "Please enter both username and password";
    } else {
        // Use your existing verifyLogin function
        $result = verifyLogin($username, $password);
        
        if ($result['success']) {
            $user = $result['user'];
            
            // Check if user is a client
            if ($user['user_type'] === 'client') {
                // Get client_id
                $client_id = getClientId($user['user_id']);
                
                if ($client_id) {
                    // Use your existing loginUser function
                    loginUser($user['user_id'], $user['username'], $user['user_type'], $user['email'] ?? null);
                    
                    // Set additional client session variables
                    $db = getDB();
                    $stmt = $db->prepare("SELECT first_name, last_name, email FROM clients WHERE client_id = ?");
                    $stmt->execute([$client_id]);
                    $client = $stmt->fetch();
                    
                    $_SESSION['client_id'] = $client_id;
                    $_SESSION['client_name'] = $client['first_name'] . ' ' . $client['last_name'];
                    $_SESSION['client_email'] = $client['email'];
                    
                    header("Location: dashboard.php");
                    exit;
                } else {
                    $error = "Client account not found";
                }
            } else {
                $error = "This account does not have client portal access";
            }
        } else {
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="RCC Portal">
    <meta name="theme-color" content="#000000">
    <link rel="apple-touch-icon" href="assets/icon.png">
    <title>Client Portal - RCC</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
            -webkit-tap-highlight-color: transparent;
        }
        
        body {
            background: #ffffff;
        }
        
        /* Smooth Animations */
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .fade-in {
            animation: fadeIn 0.6s ease-out forwards;
            opacity: 0;
        }
        
        .delay-1 { animation-delay: 0.1s; }
        .delay-2 { animation-delay: 0.2s; }
        .delay-3 { animation-delay: 0.3s; }
        .delay-4 { animation-delay: 0.4s; }
        
        /* Input Styles */
        .custom-input {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .custom-input:focus {
            border-color: #000000;
            box-shadow: 0 0 0 3px rgba(0, 0, 0, 0.1);
        }
        
        /* Button Styles */
        .btn-primary {
            background: #000000;
            color: #ffffff;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .btn-primary:hover {
            background: #1a1a1a;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }
        
        .btn-primary:active {
            transform: translateY(0);
        }
        
        /* Checkbox Custom Style */
        .custom-checkbox:checked {
            background-color: #000000;
            border-color: #000000;
        }
        
        /* Alert Animations */
        .alert-enter {
            animation: slideDown 0.3s ease-out;
        }
        
        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Logo Animation */
        @keyframes subtlePulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.02); }
        }
        
        .logo-animate {
            animation: subtlePulse 3s ease-in-out infinite;
        }
        
        /* Safe area for notched devices */
        .safe-area-top {
            padding-top: env(safe-area-inset-top);
        }
        
        .safe-area-bottom {
            padding-bottom: env(safe-area-inset-bottom);
        }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center px-6 py-12 bg-gray-50 safe-area-top safe-area-bottom">

    <div class="w-full max-w-md">
        
        <!-- Logo/Header -->
        <div class="text-center mb-10 fade-in">
            <div class="inline-flex items-center justify-center w-16 h-16 bg-black rounded-2xl mb-4 logo-animate">
                <svg class="w-8 h-8 text-white" fill="currentColor" viewBox="0 0 20 20">
                    <path d="M4 4a2 2 0 00-2 2v1h16V6a2 2 0 00-2-2H4z"/>
                    <path fill-rule="evenodd" d="M18 9H2v5a2 2 0 002 2h12a2 2 0 002-2V9zM4 13a1 1 0 011-1h1a1 1 0 110 2H5a1 1 0 01-1-1zm5-1a1 1 0 100 2h1a1 1 0 100-2H9z" clip-rule="evenodd"/>
                </svg>
            </div>
            <h1 class="text-2xl font-semibold text-black mb-2">Client Portal</h1>
            <p class="text-sm text-gray-500">Rosario Community Credit</p>
        </div>
        
        <!-- Login Card -->
        <div class="bg-white rounded-3xl shadow-sm border border-gray-200 p-10 fade-in delay-1">
            
            <!-- Title -->
            <div class="mb-8">
                <h2 class="text-2xl font-semibold text-black mb-2">Welcome back</h2>
                <p class="text-sm text-gray-600">Sign in to access your account</p>
            </div>
            
            <!-- Error Message -->
            <?php if ($error): ?>
            <div class="mb-6 p-4 bg-black rounded-2xl alert-enter">
                <div class="flex items-start gap-3">
                    <svg class="w-5 h-5 text-white flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                    </svg>
                    <span class="text-white text-sm"><?php echo htmlspecialchars($error); ?></span>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Login Form -->
            <form method="POST" class="space-y-5">
                
                <!-- Username -->
                <div>
                    <label for="username" class="block text-sm font-medium text-black mb-2">
                        Username
                    </label>
                    <input 
                        type="text" 
                        id="username"
                        name="username" 
                        required
                        autocomplete="username"
                        autofocus
                        class="custom-input w-full px-4 py-3 border border-gray-300 rounded-xl outline-none"
                        placeholder="Enter your username"
                    >
                </div>
                
                <!-- Password -->
                <div>
                    <label for="password" class="block text-sm font-medium text-black mb-2">
                        Password
                    </label>
                    <div class="relative">
                        <input 
                            type="password" 
                            id="password" 
                            name="password" 
                            required
                            autocomplete="current-password"
                            class="custom-input w-full px-4 py-3 pr-12 border border-gray-300 rounded-xl outline-none"
                            placeholder="Enter your password"
                        >
                        <button 
                            type="button" 
                            onclick="togglePassword()" 
                            class="absolute right-4 top-1/2 -translate-y-1/2 text-gray-400 hover:text-black transition-colors"
                        >
                            <svg id="eye-open" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                            </svg>
                            <svg id="eye-closed" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                            </svg>
                        </button>
                    </div>
                </div>
                
                <!-- Remember Me -->
                <div class="flex items-center">
                    <label class="flex items-center gap-2 cursor-pointer select-none group">
                        <input 
                            type="checkbox" 
                            name="remember"
                            class="custom-checkbox w-4 h-4 text-black bg-gray-100 border-gray-300 rounded focus:ring-2 focus:ring-black cursor-pointer"
                        >
                        <span class="text-sm text-gray-700 group-hover:text-black transition-colors">Remember me</span>
                    </label>
                </div>
                
                <!-- Login Button -->
                <button 
                    type="submit" 
                    class="btn-primary w-full font-medium py-3.5 rounded-xl"
                >
                    Sign in to Portal
                </button>
                
            </form>
            
            <!-- Divider -->
            <div class="relative my-8">
                <div class="absolute inset-0 flex items-center">
                    <div class="w-full border-t border-gray-200"></div>
                </div>
                <div class="relative flex justify-center text-sm">
                    <span class="px-4 bg-white text-gray-500">Need help?</span>
                </div>
            </div>
            
            <!-- Help Section -->
            <div class="text-center">
                <p class="text-sm text-gray-600 leading-relaxed">
                    Contact your loan officer or visit<br/>
                    <span class="font-semibold text-black">Rosario Lending Office</span>
                </p>
            </div>
            
        </div>
        
        <!-- Install Prompt for PWA -->
        <div id="installPrompt" class="mt-6 bg-gray-100 rounded-2xl p-4 text-center border border-gray-200 fade-in delay-2" style="display: none;">
            <div class="flex items-center justify-center gap-2 mb-2">
                <svg class="w-5 h-5 text-black" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zM6.293 6.707a1 1 0 010-1.414l3-3a1 1 0 011.414 0l3 3a1 1 0 01-1.414 1.414L11 5.414V13a1 1 0 11-2 0V5.414L7.707 6.707a1 1 0 01-1.414 0z" clip-rule="evenodd"/>
                </svg>
                <p class="text-sm font-semibold text-black">Add to Home Screen</p>
            </div>
            <p class="text-xs text-gray-600">For quick access, tap Share then "Add to Home Screen"</p>
        </div>
        
        <!-- Navigation Links -->
        <div class="mt-8 flex items-center justify-center gap-6 fade-in delay-3">
            <a href="../login.php" class="text-sm text-gray-600 hover:text-black transition-colors inline-flex items-center gap-1">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                </svg>
                <span>Admin Portal</span>
            </a>
            <span class="text-gray-300">|</span>
            <a href="../index.php" class="text-sm text-gray-600 hover:text-black transition-colors">
                Home
            </a>
        </div>
        
        <!-- Footer -->
        <div class="mt-12 text-center text-xs text-gray-500 fade-in delay-4">
            <p>&copy; <?php echo date('Y'); ?> RCC. All rights reserved.</p>
            <p class="mt-1">Rosario, Batangas, Philippines</p>
        </div>
        
    </div>

    <script>
        // Toggle password visibility
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const eyeOpen = document.getElementById('eye-open');
            const eyeClosed = document.getElementById('eye-closed');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                eyeOpen.classList.add('hidden');
                eyeClosed.classList.remove('hidden');
            } else {
                passwordInput.type = 'password';
                eyeOpen.classList.remove('hidden');
                eyeClosed.classList.add('hidden');
            }
        }

        // Form validation with haptic feedback
        document.querySelector('form').addEventListener('submit', function(e) {
            const username = document.querySelector('input[name="username"]').value.trim();
            const password = document.querySelector('input[name="password"]').value;
            
            if (!username || !password) {
                e.preventDefault();
                
                // Haptic feedback for mobile
                if (navigator.vibrate) {
                    navigator.vibrate(200);
                }
                
                // Create custom alert
                const alertDiv = document.createElement('div');
                alertDiv.className = 'mb-6 p-4 bg-black rounded-2xl alert-enter';
                alertDiv.innerHTML = `
                    <div class="flex items-start gap-3">
                        <svg class="w-5 h-5 text-white flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                        </svg>
                        <span class="text-white text-sm">Please fill in all fields</span>
                    </div>
                `;
                const form = document.querySelector('form');
                form.parentNode.insertBefore(alertDiv, form);
                
                // Auto remove after 5 seconds
                setTimeout(() => {
                    alertDiv.style.transition = 'opacity 0.3s ease';
                    alertDiv.style.opacity = '0';
                    setTimeout(() => alertDiv.remove(), 300);
                }, 5000);
            }
        });

        // Auto-hide error messages
        setTimeout(function() {
            const errorAlert = document.querySelector('.alert-enter');
            if (errorAlert && errorAlert.classList.contains('bg-black')) {
                errorAlert.style.transition = 'opacity 0.3s ease';
                errorAlert.style.opacity = '0';
                setTimeout(() => errorAlert.remove(), 300);
            }
        }, 5000);

        // Prevent zoom on input focus (iOS)
        document.querySelectorAll('input').forEach(input => {
            input.addEventListener('focus', function() {
                const viewport = document.querySelector('meta[name="viewport"]');
                viewport.setAttribute('content', 
                    'width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no');
            });
        });

        // PWA Install Prompt
        let deferredPrompt;
        const installPrompt = document.getElementById('installPrompt');
        
        window.addEventListener('beforeinstallprompt', (e) => {
            e.preventDefault();
            deferredPrompt = e;
            
            // Show install prompt
            if (installPrompt) {
                installPrompt.style.display = 'block';
                installPrompt.style.cursor = 'pointer';
                
                installPrompt.addEventListener('click', async () => {
                    if (deferredPrompt) {
                        deferredPrompt.prompt();
                        const { outcome } = await deferredPrompt.userChoice;
                        
                        if (outcome === 'accepted') {
                            console.log('User accepted the install prompt');
                        }
                        deferredPrompt = null;
                        installPrompt.style.display = 'none';
                    }
                });
            }
        });

        // Hide install prompt if already installed
        if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true) {
            if (installPrompt) {
                installPrompt.style.display = 'none';
            }
        }
    </script>
    
</body>
</html>