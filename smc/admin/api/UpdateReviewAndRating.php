<?php
require_once __DIR__ . '/db.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);

    if (!$input) {
        throw new Exception('Invalid JSON data');
    }

    // Required
    $id = isset($input['id']) ? (int)$input['id'] : 0;

    if ($id <= 0) {
        throw new Exception('Valid review id is required');
    }

    // Optional fields
    $status              = isset($input['status']) ? (int)$input['status'] : null;
    $updated_text_review = isset($input['updated_text_review']) ? trim($input['updated_text_review']) : null;
    $updated_rating      = isset($input['updated_rating']) ? $input['updated_rating'] : null;

    // Validation
    if ($status !== null && !in_array($status, [0, 1], true)) {
        throw new Exception('status must be 0 (inactive) or 1 (active)');
    }

    if ($updated_rating !== null && ($updated_rating < 0 || $updated_rating > 5)) {
        throw new Exception('updated_rating must be between 0 and 5');
    }

    // Check if review exists
    $checkStmt = $pdo->prepare("SELECT id FROM product_reviews WHERE id = :id");
    $checkStmt->execute([':id' => $id]);
    if (!$checkStmt->fetch()) {
        throw new Exception('Review not found');
    }

    // Build dynamic UPDATE query
    $fields = [];
    $params = [':id' => $id];

    if ($status !== null) {
        $fields[] = "`status` = :status";
        $params[':status'] = $status;
    }

    if ($updated_text_review !== null) {
        $fields[] = "`updated_text_review` = :updated_text_review";
        $params[':updated_text_review'] = $updated_text_review;
    }

    if ($updated_rating !== null) {
        $fields[] = "`updated_rating` = :updated_rating";
        $params[':updated_rating'] = $updated_rating;
    }

    if (empty($fields)) {
        throw new Exception('No fields provided to update');
    }

    $sql = "UPDATE `product_reviews` SET " . implode(', ', $fields) . " WHERE `id` = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    // Success response
    echo json_encode([
        'status' => 'success',
        'msg'    => 'Review updated successfully',
        'data'   => [
            'id'                   => $id,
            'status'               => $status,
            'updated_text_review'  => $updated_text_review,
            'updated_rating'       => $updated_rating
        ]
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'msg'    => $e->getMessage(),
        'data'   => null
    ]);
}