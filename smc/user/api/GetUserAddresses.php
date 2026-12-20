<?php
// ========== CORS FIX (Must be at the very top) ==========
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, Accept, Origin');
header('Access-Control-Max-Age: 86400');
header('Content-Type: application/json');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}
// =======================================================

require_once __DIR__ . '/db.php';   // Make sure this path is correct

try {
    // Support both GET and POST
    $user_id = 0;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        $user_id = isset($input['user_id']) ? (int)$input['user_id'] : 0;
    } else {
        // GET method
        $user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
    }

    if ($user_id <= 0) {
        throw new Exception('user_id is required');
    }

    $stmt = $pdo->prepare("
        SELECT 
            id,
            user_id,
            full_name,
            user_email,
            phone,
            address_line1,
            address_line2,
            city,
            state,
            pincode,
            country,
            address_type,
            is_default,
            created_at,
            updated_at
        FROM user_addresses
        WHERE user_id = ? AND status = 1
        ORDER BY is_default DESC, created_at DESC
    ");
    $stmt->execute([$user_id]);
    $addresses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Clean data
    foreach ($addresses as &$addr) {
        $addr['id']         = (int)$addr['id'];
        $addr['user_id']    = (int)$addr['user_id'];
        $addr['is_default'] = (bool)$addr['is_default'];
    }

    echo json_encode([
        'status'  => 'success',
        'msg'     => 'Addresses fetched successfully',
        'count'   => count($addresses),
        'data'    => $addresses
    ], JSON_PRETTY_PRINT);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'msg'    => $e->getMessage(),
        'data'   => []
    ]);
}