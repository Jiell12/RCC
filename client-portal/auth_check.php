<?php
/**
 * Client Portal Authentication Check
 * Include this at the top of every portal page
 */
require_once '../config/database.php';
require_once '../config/auth.php';

// Require client authentication
requireClient();

// Make sure client_id is set
if (!isset($_SESSION['client_id'])) {
    $client_id = getClientId($_SESSION['user_id']);
    if ($client_id) {
        $db = getDB();
        $stmt = $db->prepare("SELECT first_name, last_name, email FROM clients WHERE client_id = ?");
        $stmt->execute([$client_id]);
        $client = $stmt->fetch();
        
        $_SESSION['client_id'] = $client_id;
        $_SESSION['client_name'] = $client['first_name'] . ' ' . $client['last_name'];
        $_SESSION['client_email'] = $client['email'];
    } else {
        // No client account linked
        session_destroy();
        header("Location: index.php");
        exit;
    }
}
?>