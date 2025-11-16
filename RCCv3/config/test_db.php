<?php
require 'database.php';

try {
    $db = getDB(); // Get the connection
    echo "Connected successfully to " . Database::getInstance()->getType() . "<br>";

    // Test a simple query
    $result = fetchAll("SELECT * FROM system_settings LIMIT 3");
    echo "<pre>";
    print_r($result);
    echo "</pre>";
} catch (Exception $e) {
    echo "Connection failed: " . $e->getMessage();
}
?>
