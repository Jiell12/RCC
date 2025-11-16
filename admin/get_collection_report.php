<?php
/**
 * Daily Collection Report API
 * Returns payment collection data for specified date range
 */

require_once '../config/database.php';
require_once '../config/auth.php';

// Ensure user is authenticated
requireAdmin();

header('Content-Type: application/json');

$db = getDB();

// Get date parameters
$from_date = $_GET['from'] ?? null;
$to_date = $_GET['to'] ?? null;

if (!$from_date || !$to_date) {
    echo json_encode([
        'success' => false,
        'message' => 'Please provide both from and to dates'
    ]);
    exit;
}

try {
    // Validate dates
    $from = new DateTime($from_date);
    $to = new DateTime($to_date);
    
    if ($from > $to) {
        echo json_encode([
            'success' => false,
            'message' => 'From date cannot be later than To date'
        ]);
        exit;
    }

    // Get collection report data
    $stmt = $db->prepare("
        SELECT 
            CONCAT(c.first_name, ' ', c.last_name) as client_name,
            p.payment_date as date_paid,
            c.credit_score,
            p.payment_amount as paid_amount,
            l.outstanding_balance,
            l.loan_id,
            (
                SELECT COUNT(*) 
                FROM payment_schedule ps 
                WHERE ps.loan_id = l.loan_id 
                AND ps.payment_status IN ('pending', 'partial')
            ) as pending_payments
        FROM payments p
        JOIN loans l ON p.loan_id = l.loan_id
        JOIN clients c ON l.client_id = c.client_id
        WHERE p.payment_date BETWEEN ? AND ?
        ORDER BY p.payment_date DESC, c.last_name ASC
    ");
    
    $stmt->execute([$from_date, $to_date]);
    $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format the data
    $formatted_data = array_map(function($row) {
        return [
            'client_name' => $row['client_name'],
            'date_paid' => $row['date_paid'],
            'credit_score' => $row['credit_score'] ?? 'N/A',
            'paid_amount' => number_format((float)$row['paid_amount'], 2, '.', ''),
            'outstanding_balance' => number_format((float)$row['outstanding_balance'], 2, '.', ''),
            'pending_payments' => (int)$row['pending_payments']
        ];
    }, $report_data);
    
    echo json_encode([
        'success' => true,
        'report' => $formatted_data,
        'from_date' => $from_date,
        'to_date' => $to_date,
        'total_records' => count($formatted_data)
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error generating report: ' . $e->getMessage()
    ]);
}