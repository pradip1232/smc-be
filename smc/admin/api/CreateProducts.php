<?php
// admin/api/CreateMasterProduct.php


ini_set('display_errors', 1);
error_reporting(E_ALL);

// CreateProducts.php – Final working version
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json');

try {
    require_once __DIR__ . '/db.php';

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new Exception('Database connection ($pdo) not found');
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['status' => false, 'message' => 'Method not allowed']);
        exit;
    }

    // -------------------------------------------------
    // Auto-add "gst" column after "generic_name" if missing
    // -------------------------------------------------
    $check = $pdo->query("SHOW COLUMNS FROM products LIKE 'gst'");
    if ($check->rowCount() === 0) {
        $pdo->exec("ALTER TABLE products ADD COLUMN gst VARCHAR(20) NULL AFTER generic_name");
    }

    // Only columns that exist + sent in curl
    $allowed = [
        'product_name',
        'generic_name',
        'gst',
        'brand',
        'category_id',
        'material',
        'pattern',
        'character_name',
        'gender',
        'class_type',
        'backpack_style',
        'capacity',
        'net_quantity',
        'recommended_age',
        'country_of_origin',
        'net_weight',
        'features',
        'short_description',
        'full_description',
        'homepage_banner_enabled',
        'is_live',
        'is_new_arrival',
        'show_in_card_slider',
        'is_published',
        'is_visible_on_website',
        'status'
    ];

    $data = [];
    foreach ($_POST as $key => $value) {
        if (in_array($key, $allowed, true) && $value !== '' && $value !== null) {
            $data[$key] = $value;
        }
    }

    if (empty($data['product_name'])) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'product_name is required']);
        exit;
    }

    // Boolean fields
    $boolFields = [
        'homepage_banner_enabled',
        'is_live',
        'is_new_arrival',
        'show_in_card_slider',
        'is_published',
        'is_visible_on_website'
    ];
    foreach ($boolFields as $f) {
        if (isset($data[$f])) {
            $data[$f] = (int)(bool)$data[$f];
        }
    }

    // features
    if (isset($data['features']) && is_string($data['features'])) {
        $decoded = json_decode($data['features'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $data['features'] = json_encode($decoded, JSON_UNESCAPED_UNICODE);
        }
    }

    // Validate category_id
    if (!empty($data['category_id'])) {
        $catStmt = $pdo->prepare("SELECT id FROM categories WHERE id = ? OR category_id = ? LIMIT 1");
        $catStmt->execute([$data['category_id'], $data['category_id']]);
        $cat = $catStmt->fetch(PDO::FETCH_ASSOC);

        if (!$cat) {
            http_response_code(400);
            echo json_encode(['status' => false, 'message' => 'Invalid category_id']);
            exit;
        }
        $data['category_id'] = $cat['id'];
    }

    // -------------------------------------------------
    // SAFE product_id generation (no more duplicates)
    // -------------------------------------------------
    $stmt = $pdo->query("
        SELECT product_id 
        FROM products 
        WHERE product_id REGEXP '^SMC-[0-9]+$' 
        ORDER BY CAST(SUBSTRING(product_id, 5) AS UNSIGNED) DESC 
        LIMIT 1
    ");
    $last = $stmt->fetchColumn();

    $nextNumber = 1;
    if ($last) {
        $nextNumber = (int)substr($last, 4) + 1;
    }

    // Extra safety: keep increasing until the ID is free
    do {
        $newId = 'SMC-' . str_pad((string)$nextNumber, 5, '0', STR_PAD_LEFT);
        $check = $pdo->prepare("SELECT COUNT(*) FROM products WHERE product_id = ?");
        $check->execute([$newId]);
        $exists = $check->fetchColumn() > 0;
        $nextNumber++;
    } while ($exists);

    $data['product_id'] = $newId;

    // Default status
    $data['status'] = $data['status'] ?? 'published';

    // Insert
    $cols = array_keys($data);
    $placeholders = implode(',', array_fill(0, count($cols), '?'));
    $sql = "INSERT INTO products (" . implode(', ', $cols) . ") VALUES ($placeholders)";

    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_values($data));

    echo json_encode([
        'status'     => true,
        'message'    => 'Product created successfully',
        'product_id' => $data['product_id']
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => false,
        'message' => 'Server Error',
        'error'   => $e->getMessage()
    ]);
}


// require_once __DIR__ . '/db.php';

// function fail(string $msg, int $code = 400, array $extra = []): void
// {
//     http_response_code($code);
//     echo json_encode(['status' => false, 'message' => $msg, ...$extra]);
//     exit;
// }

// if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
//     fail('Method not allowed', 405);
// }

// $jsonBody = json_decode(file_get_contents('php://input'), true) ?? [];
// $source   = array_merge($jsonBody, $_POST);

// $masterColumns = [
//     'product_id', 'product_name', 'generic_name', 'brand', 'category_id',
//     'material', 'pattern', 'character_name', 'gender', 'class_type',
//     'backpack_style', 'capacity', 'net_quantity', 'recommended_age',
//     'country_of_origin', 'net_weight', 'gst',
//     'features', 'description', 'short_description', 'full_description',
//     'homepage_banner_enabled', 'hero_banner_title', 'hero_banner_subtitle',
//     'hero_banner_cta', 'hero_banner_url',
//     'is_on_offer', 'is_discounted', 'discount_type',
//     'offer_title', 'offer_description', 'offer_start_date', 'offer_end_date', 'offer_active',
//     'is_live', 'is_new_arrival', 'show_in_card_slider',
//     'is_published', 'is_visible_on_website', 'status'
// ];

// $aliases = [
//     'productName' => 'product_name', 'genericName' => 'generic_name',
//     'character' => 'character_name', 'productClass' => 'class_type',
//     'class' => 'class_type', 'backpackStyle' => 'backpack_style',
//     'bagCapacity' => 'capacity', 'netQuantity' => 'net_quantity',
//     'recommendedAge' => 'recommended_age', 'countryOfOrigin' => 'country_of_origin',
//     'netWeight' => 'net_weight', 'category' => 'category_id'
// ];

// $data = [];
// foreach ($source as $key => $value) {
//     $mapped = $aliases[$key] ?? $key;
//     if (in_array($mapped, $masterColumns)) {
//         $data[$mapped] = $value;
//     }
// }

// // Sanitization
// $boolFields = ['is_on_offer','is_discounted','offer_active','homepage_banner_enabled',
//               'is_live','is_new_arrival','show_in_card_slider','is_published','is_visible_on_website'];

// foreach ($boolFields as $f) {
//     if (isset($data[$f])) $data[$f] = (int)(bool)$data[$f];
// }

// if (isset($data['features']) && is_array($data['features'])) {
//     $data['features'] = json_encode($data['features']);
// }

// if (empty($data['product_name'])) fail('product_name is required');

// if (empty($data['product_id'])) {
//     $stmt = $pdo->query("SELECT product_id FROM products WHERE product_id LIKE 'SMC-%' ORDER BY id DESC LIMIT 1");
//     $last = $stmt->fetchColumn();
//     $next = $last ? ((int)substr($last, 4)) + 1 : 1;
//     $data['product_id'] = 'SMC-' . str_pad($next, 5, '0', STR_PAD_LEFT);
// }

// $data['status'] = $data['status'] ?? ($data['is_published'] ?? 0 ? 'published' : 'draft');

// $cols = array_keys($data);
// $sql = "INSERT INTO products (" . implode(", ", $cols) . ") VALUES (" . str_repeat("?,", count($cols)-1) . "?)";
// $stmt = $pdo->prepare($sql);
// $stmt->execute(array_values($data));

// echo json_encode([
//     'status' => true,
//     'message' => 'Master product created',
//     'product_id' => $data['product_id']
// ]);