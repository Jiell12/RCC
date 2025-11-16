<?php
/**
 * Logout Handler
 * Loan Management System - Rosario, Batangas
 */

require_once '../config/database.php';
require_once '../config/auth.php';

// Log the logout activity before destroying session
if (isLoggedIn()) {
    logActivity('logout', 'User logged out');
}

// Destroy the session
session_destroy();

// Clear remember me cookie if exists
if (isset($_COOKIE['remember_user'])) {
    setcookie('remember_user', '', time() - 3600, '/');
}


// Redirect to login page with success message
// Redirect to login page with success message
header('Location: ../login.php?logout=success');
exit();

exit();

exit();
?>