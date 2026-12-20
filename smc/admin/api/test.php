<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

// Use absolute path
$conn_file = $_SERVER['DOCUMENT_ROOT'] . '/db/db_con.php';

if (!file_exists($conn_file)) {
    http_response_code(500);
    echo json_encode([
        'status' => false, 
        'message' => 'Database connection file not found',
        'path_tried' => $conn_file
    ]);
    exit;
}

require_once $conn_file;

if (!isset($pdo) || !$pdo) {
    http_response_code(500);
    echo json_encode(['status' => false, 'message' => 'DB connection failed']);
    exit;
}

echo json_encode([
    'status' => true,
    'message' => 'Database connection successful!',
    'pdo_connected' => true
]);
?>