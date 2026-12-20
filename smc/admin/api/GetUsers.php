<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
header('Content-Type: application/json');
require_once __DIR__ . '/db.php';

// Optional search
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

try {
    $sql = "SELECT 
                id, 
                email,
                CONCAT(first_name, ' ', last_name) AS full_name
            FROM users_new 
            WHERE status = 1";          // only active users (optional)

    $params = [];

    if (!empty($search)) {
        $sql .= " AND (email LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR phone_number LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    $sql .= " ORDER BY first_name ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'total'   => count($users),
        'data'    => $users
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}