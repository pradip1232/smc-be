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

require_once __DIR__ . '/db.php';

// ========== Parameters ==========
$page       = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit      = isset($_GET['limit']) ? max(1, intval($_GET['limit'])) : 10;
$offset     = ($page - 1) * $limit;

$search     = isset($_GET['search']) ? trim($_GET['search']) : '';
$start_date = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';   // format: YYYY-MM-DD
$end_date   = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';       // format: YYYY-MM-DD

try {
    // ========== 1. Summary Counts (always full) ==========
    $summarySql = "SELECT 
                        COUNT(*) as total_coupons,
                        SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_coupons,
                        SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive_coupons,
                        COALESCE(SUM(redemptions), 0) as total_redemptions
                   FROM coupons";
    
    $summaryStmt = $pdo->query($summarySql);
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);

    // ========== 2. Build WHERE conditions ==========
    $where = " WHERE 1=1 ";
    $params = [];

    // Search on any value
    if (!empty($search)) {
        $where .= " AND (
            coupon_code LIKE ? 
            OR created_by_email LIKE ? 
            OR CAST(discount_percent AS CHAR) LIKE ? 
            OR CAST(min_order_amount AS CHAR) LIKE ? 
            OR CAST(max_uses AS CHAR) LIKE ? 
            OR CAST(redemptions AS CHAR) LIKE ?
            OR CAST(id AS CHAR) LIKE ?
        )";
        $searchTerm = "%$search%";
        $params = array_merge($params, [
            $searchTerm, $searchTerm, $searchTerm, 
            $searchTerm, $searchTerm, $searchTerm, $searchTerm
        ]);
    }

    // Date Range Filter (on created_at)
    if (!empty($start_date)) {
        $where .= " AND DATE(created_at) >= ?";
        $params[] = $start_date;
    }
    if (!empty($end_date)) {
        $where .= " AND DATE(created_at) <= ?";
        $params[] = $end_date;
    }

    // ========== 3. Total records for pagination ==========
    $countSql = "SELECT COUNT(*) FROM coupons " . $where;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalRecords = $countStmt->fetchColumn();
    $totalPages = $totalRecords > 0 ? ceil($totalRecords / $limit) : 0;

    // ========== 4. Fetch Coupons List ==========
    $listSql = "SELECT 
                    id,
                    coupon_code,
                    discount_percent,
                    min_order_amount,
                    max_uses,
                    redemptions,
                    expiry_date,
                    is_active,
                    product_ids,
                    user_ids,
                    user_emails,
                    created_by_user_id,
                    created_by_email,
                    created_at,
                    updated_at
                FROM coupons 
                $where
                ORDER BY id DESC 
                LIMIT $limit OFFSET $offset";

    $listStmt = $pdo->prepare($listSql);
    $listStmt->execute($params);
    $coupons = $listStmt->fetchAll(PDO::FETCH_ASSOC);

    // Convert JSON fields
    foreach ($coupons as &$coupon) {
        $coupon['product_ids']       = $coupon['product_ids'] ? json_decode($coupon['product_ids'], true) : [];
        $coupon['user_ids']          = $coupon['user_ids'] ? json_decode($coupon['user_ids'], true) : [];
        $coupon['user_emails']       = $coupon['user_emails'] ? json_decode($coupon['user_emails'], true) : [];
        $coupon['is_active']         = (bool)$coupon['is_active'];
        $coupon['discount_percent']  = (float)$coupon['discount_percent'];
        $coupon['min_order_amount']  = (float)$coupon['min_order_amount'];
    }

    // ========== Final Response ==========
    echo json_encode([
        'success' => true,
        'summary' => [
            'total_coupons'     => (int)$summary['total_coupons'],
            'active_coupons'    => (int)$summary['active_coupons'],
            'inactive_coupons'  => (int)$summary['inactive_coupons'],
            'total_redemptions' => (int)$summary['total_redemptions']
        ],
        
            'current_page'  => $page,
            'per_page'      => $limit,
            'total_records' => (int)$totalRecords,
            'total_pages'   => (int)$totalPages
        ,
        'data' => $coupons
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}