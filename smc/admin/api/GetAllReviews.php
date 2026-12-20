 <?php
 

require_once __DIR__ . '/db.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    // ========== Pagination Parameters ==========
    $page   = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $limit  = isset($_GET['limit']) ? max(1, (int)$_GET['limit']) : 10;
    $offset = ($page - 1) * $limit;

    // ========== Optional Filters ==========
    $product_id = isset($_GET['product_id']) ? trim($_GET['product_id']) : null;
    $variant_id = isset($_GET['variant_id']) ? trim($_GET['variant_id']) : null;
    
    // status is now fully optional (if not passed → get both active + inactive)
    $status = isset($_GET['status']) ? (int)$_GET['status'] : null;

    // ========== Build WHERE conditions ==========
    $where  = " WHERE 1=1";
    $params = [];

    if (!empty($product_id)) {
        $where .= " AND `product_id` = :product_id";
        $params[':product_id'] = $product_id;
    }

    if (!empty($variant_id)) {
        $where .= " AND `variant_id` = :variant_id";
        $params[':variant_id'] = $variant_id;
    }

    // Only filter by status if user specifically sends it
    if ($status !== null) {
        $where .= " AND `status` = :status";
        $params[':status'] = $status;
    }

    // ========== Get Total Count ==========
    $countSql = "SELECT COUNT(*) as total FROM `product_reviews`" . $where;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalRecords = (int)$countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    $totalPages   = $totalRecords > 0 ? ceil($totalRecords / $limit) : 0;

    // ========== Get Paginated Data ==========
    $sql = "SELECT 
                `id`,
                `product_id`,
                `product_name`,
                `variant_id`,
                `rating`,
                `review_text`,
                `user_name`,
                `user_email`,
                `mobile_number`,
                `review_from`,
                `updated_text_review`,
                `updated_rating`,
                `status`,
                `created_at`,
                `updated_at`
            FROM `product_reviews`"
            . $where .
            " ORDER BY `created_at` DESC
              LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);

    // Bind filter parameters
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }

    // Bind pagination parameters
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

    $stmt->execute();
    $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ========== Success Response ==========
    echo json_encode([
        'status'        => 'success',
        'msg'           => 'Reviews fetched successfully',
        'current_page'  => $page,
        'per_page'      => $limit,
        'total_records' => $totalRecords,
        'total_pages'   => $totalPages,
        'has_next_page' => $page < $totalPages,
        'has_prev_page' => $page > 1,
        'data'          => $reviews,
    ], JSON_PRETTY_PRINT);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status' => 'error',
        'msg'    => $e->getMessage(),
        'data'   => []
    ]);
}



// require_once __DIR__ . '/db.php';

// header('Content-Type: application/json');
// header('Access-Control-Allow-Origin: *');
// header('Access-Control-Allow-Methods: GET, OPTIONS');
// header('Access-Control-Allow-Headers: Content-Type');

// // Handle preflight
// if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
//     http_response_code(200);
//     exit;
// }

// try {
//     // ========== Pagination Parameters ==========
//     $page   = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
//     $limit  = isset($_GET['limit']) ? max(1, (int)$_GET['limit']) : 10; // default 10 per page
//     $offset = ($page - 1) * $limit;

//     // ========== Optional Filters ==========
//     $product_id = isset($_GET['product_id']) ? trim($_GET['product_id']) : null;
//     $variant_id = isset($_GET['variant_id']) ? trim($_GET['variant_id']) : null;
//     $status     = isset($_GET['status']) ? (int)$_GET['status'] : 1; // default only active

//     // ========== Build WHERE conditions ==========
//     $where  = " WHERE 1=1";
//     $params = [];

//     if (!empty($product_id)) {
//         $where .= " AND `product_id` = :product_id";
//         $params[':product_id'] = $product_id;
//     }

//     if (!empty($variant_id)) {
//         $where .= " AND `variant_id` = :variant_id";
//         $params[':variant_id'] = $variant_id;
//     }

//     if ($status !== null) {
//         $where .= " AND `status` = :status";
//         $params[':status'] = $status;
//     }

//     // ========== Get Total Count ==========
//     $countSql = "SELECT COUNT(*) as total FROM `product_reviews`" . $where;
//     $countStmt = $pdo->prepare($countSql);
//     $countStmt->execute($params);
//     $totalRecords = (int)$countStmt->fetch(PDO::FETCH_ASSOC)['total'];
//     $totalPages   = $totalRecords > 0 ? ceil($totalRecords / $limit) : 0;

//     // ========== Get Paginated Data ==========
//     $sql = "SELECT 
//                 `id`,
//                 `product_id`,
//                 `product_name`,
//                 `variant_id`,
//                 `rating`,
//                 `review_text`,
//                 `user_name`,
//                 `user_email`,
//                 `status`,
//                 `created_at`,
//                 `updated_at`
//             FROM `product_reviews`"
//             . $where .
//             " ORDER BY `created_at` DESC
//               LIMIT :limit OFFSET :offset";

//     $stmt = $pdo->prepare($sql);

//     // Bind filter parameters
//     foreach ($params as $key => $value) {
//         $stmt->bindValue($key, $value);
//     }

//     // Bind pagination parameters
//     $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
//     $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

//     $stmt->execute();
//     $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

//     // ========== Success Response ==========
//     echo json_encode([
//         'status'         => 'success',
//         'msg'            => 'Reviews fetched successfully',
//         // 'pagination'     => [
//             'current_page'   => $page,
//             'per_page'       => $limit,
//             'total_records'  => $totalRecords,
//             'total_pages'    => $totalPages,
//             'has_next_page'  => $page < $totalPages,
//             'has_prev_page'  => $page > 1,
//         // ],
        
//         'data'           => $reviews,
//     ], JSON_PRETTY_PRINT);

// } catch (Exception $e) {
//     http_response_code(500);
//     echo json_encode([
//         'status' => 'error',
//         'msg'    => $e->getMessage(),
//         'data'   => []
//     ]);
// }