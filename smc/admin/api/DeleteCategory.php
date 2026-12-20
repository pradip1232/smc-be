<?php
header('Content-Type: application/json');

// === CORS WHITELIST FOR LOCALHOST ===
header('Access-Control-Allow-Origin: http://localhost:5173');
header('Access-Control-Allow-Methods: DELETE, OPTIONS, GET, POST, PUT');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Admin-Token');
header('Access-Control-Allow-Credentials: true');

require_once __DIR__ . '/db.php';

function fail($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(['status' => false, 'message' => $msg]);
    exit;
}

// Handle CORS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    fail('Method not allowed', 405);
}

// Get category_id from query or body
$category_id = $_GET['category_id'] ?? null;

if (!$category_id) {
    $input = json_decode(file_get_contents('php://input'), true) ?? [];
    $category_id = $input['category_id'] ?? 
                   ($input['category_id']['value'] ?? null);
}

if (!$category_id) {
    fail('Missing category_id', 400);
}

try {
    $stmt = $pdo->prepare('DELETE FROM categories WHERE category_id = ?');
    $stmt->execute([$category_id]);

    if ($stmt->rowCount() === 0) {
        fail('Category not found', 404);
    }

    echo json_encode(['status' => true, 'message' => 'Category deleted successfully']);
} catch (Exception $e) {
    fail('Database error: ' . $e->getMessage(), 500);
}