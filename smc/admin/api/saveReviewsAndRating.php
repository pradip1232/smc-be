 <?php

require_once __DIR__ . '/db.php';   // your database connection file

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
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

    // Required / Optional fields
    $product_id     = trim($input['product_id'] ?? '');
    $product_name   = trim($input['product_name'] ?? '');
    $rating         = $input['rating'] ?? null;
    $review_text    = trim($input['review_text'] ?? '');
    $user_name      = trim($input['user_name'] ?? '');
    $user_email     = !empty($input['user_email']) ? trim($input['user_email']) : null;
    $variant_id     = !empty($input['variant_id']) ? trim($input['variant_id']) : null;
    $mobile_number  = !empty($input['user_mobile']) ? trim($input['user_mobile']) : null;  // from frontend: user_mobile
    $review_from    = isset($input['review_from']) ? (int)$input['review_from'] : 0;      // 0 = customer, 1 = admin
    $status         = isset($input['status']) ? (int)$input['status'] : 1;                // default active

    // Validation
    if (empty($product_id)) {
        throw new Exception('product_id is required');
    }

    if ($rating === null || $rating < 0 || $rating > 5) {
        throw new Exception('rating must be between 0 and 5');
    }

    if (!in_array($review_from, [0, 1], true)) {
        throw new Exception('review_from must be 0 (customer) or 1 (admin)');
    }

    // Insert into database
    $sql = "INSERT INTO `product_reviews` 
            (`product_id`, `product_name`, `variant_id`, `rating`, `review_text`, 
             `user_name`, `user_email`, `mobile_number`, `review_from`, `status`) 
            VALUES 
            (:product_id, :product_name, :variant_id, :rating, :review_text, 
             :user_name, :user_email, :mobile_number, :review_from, :status)";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':product_id'     => $product_id,
        ':product_name'   => $product_name ?: null,
        ':variant_id'     => $variant_id,
        ':rating'         => $rating,
        ':review_text'    => $review_text,
        ':user_name'      => $user_name,
        ':user_email'     => $user_email,
        ':mobile_number'  => $mobile_number,
        ':review_from'    => $review_from,
        ':status'         => $status
    ]);

    $insertId = $pdo->lastInsertId();

    // Success response
    echo json_encode([
        'status'  => 'success',
        'msg'     => 'Review saved successfully',
        'data'    => [
            'id'            => $insertId,
            'product_id'    => $product_id,
            'product_name'  => $product_name,
            'variant_id'    => $variant_id,
            'rating'        => $rating,
            'mobile_number' => $mobile_number,
            'review_from'   => $review_from,
            'status'        => $status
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
// require_once __DIR__ . '/db.php';   // your database connection file

// header('Content-Type: application/json');
// header('Access-Control-Allow-Origin: *');
// header('Access-Control-Allow-Methods: POST, OPTIONS');
// header('Access-Control-Allow-Headers: Content-Type');

// // Handle preflight
// if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
//     http_response_code(200);
//     exit;
// }

// try {
//     // Get JSON input
//     $input = json_decode(file_get_contents('php://input'), true);

//     if (!$input) {
//         throw new Exception('Invalid JSON data');
//     }

//     // Required / Optional fields
//     $product_id   = trim($input['product_id'] ?? '');
//     $product_name = trim($input['product_name'] ?? '');   // <-- Added
//     $rating       = $input['rating'] ?? null;
//     $review_text  = trim($input['review_text'] ?? '');
//     $user_name    = trim($input['user_name'] ?? '');
//     $user_email   = !empty($input['user_email']) ? trim($input['user_email']) : null;
//     $variant_id   = !empty($input['variant_id']) ? trim($input['variant_id']) : null;

//     // Validation
//     if (empty($product_id)) {
//         throw new Exception('product_id is required');
//     }

//     if ($rating === null || $rating < 0 || $rating > 5) {
//         throw new Exception('rating must be between 0 and 5');
//     }

//     // Insert into database
//     $sql = "INSERT INTO `product_reviews` 
//             (`product_id`, `product_name`, `variant_id`, `rating`, `review_text`, `user_name`, `user_email`) 
//             VALUES 
//             (:product_id, :product_name, :variant_id, :rating, :review_text, :user_name, :user_email)";

//     $stmt = $pdo->prepare($sql);
//     $stmt->execute([
//         ':product_id'   => $product_id,
//         ':product_name' => $product_name ?: null,   // allow null if not sent
//         ':variant_id'   => $variant_id,
//         ':rating'       => $rating,
//         ':review_text'  => $review_text,
//         ':user_name'    => $user_name,
//         ':user_email'   => $user_email
//     ]);

//     $insertId = $pdo->lastInsertId();

//     // Success response
//     echo json_encode([
//         'status'  => 'success',
//         'msg'     => 'Review saved successfully',
//         'data'    => [
//             'id'           => $insertId,
//             'product_id'   => $product_id,
//             'product_name' => $product_name,
//             'variant_id'   => $variant_id,
//             'rating'       => $rating
//         ]
//     ]);

// } catch (Exception $e) {
//     http_response_code(400);
//     echo json_encode([
//         'status' => 'error',
//         'msg'    => $e->getMessage(),
//         'data'   => null
//     ]);
// }