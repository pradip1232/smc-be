<?php
header('Content-Type: application/json');
require_once __DIR__ . '/db.php';

$input = json_decode(file_get_contents('php://input'), true) ?? [];

$email            = trim((string)($input['email'] ?? ''));
$password         = (string)($input['password'] ?? '');
$firstName        = trim((string)($input['first_name'] ?? ''));
$lastName         = trim((string)($input['last_name'] ?? ''));
$phoneNumber      = trim((string)($input['phone_number'] ?? ''));
$city             = trim((string)($input['city'] ?? ''));
$state            = trim((string)($input['state'] ?? ''));
$country          = trim((string)($input['country'] ?? ''));
$landmarkAddress  = trim((string)($input['landmark_address'] ?? ''));

// Validate required fields
if ($email === '' || $password === '' || $firstName === '' || $lastName === '' || $phoneNumber === '') {
    http_response_code(400);
    echo json_encode([
        'status'   => false,
        'message'  => 'Missing fields',
        'required' => ['first_name', 'last_name', 'email', 'phone_number', 'password']
    ]);
    exit;
}

try {
    // Check email
    $stmt = $pdo->prepare('SELECT id FROM users_new WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        http_response_code(409);
        echo json_encode([
            'status'  => false,
            'message' => 'Email already exists'
        ]);
        exit;
    }

    // Check phone number
    $stmt = $pdo->prepare('SELECT id FROM users_new WHERE phone_number = ? LIMIT 1');
    $stmt->execute([$phoneNumber]);
    if ($stmt->fetch()) {
        http_response_code(409);
        echo json_encode([
            'status'  => false,
            'message' => 'Phone number already exists'
        ]);
        exit;
    }

    // Generate unique user id (optional but good)
    $userUniqueId = 'USR' . time() . rand(1000, 9999);

    // Hash password
    $hash   = password_hash($password, PASSWORD_DEFAULT);
    $status = isset($input['status']) ? (int)$input['status'] : 1;

    // Insert into new table
    $stmt = $pdo->prepare(
        'INSERT INTO users_new
            (user_unique_id, first_name, last_name, email, phone_number, city, state, country, landmark_address, password, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $stmt->execute([
        $userUniqueId,
        $firstName,
        $lastName,
        $email,
        $phoneNumber,
        $city !== '' ? $city : null,
        $state !== '' ? $state : null,
        $country !== '' ? $country : null,
        $landmarkAddress !== '' ? $landmarkAddress : null,
        $hash,
        $status
    ]);

    echo json_encode([
        'status'         => true,
        'success'        => true,
        'message'        => 'Registered successfully',
        'user_id'        => (int)$pdo->lastInsertId(),
        'user_unique_id' => $userUniqueId
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => false,
        'message' => 'Database error',
        'debug'   => $e->getMessage()   // remove this in production
    ]);
}