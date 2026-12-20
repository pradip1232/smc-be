<?php
header('Content-Type: application/json');
require_once __DIR__ . '/db.php';

function fail($msg, $code = 400) {
    http_response_code($code);
    echo json_encode(['status' => false, 'message' => $msg]);
    exit;
}

// function require_admin_token() {
//     $provided = $_SERVER['HTTP_X_ADMIN_TOKEN'] ?? null;
//     $expected = defined('ADMIN_API_TOKEN') ? ADMIN_API_TOKEN : getenv('ADMIN_API_TOKEN');
//     if (!$expected || $provided !== $expected) {
//         fail('Forbidden', 403);
//     }
// }

// Temporarily disabled for development. Uncomment when needed.
// require_admin_token();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Method not allowed', 405);
}

// Support both JSON and form-data
$input = json_decode(file_get_contents('php://input'), true) ?? [];

$nameRaw        = $input['name'] ?? ($_POST['name'] ?? '');
$descriptionRaw = $input['description'] ?? ($_POST['description'] ?? null);
$statusRaw      = $input['status'] ?? ($_POST['status'] ?? 1);

$name        = is_string($nameRaw) ? trim($nameRaw) : '';
$description = is_string($descriptionRaw) ? $descriptionRaw : null;
$status      = is_numeric($statusRaw) ? (int)$statusRaw : 1;

if (!$name) {
    fail('Missing name');
}

// ========== Image Upload ==========
$imagePath = null;
$uploadDir = __DIR__ . '/uploads/MainCategory/';

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
    $file = $_FILES['image'];
    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
    $maxSize = 5 * 1024 * 1024; // 5MB

    if (!in_array($file['type'], $allowedTypes)) {
        fail('Only JPG, PNG, GIF, WEBP images are allowed');
    }

    if ($file['size'] > $maxSize) {
        fail('Image size should be less than 5MB');
    }

    $extension   = pathinfo($file['name'], PATHINFO_EXTENSION);
    $newFileName = time() . '_' . uniqid() . '.' . strtolower($extension);
    $targetPath  = $uploadDir . $newFileName;

    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        $imagePath = 'uploads/' . $newFileName;
    } else {
        fail('Failed to upload image', 500);
    }
}

// ========== Insert into Database ==========
try {
    $stmt = $pdo->prepare(
        "INSERT INTO main_categories (name, image, description, status) 
         VALUES (?, ?, ?, ?)"
    );
    $stmt->execute([$name, $imagePath, $description, $status]);

    echo json_encode([
        'status'  => true,
        'message' => 'Category created successfully',
        'id'      => $pdo->lastInsertId(),
        'data'    => [
            'name'        => $name,
            'image'       => $imagePath,
            'description' => $description,
            'status'      => $status
        ]
    ]);
} catch (PDOException $e) {
    fail('Database error: ' . $e->getMessage(), 500);
}