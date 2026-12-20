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

// Filters
$status     = $_GET['status'] ?? null;
$startDate  = $_GET['startdate'] ?? null;
$endDate    = $_GET['enddate'] ?? null;
$search     = $_GET['search'] ?? null;
$actionId   = $_GET['action_id'] ?? null;
$card       = $_GET['card'] ?? null;
$limit      = max(1, (int)($_GET['limit'] ?? 50));
$page       = max(1, (int)($_GET['page'] ?? 1));
$offset     = ($page - 1) * $limit;

try {
    $whereConditions = [];
    $params = [];

    if ($status) {
        $whereConditions[] = "o.status = ?";
        $params[] = $status;
    }
    if ($startDate) {
        $whereConditions[] = "o.created_at >= ?";
        $params[] = $startDate . ' 00:00:00';
    }
    if ($endDate) {
        $whereConditions[] = "o.created_at <= ?";
        $params[] = $endDate . ' 23:59:59';
    }
    if ($search) {
        $searchTerm = "%$search%";
        $whereConditions[] = "(o.id LIKE ? OR o.merchant_id LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ? OR oa.id LIKE ?)";
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
        $params[] = $searchTerm;
    }
    if ($actionId !== null && $actionId !== '') {
        $whereConditions[] = "oa.id = ?";
        $params[] = $actionId;
    }

    // ---------- CARD FILTER ----------
    $cardCondition = "";
    switch ($card) {
        case 'accepted':
            // Accepted = approved + upcoming (no action or not approved/rejected)
            $cardCondition = " AND (
                oa.action_type = 'approved'
                OR oa.action_type IS NULL
                OR oa.action_type NOT IN ('approved','rejected')
            )";
            break;

        case 'cancelled':
            $cardCondition = " AND oa.action_type = 'rejected'";
            break;

        // case 'upcoming':   ← COMMENTED for now
        //     $cardCondition = " AND (oa.action_type IS NULL OR oa.action_type NOT IN ('approved','rejected'))";
        //     break;

        case 'to_pack':
            $cardCondition = " AND o.status IN ('processing','to_pack','packed')";
            break;

        case 'in_transit':
            $cardCondition = " AND o.status IN ('transit','shipped','in_transit')";
            break;

        case 'completed':
            $cardCondition = " AND o.status IN ('completed','delivered')";
            break;

        // default → no extra filter
    }

    $whereClause = !empty($whereConditions) ? " AND " . implode(" AND ", $whereConditions) : "";

    // ====================== SUMMARY ======================
    $countSql = "
        SELECT
            COUNT(*) as total_orders,

            -- Accepted = approved + upcoming
            SUM(CASE 
                WHEN oa.action_type = 'approved' 
                  OR oa.action_type IS NULL 
                  OR oa.action_type NOT IN ('approved','rejected') 
                THEN 1 ELSE 0 
            END) as accepted,

            SUM(CASE WHEN oa.action_type = 'rejected' THEN 1 ELSE 0 END) as cancelled,

            -- upcoming kept in query but we will force it to null later
            SUM(CASE 
                WHEN oa.action_type IS NULL 
                  OR oa.action_type NOT IN ('approved','rejected') 
                THEN 1 ELSE 0 
            END) as upcoming,

            SUM(CASE WHEN o.status IN ('processing','to_pack','packed') THEN 1 ELSE 0 END) as to_pack,
            SUM(CASE WHEN o.status IN ('transit','shipped','in_transit') THEN 1 ELSE 0 END) as in_transit,
            SUM(CASE WHEN o.status IN ('completed','delivered') THEN 1 ELSE 0 END) as completed
        FROM orders o
        LEFT JOIN order_actions oa ON o.id = oa.order_id
        WHERE 1=1 " . $whereClause;

    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $summary = $countStmt->fetch(PDO::FETCH_ASSOC);

    // ====================== MAIN QUERY ======================
    $sql = "
        SELECT
            o.*,
            oa.id as action_id,
            oa.action_type,
            oa.reason,
            oa.action_by,
            oa.old_status,
            oa.new_status,
            oa.created_at as action_created_at
        FROM orders o
        LEFT JOIN order_actions oa
            ON o.id = oa.order_id
            AND oa.created_at = (
                SELECT MAX(created_at)
                FROM order_actions
                WHERE order_id = o.id
            )
        WHERE 1=1 " . $whereClause . $cardCondition . "
        ORDER BY COALESCE(o.updated_at, o.created_at) DESC
        LIMIT ? OFFSET ?";

    $stmt = $pdo->prepare($sql);
    $paramIndex = 1;
    foreach ($params as $value) {
        $stmt->bindValue($paramIndex++, $value);
    }
    $stmt->bindValue($paramIndex++, $limit, PDO::PARAM_INT);
    $stmt->bindValue($paramIndex++, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // ====================== SUMMARY VALUES ======================
    $accepted   = (int)($summary['accepted'] ?? 0);
    $cancelled  = (int)($summary['cancelled'] ?? 0);
    $upcoming   = null;   // ← forced null (commented / disabled)
    $to_pack    = (int)($summary['to_pack'] ?? 0);
    $in_transit = (int)($summary['in_transit'] ?? 0);
    $completed  = (int)($summary['completed'] ?? 0);
    $total      = (int)($summary['total_orders'] ?? 0);

    // When a specific card is requested → null the others
    if ($card) {
        $accepted   = ($card === 'accepted')   ? $accepted   : null;
        $cancelled  = ($card === 'cancelled')  ? $cancelled  : null;
        // $upcoming stays null always
        $to_pack    = ($card === 'to_pack')    ? $to_pack    : null;
        $in_transit = ($card === 'in_transit') ? $in_transit : null;
        $completed  = ($card === 'completed')  ? $completed  : null;
    }

    echo json_encode([
        'status' => true,
        'data' => [
            'total_records'     => $total,
            'total_pages'       => ceil($total / $limit),
            'current_page'      => $page,
            'limit'             => $limit,
            'card'              => $card,

            'accepted'          => $accepted,      // now includes upcoming
            'cancelled'         => $cancelled,
            'upcoming'          => $upcoming,      // always null for now
            'to_pack'           => $to_pack,
            'in_transit'        => $in_transit,
            'completed'         => $completed,

            'orders'            => $orders,
            'order_action_data' => array_map(fn($row) => [
                'order_id'          => $row['id'] ?? null,
                'action_id'         => $row['action_id'] ?? null,
                'action_type'       => $row['action_type'] ?? null,
                'reason'            => $row['reason'] ?? null,
                'action_by'         => $row['action_by'] ?? null,
                'old_status'        => $row['old_status'] ?? null,
                'new_status'        => $row['new_status'] ?? null,
                'action_created_at' => $row['action_created_at'] ?? null,
            ], $orders)
        ]
    ]);

} catch (PDOException $e) {
    fail('Database error: ' . $e->getMessage(), 500);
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

// // Filters
// $status     = $_GET['status']     ?? null;
// $startDate  = $_GET['startdate']  ?? null;
// $endDate    = $_GET['enddate']    ?? null;
// $search     = $_GET['search']     ?? null;
// $actionId   = $_GET['action_id']  ?? null;
// $card       = $_GET['card']       ?? null;   // ← new
// $limit      = max(1, (int)($_GET['limit'] ?? 50));
// $page       = max(1, (int)($_GET['page']  ?? 1));
// $offset     = ($page - 1) * $limit;

// try {
//     $whereConditions = [];
//     $params = [];

//     if ($status) {
//         $whereConditions[] = "o.status = ?";
//         $params[] = $status;
//     }
//     if ($startDate) {
//         $whereConditions[] = "o.created_at >= ?";
//         $params[] = $startDate . ' 00:00:00';
//     }
//     if ($endDate) {
//         $whereConditions[] = "o.created_at <= ?";
//         $params[] = $endDate . ' 23:59:59';
//     }
//     if ($search) {
//         $searchTerm = "%$search%";
//         $whereConditions[] = "(o.id LIKE ? OR o.merchant_id LIKE ? OR o.customer_name LIKE ? OR o.customer_phone LIKE ? OR oa.id LIKE ?)";
//         $params[] = $searchTerm;
//         $params[] = $searchTerm;
//         $params[] = $searchTerm;
//         $params[] = $searchTerm;
//         $params[] = $searchTerm;
//     }
//     if ($actionId !== null && $actionId !== '') {
//         $whereConditions[] = "oa.id = ?";
//         $params[] = $actionId;
//     }

//     // ---------- CARD FILTER (only affects the orders list) ----------
//     $cardCondition = "";
//     $cardParams    = [];

//     switch ($card) {
//         case 'accepted':
//             $cardCondition = " AND oa.action_type = 'approved'";
//             break;
//         case 'cancelled':
//             $cardCondition = " AND oa.action_type = 'rejected'";
//             break;
//         case 'upcoming':
//             $cardCondition = " AND (oa.action_type IS NULL OR oa.action_type NOT IN ('approved','rejected'))";
//             break;
//         case 'to_pack':
//             $cardCondition = " AND o.status IN ('processing','to_pack','packed')";
//             break;
//         case 'in_transit':
//             $cardCondition = " AND o.status IN ('transit','shipped','in_transit')";
//             break;
//         case 'completed':
//             $cardCondition = " AND o.status IN ('completed','delivered')";
//             break;
//         // default / null → no extra filter
//     }

//     $whereClause = !empty($whereConditions) ? " AND " . implode(" AND ", $whereConditions) : "";

//     // ====================== SUMMARY (always full counts) ======================
//     $countSql = "
//         SELECT
//             COUNT(*) as total_orders,
//             SUM(CASE WHEN oa.action_type = 'approved' THEN 1 ELSE 0 END) as accepted,
//             SUM(CASE WHEN oa.action_type = 'rejected' THEN 1 ELSE 0 END) as cancelled,
//             SUM(CASE WHEN oa.action_type IS NULL OR oa.action_type NOT IN ('approved','rejected') THEN 1 ELSE 0 END) as upcoming,
//             SUM(CASE WHEN o.status IN ('processing','to_pack','packed') THEN 1 ELSE 0 END) as to_pack,
//             SUM(CASE WHEN o.status IN ('transit','shipped','in_transit') THEN 1 ELSE 0 END) as in_transit,
//             SUM(CASE WHEN o.status IN ('completed','delivered') THEN 1 ELSE 0 END) as completed
//         FROM orders o
//         LEFT JOIN order_actions oa ON o.id = oa.order_id
//         WHERE 1=1 " . $whereClause;

//     $countStmt = $pdo->prepare($countSql);
//     $countStmt->execute($params);
//     $summary = $countStmt->fetch(PDO::FETCH_ASSOC);

//     // ====================== MAIN QUERY (with optional card filter) ======================
//     $sql = "
//         SELECT
//             o.*,
//             oa.id as action_id,
//             oa.action_type,
//             oa.reason,
//             oa.action_by,
//             oa.old_status,
//             oa.new_status,
//             oa.created_at as action_created_at
//         FROM orders o
//         LEFT JOIN order_actions oa
//             ON o.id = oa.order_id
//             AND oa.created_at = (
//                 SELECT MAX(created_at)
//                 FROM order_actions
//                 WHERE order_id = o.id
//             )
//         WHERE 1=1 " . $whereClause . $cardCondition . "
//         ORDER BY COALESCE(o.updated_at, o.created_at) DESC
//         LIMIT ? OFFSET ?";

//     $stmt = $pdo->prepare($sql);

//     $paramIndex = 1;
//     foreach ($params as $value) {
//         $stmt->bindValue($paramIndex++, $value);
//     }
//     // no extra params for card (all are hard-coded)
//     $stmt->bindValue($paramIndex++, $limit, PDO::PARAM_INT);
//     $stmt->bindValue($paramIndex++, $offset, PDO::PARAM_INT);
//     $stmt->execute();

//     $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

//     // If a card is clicked → put null on all other summary fields
//     $accepted  = (int)($summary['accepted']  ?? 0);
//     $cancelled = (int)($summary['cancelled'] ?? 0);
//     $upcoming  = (int)($summary['upcoming']  ?? 0);
//     $to_pack   = (int)($summary['to_pack']   ?? 0);
//     $in_transit= (int)($summary['in_transit']?? 0);
//     $completed = (int)($summary['completed'] ?? 0);
//     $total     = (int)($summary['total_orders'] ?? 0);

//     if ($card) {
//         $accepted   = ($card === 'accepted')   ? $accepted   : null;
//         $cancelled  = ($card === 'cancelled')  ? $cancelled  : null;
//         $upcoming   = ($card === 'upcoming')   ? $upcoming   : null;
//         $to_pack    = ($card === 'to_pack')    ? $to_pack    : null;
//         $in_transit = ($card === 'in_transit') ? $in_transit : null;
//         $completed  = ($card === 'completed')  ? $completed  : null;
//         // total_orders stays as is (or you can also null it if you want)
//     }

//     echo json_encode([
//         'status' => true,
//         'data' => [
//             'total_records' => $total,
//             'total_pages'   => ceil($total / $limit),
//             'current_page'  => $page,
//             'limit'         => $limit,
//             'card'          => $card,          // which card was requested
//             'accepted'      => $accepted,
//             'cancelled'     => $cancelled,
//             'upcoming'      => $upcoming,
//             'to_pack'       => $to_pack,
//             'in_transit'    => $in_transit,
//             'completed'     => $completed,
//             'orders'        => $orders,
//             'order_action_data' => array_map(fn($row) => [
//                 'order_id'          => $row['id'] ?? null,
//                 'action_id'         => $row['action_id'] ?? null,
//                 'action_type'       => $row['action_type'] ?? null,
//                 'reason'            => $row['reason'] ?? null,
//                 'action_by'         => $row['action_by'] ?? null,
//                 'old_status'        => $row['old_status'] ?? null,
//                 'new_status'        => $row['new_status'] ?? null,
//                 'action_created_at' => $row['action_created_at'] ?? null,
//             ], $orders)
//         ]
//     ]);
// } catch (PDOException $e) {
//     fail('Database error: ' . $e->getMessage(), 500);
// }
?>