<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
header('Content-Type: application/json');
require_once __DIR__ . '/db.php';



header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}


// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

// ========== Validation ==========
if (empty($input['coupon_code'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Coupon Code is required']);
    exit;
}

if (!isset($input['discount_percent']) || $input['discount_percent'] <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Valid Discount % is required']);
    exit;
}

// ========== Prepare Data ==========
$coupon_code        = strtoupper(trim($input['coupon_code']));
$discount_percent   = floatval($input['discount_percent']);
$min_order_amount   = isset($input['min_order_amount']) ? floatval($input['min_order_amount']) : 0;
$max_uses           = !empty($input['max_uses']) ? intval($input['max_uses']) : null;
$expiry_date        = !empty($input['expiry_date']) ? $input['expiry_date'] : null; // format: YYYY-MM-DD
$is_active          = isset($input['is_active']) ? (int)$input['is_active'] : 1;

// Products & Users (convert array to JSON)
$product_ids = null;
if (!empty($input['product_ids']) && is_array($input['product_ids'])) {
    $product_ids = json_encode(array_map('intval', $input['product_ids']));
}

$user_ids = null;
if (!empty($input['user_ids']) && is_array($input['user_ids'])) {
    $user_ids = json_encode(array_map('intval', $input['user_ids']));
}

$user_emails = null;
if (!empty($input['user_emails']) && is_array($input['user_emails'])) {
    $user_emails = json_encode($input['user_emails']);
}

// Who is creating the coupon
$created_by_user_id = $input['created_by_user_id'] ?? null;
$created_by_email   = $input['created_by_email'] ?? null;

// ========== Insert ==========
try {
    $sql = "INSERT INTO coupons (
                coupon_code, 
                discount_percent, 
                min_order_amount, 
                max_uses, 
                expiry_date, 
                is_active, 
                product_ids, 
                user_ids, 
                user_emails,
                created_by_user_id,
                created_by_email
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $coupon_code,
        $discount_percent,
        $min_order_amount,
        $max_uses,
        $expiry_date,
        $is_active,
        $product_ids,
        $user_ids,
        $user_emails,
        $created_by_user_id,
        $created_by_email
    ]);

    $coupon_id = $pdo->lastInsertId();

    echo json_encode([
        'success'   => true,
        'message'   => 'Coupon created successfully',
        'coupon_id' => $coupon_id
    ]);

} catch (PDOException $e) {
    // Duplicate coupon code
    if ($e->getCode() == 23000) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'Coupon code already exists'
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Database error: ' . $e->getMessage()
        ]);
    }
}