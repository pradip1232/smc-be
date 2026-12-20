<?php
// admin/api/GetPincodeList.php
require_once __DIR__ . '/db.php';

function fail(string $msg, int $code = 400, array $extra = []): void
{
    http_response_code($code);
    echo json_encode(['status' => false, 'message' => $msg, ...$extra]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    fail('Method not allowed', 405);
}

/*
|--------------------------------------------------------------------------
| Filters + Pagination (Default 10 rows)
|--------------------------------------------------------------------------
*/
$search_pincode = trim($_GET['pincode'] ?? $_GET['search'] ?? '');
$state          = trim($_GET['state'] ?? '');
$status         = trim($_GET['status'] ?? '');

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = max(1, (int)($_GET['limit'] ?? 10));
$offset = ($page - 1) * $limit;

if ($limit > 200) $limit = 200;

/*
|--------------------------------------------------------------------------
| Build Query
|--------------------------------------------------------------------------
*/
$sql = "SELECT id, pincode, state, city, status, delivery_charge, 
               estimated_delivery_time, notes, created_at, updated_at 
        FROM pincodes WHERE 1=1";
$params = [];

if (!empty($search_pincode)) {
    $sql .= " AND pincode LIKE ?";
    $params[] = "%$search_pincode%";
}
if (!empty($state)) {
    $sql .= " AND state LIKE ?";
    $params[] = "%$state%";
}
if (!empty($status) && in_array($status, ['serviceable', 'non_serviceable'])) {
    $sql .= " AND status = ?";
    $params[] = $status;
}

$sql .= " ORDER BY pincode ASC LIMIT $limit OFFSET $offset";

/*
|--------------------------------------------------------------------------
| Execute
|--------------------------------------------------------------------------
*/
try {
    $stmt = $pdo->prepare($sql);
    foreach ($params as $i => $val) {
        $stmt->bindValue($i + 1, $val);
    }
    $stmt->execute();
    $pincodes = $stmt->fetchAll(PDO::FETCH_ASSOC);   // Clean associative array only

    // Total Count
    $countSql = "SELECT COUNT(*) FROM pincodes WHERE 1=1";
    $countStmt = $pdo->prepare($countSql);
    foreach ($params as $i => $val) {
        $countStmt->bindValue($i + 1, $val);
    }
    $countStmt->execute();
    $totalRecords = $countStmt->fetchColumn();

    $totalPages = (int)ceil($totalRecords / $limit);

    echo json_encode([

        'status' => true,

        'message' => 'Pincodes fetched successfully',

        // 'pagination' => [

            'current_page'   => $page,

            'per_page'       => $limit,

            'total_records'  => (int)$totalRecords,

            'total_pages'    => $totalPages,

            'from'           => $offset + 1,

            'to'             => min($offset + $limit, $totalRecords),

            'has_next'       => $page < $totalPages,

            'has_prev'       => $page > 1,

        // ],

        // 'filters' => [

            'pincode' => $search_pincode,

            'state'   => $state,

            'status'  => $status,

        // ]

        'data' => $pincodes,

    ]);

} catch (PDOException $e) {
    fail('Database error: ' . $e->getMessage(), 500);
}