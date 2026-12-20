<?php
// header('Content-Type: application/json');
// header('Access-Control-Allow-Origin: *');
// header('Access-Control-Allow-Methods: GET, OPTIONS');
// header('Access-Control-Allow-Headers: Content-Type, Authorization');

// if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
//     http_response_code(200);
//     exit;
// }

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-User-Id, X-Requested-With, Accept, Origin');
header('Access-Control-Max-Age: 86400');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/db.php';

// ========== Parameters ==========
$user_id     = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
$user_email  = isset($_GET['user_email']) ? trim($_GET['user_email']) : '';
$page        = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit       = isset($_GET['limit']) ? max(1, intval($_GET['limit'])) : 10;
$offset      = ($page - 1) * $limit;
$search      = isset($_GET['search']) ? trim($_GET['search']) : '';
$status      = isset($_GET['status']) ? trim($_GET['status']) : '';

// ========== Validate ==========
if ($user_id <= 0 && empty($user_email)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Either user_id or user_email is required'
    ]);
    exit;
}

try {
    // If only email is given → try to find user_id (optional)
    if ($user_id <= 0 && !empty($user_email)) {
        $userStmt = $pdo->prepare("SELECT id FROM users_new WHERE email = ? LIMIT 1");
        $userStmt->execute([$user_email]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);
        if ($user) {
            $user_id = $user['id'];
        }
    }

    // ========== Build WHERE with OR condition ==========
    $where = " WHERE (";
    $params = [];

    if ($user_id > 0 && !empty($user_email)) {
        // Both available → use OR
        $where .= " o.user_id = ? OR o.customer_email = ? ";
        $params[] = $user_id;
        $params[] = $user_email;
    } elseif ($user_id > 0) {
        // Only user_id
        $where .= " o.user_id = ? ";
        $params[] = $user_id;
    } else {
        // Only email
        $where .= " o.customer_email = ? ";
        $params[] = $user_email;
    }

    $where .= ") ";

    // Status filter
    if (!empty($status) && strtolower($status) !== 'all') {
        $where .= " AND o.order_status = ? ";
        $params[] = $status;
    }

    // Search filter
    if (!empty($search)) {
        $where .= " AND (
            o.id LIKE ? 
            OR o.order_id LIKE ? 
            OR o.customer_email LIKE ? 
            OR o.city LIKE ? 
            OR o.order_status LIKE ?
            OR o.customer_name LIKE ?
            OR o.customer_phone LIKE ?
        )";
        $searchTerm = "%$search%";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }

    // ========== Summary Counts ==========
    $summarySql = "SELECT 
                        COUNT(*) as all_orders,
                        SUM(CASE WHEN order_status = 'processing' THEN 1 ELSE 0 END) as processing,
                        SUM(CASE WHEN order_status = 'in_transit' THEN 1 ELSE 0 END) as in_transit,
                        SUM(CASE WHEN order_status = 'delivered' THEN 1 ELSE 0 END) as delivered,
                        SUM(CASE WHEN order_status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
                   FROM orders o 
                   $where";
    
    $summaryStmt = $pdo->prepare($summarySql);
    $summaryStmt->execute($params);
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);

    // ========== Total Records ==========
    $countSql = "SELECT COUNT(*) FROM orders o $where";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalRecords = $countStmt->fetchColumn();
    $totalPages = $totalRecords > 0 ? ceil($totalRecords / $limit) : 0;

    // ========== Fetch Orders ==========
    $listSql = "SELECT 
                    o.id,
                    o.order_id,
                    o.user_id,
                    o.customer_name,
                    o.customer_email,
                    o.customer_phone,
                    o.shipping_address,
                    o.city,
                    o.state,
                    o.country,
                    o.pincode,
                    o.subtotal,
                    o.tax,
                    o.shipping_cost,
                    o.total_amount,
                    o.status,
                    o.payment_method,
                    o.payment_status,
                    o.order_status,
                    o.last_action_at,
                    o.created_at,
                    o.updated_at
                FROM orders o
                $where
                ORDER BY o.id DESC
                LIMIT $limit OFFSET $offset";

    $listStmt = $pdo->prepare($listSql);
    $listStmt->execute($params);
    $orders = $listStmt->fetchAll(PDO::FETCH_ASSOC);

    // ========== Fetch Order Items ==========
    foreach ($orders as &$order) {
        $itemSql = "SELECT 
                        id, product_id, product_sku, product_name, 
                        quantity, unit_price, total_price, 
                        selected_color, selected_size, image_url
                    FROM order_items 
                    WHERE order_id = ?";
        $itemStmt = $pdo->prepare($itemSql);
        $itemStmt->execute([$order['order_id']]);
        $order['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

        $order['subtotal']       = (float)$order['subtotal'];
        $order['tax']            = (float)$order['tax'];
        $order['shipping_cost']  = (float)$order['shipping_cost'];
        $order['total_amount']   = (float)$order['total_amount'];
    }

    // ========== Response ==========
    echo json_encode([
        'success' => true,
        'summary' => [
            'all_orders'  => (int)$summary['all_orders'],
            'processing'  => (int)$summary['processing'],
            'in_transit'  => (int)$summary['in_transit'],
            'delivered'   => (int)$summary['delivered'],
            'cancelled'   => (int)$summary['cancelled']
        ],
        // 'pagination' => [
            'current_page'  => $page,
            'per_page'      => $limit,
            'total_records' => (int)$totalRecords,
            'total_pages'   => (int)$totalPages,
        // ],
        'data' => $orders
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}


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

// $userId = null;
// $tokenUserId = $_SERVER['HTTP_X_USER_ID'] ?? null;
// if ($tokenUserId !== null && $tokenUserId !== '') {
//     $userId = (int)$tokenUserId;
// }

// if (!$userId) {
//     fail('Missing user_id (send X-USER-ID header)', 401);
// }

// $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
// $limit = isset($_GET['limit']) ? max(1, (int)$_GET['limit']) : 10;
// $offset = ($page - 1) * $limit;

// try {
//     // total record for pagination
//     $countStmt = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE user_id = ?');
//     $countStmt->execute([$userId]);
//     $totalOrders = (int)$countStmt->fetchColumn();

//     // Order list
//     $ordersStmt = $pdo->prepare(
//         'SELECT id, order_id, user_id, total_amount, payment_method, payment_status, order_status, customer_name, phone, shipping_address, city, state, country, pincode, created_at, updated_at\n'
//         . 'FROM orders\n'
//         . 'WHERE user_id = ?\n'
//         . 'ORDER BY created_at DESC\n'
//         . 'LIMIT ? OFFSET ?'
//     );
//     $ordersStmt->bindValue(1, $userId, PDO::PARAM_INT);
//     $ordersStmt->bindValue(2, $limit, PDO::PARAM_INT);
//     $ordersStmt->bindValue(3, $offset, PDO::PARAM_INT);
//     $ordersStmt->execute();
//     $orders = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);

//     // Fetch order items + products for those orders
//     $orderIds = array_map(static fn($o) => (int)$o['id'], $orders);
//     $itemsByOrderId = [];

//     if (!empty($orderIds)) {
//         $ph = implode(',', array_fill(0, count($orderIds), '?'));
//         $itemsStmt = $pdo->prepare(
//             'SELECT oi.order_id, oi.product_id, oi.quantity, oi.price, oi.total_price,\n'
//             . 'p.product_name, p.product_id, p.price AS current_product_price\n'
//             . 'FROM order_items oi\n'
//             . 'LEFT JOIN products p ON p.id = oi.product_id\n'
//             . 'WHERE oi.order_id IN (' . $ph . ')'
//         );
//         $itemsStmt->execute($orderIds);

//         while ($it = $itemsStmt->fetch(PDO::FETCH_ASSOC)) {
//             $oid = (int)$it['order_id'];
//             if (!isset($itemsByOrderId[$oid])) $itemsByOrderId[$oid] = [];

//             $itemsByOrderId[$oid][] = [
//                 'product' => [
//                     'id' => $it['product_id'] !== null ? (int)$it['product_id'] : null,
//                     'product_id' => $it['product_id'] !== null ? ($it['product_id'] ?? null) : null,
//                     'product_name' => $it['product_name'] ?? null
//                 ],
//                 'quantity' => isset($it['quantity']) ? (int)$it['quantity'] : 0,
//                 'price' => $it['price'] ?? null,
//                 'total_price' => $it['total_price'] ?? null
//             ];
//         }
//     }

//     // Attach items to each order
//     foreach ($orders as &$o) {
//         $oid = (int)$o['id'];
//         $o['items'] = $itemsByOrderId[$oid] ?? [];
//     }

//     $totalPages = $limit > 0 ? (int)ceil($totalOrders / $limit) : 0;

//     echo json_encode([
//         'status' => true,
//         'message' => 'Order details fetched successfully',
//         'data' => [
//             'orders' => $orders,
//             'pagination' => [
//                 'page' => $page,
//                 'limit' => $limit,
//                 'totalCount' => $totalOrders,
//                 'totalPages' => $totalPages
//             ]
//         ]
//     ]);
// } catch (PDOException $e) {
//     fail('Database error: ' . $e->getMessage(), 500);
// }


