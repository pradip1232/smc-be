<?php
require_once __DIR__ . '/db.php';   // change path if needed

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    $input = json_decode(file_get_contents('php://input'), true);

    if (!$input) {
        throw new Exception('Invalid JSON data');
    }

    // Fields
    $user_id       = isset($input['user_id']) ? (int)$input['user_id'] : 0;
    $full_name     = trim($input['full_name'] ?? '');
    $user_email    = trim($input['user_email'] ?? '');
    $phone         = trim($input['phone'] ?? '');
    $address_line1 = trim($input['address_line1'] ?? '');
    $address_line2 = trim($input['address_line2'] ?? '');
    $city          = trim($input['city'] ?? '');
    $state         = trim($input['state'] ?? '');
    $pincode       = trim($input['pincode'] ?? '');
    $country       = trim($input['country'] ?? 'India');
    $address_type  = trim($input['address_type'] ?? 'home');
    $is_default    = isset($input['is_default']) ? (int)$input['is_default'] : 0;

    // Validation
    if ($user_id <= 0) {
        throw new Exception('user_id is required');
    }
    if (empty($full_name)) {
        throw new Exception('full_name is required');
    }
    if (empty($phone)) {
        throw new Exception('phone is required');
    }
    if (empty($address_line1)) {
        throw new Exception('address_line1 is required');
    }
    if (empty($city)) {
        throw new Exception('city is required');
    }
    if (empty($state)) {
        throw new Exception('state is required');
    }
    if (empty($pincode)) {
        throw new Exception('pincode is required');
    }

    // If setting as default → remove default from other addresses
    if ($is_default == 1) {
        $pdo->prepare("UPDATE user_addresses SET is_default = 0 WHERE user_id = ?")
            ->execute([$user_id]);
    }

    // Insert
    $sql = "INSERT INTO user_addresses 
            (user_id, full_name, user_email, phone, address_line1, address_line2, city, state, pincode, country, address_type, is_default)
            VALUES 
            (:user_id, :full_name, :user_email, :phone, :address_line1, :address_line2, :city, :state, :pincode, :country, :address_type, :is_default)";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':user_id'       => $user_id,
        ':full_name'     => $full_name,
        ':user_email'    => $user_email ?: null,
        ':phone'         => $phone,
        ':address_line1' => $address_line1,
        ':address_line2' => $address_line2 ?: null,
        ':city'          => $city,
        ':state'         => $state,
        ':pincode'       => $pincode,
        ':country'       => $country,
        ':address_type'  => $address_type,
        ':is_default'    => $is_default
    ]);

    $insertId = $pdo->lastInsertId();

    echo json_encode([
        'status'  => 'success',
        'msg'     => 'Address saved successfully',
        'data'    => [
            'id'         => (int)$insertId,
            'user_id'    => $user_id,
            'user_email' => $user_email,
            'is_default' => $is_default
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