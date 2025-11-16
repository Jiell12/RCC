<?php
/**
 * Database Schema Checker
 * Run this to see actual column names in your tables
 */

require_once '../config/database.php';

$db = getDB();

echo "=== CHECKING DATABASE SCHEMA ===\n\n";

// Check clients table
echo "CLIENTS TABLE COLUMNS:\n";
echo str_repeat("-", 50) . "\n";
$stmt = $db->query("
    SELECT column_name, data_type 
    FROM information_schema.columns 
    WHERE table_name = 'clients' 
    ORDER BY ordinal_position
");
while ($col = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $col['column_name'] . " (" . $col['data_type'] . ")\n";
}

echo "\n\nLOANS TABLE COLUMNS:\n";
echo str_repeat("-", 50) . "\n";
$stmt = $db->query("
    SELECT column_name, data_type 
    FROM information_schema.columns 
    WHERE table_name = 'loans' 
    ORDER BY ordinal_position
");
while ($col = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $col['column_name'] . " (" . $col['data_type'] . ")\n";
}

echo "\n\nPAYMENT_SCHEDULE TABLE COLUMNS:\n";
echo str_repeat("-", 50) . "\n";
$stmt = $db->query("
    SELECT column_name, data_type 
    FROM information_schema.columns 
    WHERE table_name = 'payment_schedule' 
    ORDER BY ordinal_position
");
while ($col = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $col['column_name'] . " (" . $col['data_type'] . ")\n";
}

echo "\n\nPAYMENTS TABLE COLUMNS:\n";
echo str_repeat("-", 50) . "\n";
$stmt = $db->query("
    SELECT column_name, data_type 
    FROM information_schema.columns 
    WHERE table_name = 'payments' 
    ORDER BY ordinal_position
");
while ($col = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo $col['column_name'] . " (" . $col['data_type'] . ")\n";
}

echo "\n=== DONE ===\n";
?>