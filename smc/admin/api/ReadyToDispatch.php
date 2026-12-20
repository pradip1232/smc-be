<?php
// ReadyToDispatch.php - Fixed (No more deprecated trim warning)
ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . '/db.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);

// Safely get values with null coalescing
$order_id   = isset($input['order_id']) ? trim((string)$input['order_id']) : '';
$id =  isset($input['id']);
$admin_id   = isset($input['admin_id']) ? trim((string)$input['admin_id']) : null;
$admin_name = isset($input['admin_name']) ? trim((string)$input['admin_name']) : 'System';

if (empty($order_id)) {
    echo json_encode(['success' => false, 'message' => 'Order ID is required']);
    exit;
}

// Update order_actions table
$stmt = $pdo->prepare("
    UPDATE order_actions 
    SET is_rtd = 1,
        rtd_at = NOW(),
        rtd_by = ?,
        rtd_by_name = ?
    WHERE order_id = ? OR id = ?
");

$success = $stmt->execute([$admin_id, $admin_name, $order_id , $id]);

if ($success && $stmt->rowCount() > 0) {
    echo json_encode([
        'success' => true,
        'message' => 'Order marked as Ready to Dispatch (RTD) successfully',
        'order_id' => $order_id
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to update. No matching record found in order_actions table for this order_id.'
    ]);
}
?>