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

$id          = isset($_GET['id']) ? (int)$_GET['id'] : null;
$category_id = $_GET['category_id'] ?? null;

// ========== Get Single Category ==========
if ($id || $category_id) {
    $sql = 'SELECT 
                id, 
                category_id, 
                name, 
                main_category_id, 
                main_category_name, 
                description, 
                image, 
                created_at, 
                updated_at 
            FROM categories 
            WHERE ' . ($id ? 'id = ?' : 'category_id = ?') . ' 
            LIMIT 1';

    $param = $id ? $id : $category_id;
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$param]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        fail('Category not found', 404);
    }

    echo json_encode([
        'status' => true,
        'data'   => $row
    ]);
    exit;
}

// ========== Get All Categories with Pagination ==========
$page   = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$limit  = isset($_GET['limit']) ? max(1, (int)$_GET['limit']) : 10;
$offset = ($page - 1) * $limit;

// Total records
$totalStmt = $pdo->query('SELECT COUNT(*) FROM categories');
$totalRecords = (int)$totalStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Fetch data
$stmt = $pdo->prepare(
    'SELECT 
        id, 
        category_id, 
        name, 
        main_category_id, 
        main_category_name, 
        description, 
        image, 
        created_at, 
        updated_at 
     FROM categories 
     ORDER BY created_at DESC 
     LIMIT ? OFFSET ?'
);

$stmt->bindValue(1, $limit, PDO::PARAM_INT);
$stmt->bindValue(2, $offset, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode([
    'status'        => true,
    'page'          => $page,
    'limit'         => $limit,
    'total_records' => $totalRecords,
    'total_pages'   => $totalPages,
    'data'          => $rows
]);





// header('Content-Type: application/json');
// require_once __DIR__ . '/db.php';

// function fail($msg, $code = 400) {
//     http_response_code($code);
//     echo json_encode(['status' => false, 'message' => $msg]);
//     exit;
// }

// if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
//     fail('Method not allowed', 405);
// }

// $id = isset($_GET['id']) ? (int)$_GET['id'] : null;
// $category_id = $_GET['category_id'] ?? null;

// if ($id || $category_id) {
//     $sql = 'SELECT id, category_id, name, description, created_at, updated_at FROM categories WHERE ' . ($id ? 'id = ?' : 'category_id = ?') . ' LIMIT 1';
//     $param = $id ? $id : $category_id;
//     $stmt = $pdo->prepare($sql);
//     $stmt->execute([$param]);
//     $row = $stmt->fetch(PDO::FETCH_ASSOC);
//     if (!$row) fail('Category not found', 404);
//     echo json_encode($row);
//     exit;
// }

// $stmt = $pdo->query('SELECT id, category_id, name, description, created_at, updated_at FROM categories ORDER BY created_at DESC');
// $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
// echo json_encode(['categories' => $rows]);
