<?php
// Database connection settings — adjust for your XAMPP / hosting environment
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'sports_rental';

$conn = new mysqli($db_host, $db_user, $db_pass, $db_name);

if ($conn->connect_error) {
    die(json_encode([
        'success' => false,
        'message' => 'Database connection failed: ' . $conn->connect_error
    ]));
}