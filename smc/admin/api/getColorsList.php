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
    // ----- Query params -----
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $page   = max(1, (int)($_GET['page']  ?? 1));
    $limit  = max(1, min(100, (int)($_GET['limit'] ?? 10))); // safety cap
    $offset = ($page - 1) * $limit;

    // ----- Build WHERE clause -----
    $where  = '';
    $params = [];

    if ($search !== '') {
        // Search by name OR code (case-insensitive)
        $where = "WHERE name LIKE :search OR code LIKE :search";
        $params[':search'] = '%' . $search . '%';
    }

    // ----- Total count (for pagination meta) -----
    $countSql = "SELECT COUNT(*) FROM colors $where";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $total_pages = $total > 0 ? (int)ceil($total / $limit) : 0;
    $has_next    = $page < $total_pages;
    $has_prev    = $page > 1;

    // ----- Fetch page of data -----
    $sql = "
        SELECT id, name, code
        FROM colors
        $where
        ORDER BY id DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmt = $pdo->prepare($sql);

    // Bind search params if any
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }

    $stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $colors = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ----- Response -----
    echo json_encode([
        'success'     => true,
        'message'     => 'Colors fetched successfully',
        'search'      => $search,
        'page'        => $page,
        'limit'       => $limit,
        'total'       => $total,
        'total_pages' => $total_pages,
        'has_next'    => $has_next,
        'has_prev'    => $has_prev,
        'count'       => count($colors),
        'data'        => $colors
    ]);

} catch (Exception $e) {
    fail('Database error: ' . $e->getMessage(), 500);
}


// // admin/api/ListColors.php
// require_once __DIR__ . '/db.php';

// header("Content-Type: application/json");
// header("Access-Control-Allow-Origin: *");
// header("Access-Control-Allow-Methods: GET, OPTIONS");
// header("Access-Control-Allow-Headers: Content-Type");

// if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
//     http_response_code(200);
//     exit;
// }

// function fail(string $msg, int $code = 400): void {
//     http_response_code($code);
//     echo json_encode([
//         'success' => false,
//         'message' => $msg
//     ]);
//     exit;
// }

// if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
//     fail('Only GET method allowed', 405);
// }

// try {
//     $stmt = $pdo->query("
//         SELECT id, name, code
//         FROM colors
//         ORDER BY id DESC
//     ");

//     $colors = $stmt->fetchAll(PDO::FETCH_ASSOC);

//     echo json_encode([
//         'success' => true,
//         'message' => 'Colors fetched successfully',
//         'count'   => count($colors),
//         'data'    => $colors
//     ]);

// } catch (Exception $e) {
//     fail('Database error: ' . $e->getMessage(), 500);
// }