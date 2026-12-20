<?php
// admin/api/ListColors.php
require_once __DIR__ . '/db.php';

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

function fail(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode([
        'success' => false,
        'message' => $msg
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    fail('Only GET method allowed', 405);
}

try {
    $stmt = $pdo->query("
        SELECT id, name, code
        FROM colors
        ORDER BY id DESC
    ");

    $colors = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'message' => 'Colors fetched successfully',
        'count'   => count($colors),
        'data'    => $colors
    ]);

} catch (Exception $e) {
    fail('Database error: ' . $e->getMessage(), 500);
}