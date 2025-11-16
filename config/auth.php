<?php
/**
 * Authentication Functions
 * Loan Management System
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_type']);
}

// Check if user is admin
function isAdmin() {
    return isLoggedIn() && $_SESSION['user_type'] === 'admin';
}

// Check if user is client
function isClient() {
    return isLoggedIn() && $_SESSION['user_type'] === 'client';
}

// Require login
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: /login.php');
        exit();
    }
}

// Require admin
function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        header('Location: /admin/dashboard.php');
        exit();
    }
}

// Require client
function requireClient() {
    requireLogin();
    if (!isClient()) {
        header('Location: /client-portal/dashboard.php');
        exit();
    }
}

// Login user
function loginUser($user_id, $username, $user_type, $email = null) {
    $_SESSION['user_id'] = $user_id;
    $_SESSION['username'] = $username;
    $_SESSION['user_type'] = $user_type;
    $_SESSION['email'] = $email;
    $_SESSION['login_time'] = time();
    
    // Update last login
    $db = getDB();
    $stmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
    $stmt->execute([$user_id]);
    
    // Log activity
    logActivity('login', 'User logged in');
}

// Logout user
function logoutUser() {
    // Log activity before destroying session
    if (isLoggedIn()) {
        logActivity('logout', 'User logged out');
    }
    
    session_destroy();
    header('Location: /login.php');
    exit();
}

// Get current user ID
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

// Get current username
function getCurrentUsername() {
    return $_SESSION['username'] ?? null;
}

// Get current user email
function getCurrentUserEmail() {
    return $_SESSION['email'] ?? null;
}

// Get current user type
function getCurrentUserType() {
    return $_SESSION['user_type'] ?? null;
}

// Verify login credentials
function verifyLogin($username, $password) {
    $db = getDB();
    
    // Find user by username
    $stmt = $db->prepare("SELECT * FROM users WHERE username = ? AND is_active = true LIMIT 1");
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    
    if (!$user) {
        return ['success' => false, 'message' => 'Invalid username or password'];
    }
    
    // Verify password (using MD5 for demo - use password_hash in production)
    if (md5($password) !== $user['password']) {
        return ['success' => false, 'message' => 'Invalid username or password'];
    }
    
    return [
        'success' => true,
        'user' => $user
    ];
}

// Get client ID from user ID
function getClientId($user_id) {
    $db = getDB();
    $stmt = $db->prepare("SELECT client_id FROM clients WHERE user_id = ? LIMIT 1");
    $stmt->execute([$user_id]);
    $result = $stmt->fetch();
    
    return $result ? $result['client_id'] : null;
}

// Log activity
function logActivity($action_type, $description, $table_affected = null, $record_id = null) {
    if (!isLoggedIn()) return;
    
    $user_id = getCurrentUserId();
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;
    
    $db = getDB();
    $stmt = $db->prepare("INSERT INTO activity_logs (user_id, action_type, table_affected, record_id, description, ip_address) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$user_id, $action_type, $table_affected, $record_id, $description, $ip_address]);
}

// Sanitize input
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Generate CSRF token
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Verify CSRF token
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
?>