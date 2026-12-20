<?php
// admin/api/savePincodes.php
require_once __DIR__ . '/db.php';

function fail(string $msg, int $code = 400, array $extra = []): void
{
    http_response_code($code);
    echo json_encode(['status' => false, 'message' => $msg, ...$extra]);
    exit;
}

/*
|--------------------------------------------------------------------------
| Only POST Method Allowed
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Only POST method allowed.', 405);
}

/*
|--------------------------------------------------------------------------
| Get Input
|--------------------------------------------------------------------------
*/
$data = json_decode(file_get_contents('php://input'), true) ?? [];

$pincode                = trim($data['pincode'] ?? '');
$state                  = trim($data['state'] ?? '');
$city                   = trim($data['city'] ?? '');
$status                 = trim($data['status'] ?? '');
$delivery_charge        = $data['delivery_charge'] ?? 0;
$estimated_delivery_time = trim($data['estimated_delivery_time'] ?? '');
$notes                  = trim($data['notes'] ?? '');

/*
|--------------------------------------------------------------------------
| Validation
|--------------------------------------------------------------------------
*/
$errors = [];
if (!preg_match('/^\d{6}$/', $pincode)) {
    $errors['pincode'] = "Pincode must be exactly 6 digits.";
}
if (empty($state))  $errors['state'] = "State is required.";
if (empty($city))   $errors['city']  = "City is required.";
if (!in_array($status, ['serviceable', 'non_serviceable'])) {
    $errors['status'] = "Status must be 'serviceable' or 'non_serviceable'.";
}
// if (!is_numeric($delivery_charge)) {
//     $errors['delivery_charge'] = "Delivery charge must be numeric.";
// }

// if (!empty($errors)) {
//     fail('Validation failed', 422, ['errors' => $errors]);
// }

/*
|--------------------------------------------------------------------------
| Check Duplicate + Insert
|--------------------------------------------------------------------------
*/
try {
    // Check duplicate
    $check = $pdo->prepare("SELECT id FROM pincodes WHERE pincode = ?");
    $check->execute([$pincode]);
    if ($check->fetch()) {
        fail("Pincode already exists.", 409);
    }

    // Insert
    $sql = "INSERT INTO pincodes 
            (pincode, state, city, status, delivery_charge, estimated_delivery_time, notes, created_at, updated_at)
            VALUES 
            (:pincode, :state, :city, :status, :delivery_charge, :estimated_delivery_time, :notes, NOW(), NOW())";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':pincode'                => $pincode,
        ':state'                  => $state,
        ':city'                   => $city,
        ':status'                 => $status,
        ':delivery_charge'        => (float)$delivery_charge,
        ':estimated_delivery_time'=> $estimated_delivery_time,
        ':notes'                  => $notes
    ]);

    $id = $pdo->lastInsertId();

    // Fetch saved record (Clean output)
    $stmt = $pdo->prepare("SELECT id, pincode, state, city, status, delivery_charge, 
                                  estimated_delivery_time, notes, created_at, updated_at 
                           FROM pincodes WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'status'  => true,
        'message' => 'Pincode saved successfully.',
        'data'    => $row
    ]);

} catch (PDOException $e) {
    fail('Database error: ' . $e->getMessage(), 500);
}