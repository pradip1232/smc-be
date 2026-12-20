<?php
header('Content-Type: application/json');
require_once __DIR__ . '/db.php';

function fail($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(['status' => false, 'message' => $msg]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    fail('Method not allowed', 405);
}

try {
    // Get single category by ID
    if (isset($_GET['id']) && !empty($_GET['id'])) {
        $id = (int)$_GET['id'];

        $stmt = $pdo->prepare("SELECT * FROM main_categories WHERE id = ?");
        $stmt->execute([$id]);
        $category = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$category) {
            fail('Category not found', 404);
        }

        echo json_encode([
            'status' => true,
            'data'   => $category
        ]);
        exit;
    }

    // Get all categories
    $stmt = $pdo->query("SELECT * FROM main_categories ORDER BY id DESC");
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'status' => true,
        'count'  => count($categories),
        'data'   => $categories
    ]);

} catch (PDOException $e) {
    fail('Database error: ' . $e->getMessage(), 500);
}