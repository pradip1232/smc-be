<?php
// user/api/checkPincode.php
// require_once __DIR__ . '/db.php';
require_once '../../../db/db_con.php';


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
    echo json_encode(['status' => false, 'message' => $msg]);
    exit;
}

$pincode = trim($_GET['pincode'] ?? '');

if (!preg_match('/^\d{6}$/', $pincode)) {
    fail("Pincode must be exactly 6 digits.", 422);
}

try {
    $stmt = $pdo->prepare("SELECT * FROM pincodes WHERE pincode = ? LIMIT 1");
    $stmt->execute([$pincode]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        echo json_encode([
            'status' => true,
            'message' => $row['status'] === 'serviceable' ? 'Delivery available' : 'Delivery not available',
            'data' => [
                'pincode' => $row['pincode'],
                'city' => $row['city'],
                'state' => $row['state'],
                'status' => $row['status'],
                'delivery_charge' => (float)$row['delivery_charge'],
                'estimated_delivery_time' => $row['estimated_delivery_time'],
                'notes' => $row['notes']
            ]
        ]);
    } else {
        fail("Pincode not found in our service area.", 404);
    }

} catch (PDOException $e) {
    fail("Server error: " . $e->getMessage(), 500);
}