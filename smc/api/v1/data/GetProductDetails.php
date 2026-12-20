<?php

// Force PHP to display all diagnostics immediately
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Allow-Credentials: false');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once '../../../db/db_con.php';

if (!isset($pdo) || !$pdo) {
    http_response_code(500);
    echo json_encode(['status' => false, 'message' => 'DB connection error']);
    exit;
}

$product_id = isset($_GET['product_id']) ? trim($_GET['product_id']) : null;
$id         = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : null;

if (!$product_id && !$id) {
    http_response_code(400);
    echo json_encode(['status' => false, 'message' => 'Missing product_id or id parameter']);
    exit;
}

// -------------------------------------------------
// 1. Fetch basic product info (NO pricing)
// -------------------------------------------------
$sql = "SELECT
            p.id,
            p.product_id,
            p.product_name,
            p.generic_name,
            p.brand,
            p.category_id,
            p.short_description,
            p.description,
            p.full_description,
            p.features,
            p.material,
            p.pattern,
            p.gender,
            p.character_name,
            p.class_type,
            p.backpack_style,
            p.capacity,
            p.net_quantity,
            p.recommended_age,
            p.country_of_origin,
            p.net_weight,
            p.gst,
            p.is_new_arrival,
            p.show_in_card_slider,
            p.is_live,
            p.status,
            p.created_at,
            c.name AS category_name,
            c.category_id AS category_slug
        FROM products p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE ";

$params = [];

if ($product_id) {
    $sql .= "p.product_id = :product_id";
    $params[':product_id'] = $product_id;
} else {
    $sql .= "p.id = :id";
    $params[':id'] = $id;
}

$sql .= " AND (p.status = 'published' OR p.status = 'live' OR p.is_live = 1) LIMIT 1";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    http_response_code(404);
    echo json_encode(['status' => false, 'message' => 'Product not found']);
    exit;
}

$pid = $product['product_id'];

// -------------------------------------------------
// 2. Fetch all variants (pricing comes from here)
// -------------------------------------------------
$varStmt = $pdo->prepare("
    SELECT 
        variant_id,
        sku,
        color_name,
        color_hex,
        size,
        mrp,
        selling_price,
        actual_cost_price,
        discount_price,
        stock,
        status,
        created_at
    FROM product_variants
    WHERE product_id = ?
    ORDER BY color_name, size
");
$varStmt->execute([$pid]);
$variants = $varStmt->fetchAll(PDO::FETCH_ASSOC);

// If no variants → don't return the product
if (empty($variants)) {
    http_response_code(404);
    echo json_encode(['status' => false, 'message' => 'Product has no variants']);
    exit;
}

// -------------------------------------------------
// 3. Fetch images for variants
// -------------------------------------------------
$variantIds = array_column($variants, 'variant_id');
$imagesByVariant = [];
$allImages = [];
$primaryImage = null;

$ph = implode(',', array_fill(0, count($variantIds), '?'));

$imgStmt = $pdo->prepare("
    SELECT 
        variant_id,
        image_url,
        is_main,
        color_label,
        color_hex
    FROM product_images
    WHERE variant_id IN ($ph)
    ORDER BY is_main DESC, id ASC
");
$imgStmt->execute($variantIds);

while ($row = $imgStmt->fetch(PDO::FETCH_ASSOC)) {
    $url = $row['image_url'];
    if (!preg_match('#^https?://#', $url) && strpos($url, '/') !== 0) {
        $url = ltrim($url, '/');
    }

    $imgData = [
        'image_url'   => $url,
        'is_main'     => (bool)$row['is_main'],
        'color_label' => $row['color_label'] ?? null,
        'color_hex'   => $row['color_hex'] ?? null
    ];

    $imagesByVariant[$row['variant_id']][] = $imgData;
    $allImages[] = $url;

    if ($primaryImage === null && $row['is_main']) {
        $primaryImage = $url;
    }
}

if ($primaryImage === null && count($allImages) > 0) {
    $primaryImage = $allImages[0];
}

// -------------------------------------------------
// 4. Attach images + cast numbers to variants
// -------------------------------------------------
foreach ($variants as &$v) {
    $v['mrp']               = isset($v['mrp']) ? (float)$v['mrp'] : null;
    $v['selling_price']     = isset($v['selling_price']) ? (float)$v['selling_price'] : null;
    $v['actual_cost_price'] = isset($v['actual_cost_price']) ? (float)$v['actual_cost_price'] : null;
    $v['discount_price']    = isset($v['discount_price']) ? (float)$v['discount_price'] : null;
    $v['stock']             = isset($v['stock']) ? (int)$v['stock'] : 0;
    $v['images'] = $imagesByVariant[$v['variant_id']] ?? [];
}
unset($v);

// -------------------------------------------------
// 5. Badge
// -------------------------------------------------
$badge = null;
if (!empty($product['is_new_arrival'])) {
    $badge = 'New';
}
if (!empty($product['show_in_card_slider'])) {
    $badge = $badge ? $badge . ', Limited' : 'Limited';
}

// -------------------------------------------------
// 6. Get Review Summary (Total Reviews + Average Rating)
// -------------------------------------------------
$reviewStmt = $pdo->prepare("
    SELECT 
        COUNT(*) as total_reviews,
        ROUND(AVG(rating), 1) as average_rating
    FROM product_reviews
    WHERE product_id = ? AND status = 1
");
$reviewStmt->execute([$pid]);
$reviewData = $reviewStmt->fetch(PDO::FETCH_ASSOC);

$total_reviews   = (int)($reviewData['total_reviews'] ?? 0);
$average_rating  = $reviewData['average_rating'] !== null ? (float)$reviewData['average_rating'] : 0;

// -------------------------------------------------
// 7. Final clean response
// -------------------------------------------------
$response = [
    'status'  => true,
    'message' => 'Product details fetched successfully',
    'product' => [
        'id'                => (int)$product['id'],
        'product_id'        => $product['product_id'],
        'product_name'      => $product['product_name'],
        'generic_name'      => $product['generic_name'] ?? null,
        'brand'             => $product['brand'] ?? null,
        'category_id'       => $product['category_id'] ? (string)$product['category_id'] : null,
        'category_name'     => $product['category_name'] ?? null,
        'category_slug'     => $product['category_slug'] ?? null,
        'short_description' => $product['short_description'] ?? null,
        'description'       => $product['description'] ?? null,
        'full_description'  => $product['full_description'] ?? null,
        'features'          => $product['features'] ?? null,
        'material'          => $product['material'] ?? null,
        'pattern'           => $product['pattern'] ?? null,
        'gender'            => $product['gender'] ?? null,
        'character_name'    => $product['character_name'] ?? null,
        'class_type'        => $product['class_type'] ?? null,
        'backpack_style'    => $product['backpack_style'] ?? null,
        'capacity'          => $product['capacity'] ?? null,
        'net_quantity'      => $product['net_quantity'] ?? null,
        'recommended_age'   => $product['recommended_age'] ?? null,
        'country_of_origin' => $product['country_of_origin'] ?? null,
        'net_weight'        => $product['net_weight'] ?? null,
        'gst'               => $product['gst'] ?? null,
        'is_new_arrival'    => !empty($product['is_new_arrival']),
        'show_in_card_slider' => !empty($product['show_in_card_slider']),
        'is_live'           => ($product['status'] === 'published' || $product['status'] === 'live' || !empty($product['is_live'])),
        'badge'             => $badge,

        // ========== NEW REVIEW FIELDS ==========
        'total_reviews'     => $total_reviews,        // e.g. 7
        'average_rating'    => $average_rating,       // e.g. 4.3
        // =======================================

        // Images (main first)
        'primary_image'     => $primaryImage,
        'images'            => $allImages,

        // All variants (pricing + color + images live here)
        'variants'          => $variants,
        'created_at'        => $product['created_at'] ?? null
    ]
];

echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);





// // Force PHP to display all diagnostics immediately
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// // error_reporting(E_ALL);
// // // React-friendly CORS support for browser calls
// // $allowedOrigin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '*';
// // header('Content-Type: application/json');
// // header('Access-Control-Allow-Origin: *');
// // header('Access-Control-Allow-Methods: GET, OPTIONS');
// // header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
// // header('Access-Control-Allow-Credentials: false');

// // if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
// //     http_response_code(204);
// //     exit;
// // }

// // require_once '../../../db/db_con.php';




// // Product Detail API – refined with variants + images

// // Product Detail API – pricing only from variants

// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

// header('Content-Type: application/json');
// header('Access-Control-Allow-Origin: *');
// header('Access-Control-Allow-Methods: GET, OPTIONS');
// header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
// header('Access-Control-Allow-Credentials: false');

// if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
//     http_response_code(204);
//     exit;
// }

// require_once '../../../db/db_con.php';

// if (!isset($pdo) || !$pdo) {
//     http_response_code(500);
//     echo json_encode(['status' => false, 'message' => 'DB connection error']);
//     exit;
// }

// $product_id = isset($_GET['product_id']) ? trim($_GET['product_id']) : null;
// $id         = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : null;

// if (!$product_id && !$id) {
//     http_response_code(400);
//     echo json_encode(['status' => false, 'message' => 'Missing product_id or id parameter']);
//     exit;
// }

// // -------------------------------------------------
// // 1. Fetch basic product info (NO pricing)
// // -------------------------------------------------
// $sql = "SELECT
//             p.id,
//             p.product_id,
//             p.product_name,
//             p.generic_name,
//             p.brand,
//             p.category_id,
//             p.short_description,
//             p.description,
//             p.full_description,
//             p.features,
//             p.material,
//             p.pattern,
//             p.gender,
//             p.character_name,
//             p.class_type,
//             p.backpack_style,
//             p.capacity,
//             p.net_quantity,
//             p.recommended_age,
//             p.country_of_origin,
//             p.net_weight,
//             p.gst,
//             p.is_new_arrival,
//             p.show_in_card_slider,
//             p.is_live,
//             p.status,
//             p.created_at,
//             c.name AS category_name,
//             c.category_id AS category_slug
//         FROM products p
//         LEFT JOIN categories c ON p.category_id = c.id
//         WHERE ";

// $params = [];
// if ($product_id) {
//     $sql .= "p.product_id = :product_id";
//     $params[':product_id'] = $product_id;
// } else {
//     $sql .= "p.id = :id";
//     $params[':id'] = $id;
// }

// $sql .= " AND (p.status = 'published' OR p.status = 'live' OR p.is_live = 1) LIMIT 1";

// $stmt = $pdo->prepare($sql);
// $stmt->execute($params);
// $product = $stmt->fetch(PDO::FETCH_ASSOC);

// if (!$product) {
//     http_response_code(404);
//     echo json_encode(['status' => false, 'message' => 'Product not found']);
//     exit;
// }

// $pid = $product['product_id'];

// // -------------------------------------------------
// // 2. Fetch all variants (pricing comes from here)
// // -------------------------------------------------
// $varStmt = $pdo->prepare("
//     SELECT 
//         variant_id,
//         sku,
//         color_name,
//         color_hex,
//         size,
//         mrp,
//         selling_price,
//         actual_cost_price,
//         discount_price,
//         stock,
//         status,
//         created_at
//     FROM product_variants
//     WHERE product_id = ?
//     ORDER BY color_name, size
// ");
// $varStmt->execute([$pid]);
// $variants = $varStmt->fetchAll(PDO::FETCH_ASSOC);

// // If no variants → don't return the product
// if (empty($variants)) {
//     http_response_code(404);
//     echo json_encode(['status' => false, 'message' => 'Product has no variants']);
//     exit;
// }

// // -------------------------------------------------
// // 3. Fetch images for variants
// // -------------------------------------------------
// $variantIds = array_column($variants, 'variant_id');
// $imagesByVariant = [];
// $allImages = [];
// $primaryImage = null;

// $ph = implode(',', array_fill(0, count($variantIds), '?'));

// $imgStmt = $pdo->prepare("
//     SELECT 
//         variant_id,
//         image_url,
//         is_main,
//         color_label,
//         color_hex
//     FROM product_images
//     WHERE variant_id IN ($ph)
//     ORDER BY is_main DESC, id ASC
// ");
// $imgStmt->execute($variantIds);

// while ($row = $imgStmt->fetch(PDO::FETCH_ASSOC)) {
//     $url = $row['image_url'];

//     if (!preg_match('#^https?://#', $url) && strpos($url, '/') !== 0) {
//         $url =  ltrim($url, '/');
//     }

//     $imgData = [
//         'image_url'   => $url,
//         'is_main'     => (bool)$row['is_main'],
//         'color_label' => $row['color_label'] ?? null,
//         'color_hex'   => $row['color_hex'] ?? null
//     ];

//     $imagesByVariant[$row['variant_id']][] = $imgData;
//     $allImages[] = $url;

//     if ($primaryImage === null && $row['is_main']) {
//         $primaryImage = $url;
//     }
// }

// if ($primaryImage === null && count($allImages) > 0) {
//     $primaryImage = $allImages[0];
// }

// // -------------------------------------------------
// // 4. Attach images + cast numbers to variants
// // -------------------------------------------------
// foreach ($variants as &$v) {
//     $v['mrp']               = isset($v['mrp']) ? (float)$v['mrp'] : null;
//     $v['selling_price']     = isset($v['selling_price']) ? (float)$v['selling_price'] : null;
//     $v['actual_cost_price'] = isset($v['actual_cost_price']) ? (float)$v['actual_cost_price'] : null;
//     $v['discount_price']    = isset($v['discount_price']) ? (float)$v['discount_price'] : null;
//     $v['stock']             = isset($v['stock']) ? (int)$v['stock'] : 0;

//     $v['images'] = $imagesByVariant[$v['variant_id']] ?? [];
// }
// unset($v);

// // -------------------------------------------------
// // 5. Badge
// // -------------------------------------------------
// $badge = null;
// if (!empty($product['is_new_arrival'])) {
//     $badge = 'New';
// }
// if (!empty($product['show_in_card_slider'])) {
//     $badge = $badge ? $badge . ', Limited' : 'Limited';
// }

// // -------------------------------------------------
// // 6. Final clean response
// // -------------------------------------------------
// $response = [
//     'status'  => true,
//     'message' => 'Product details fetched successfully',
//     'product' => [
//         'id'                => (int)$product['id'],
//         'product_id'        => $product['product_id'],
//         'product_name'      => $product['product_name'],
//         'generic_name'      => $product['generic_name'] ?? null,
//         'brand'             => $product['brand'] ?? null,
//         'category_id'       => $product['category_id'] ? (string)$product['category_id'] : null,
//         'category_name'     => $product['category_name'] ?? null,
//         'category_slug'     => $product['category_slug'] ?? null,

//         'short_description' => $product['short_description'] ?? null,
//         'description'       => $product['description'] ?? null,
//         'full_description'  => $product['full_description'] ?? null,
//         'features'          => $product['features'] ?? null,

//         'material'          => $product['material'] ?? null,
//         'pattern'           => $product['pattern'] ?? null,
//         'gender'            => $product['gender'] ?? null,
//         'character_name'    => $product['character_name'] ?? null,
//         'class_type'        => $product['class_type'] ?? null,
//         'backpack_style'    => $product['backpack_style'] ?? null,
//         'capacity'          => $product['capacity'] ?? null,
//         'net_quantity'      => $product['net_quantity'] ?? null,
//         'recommended_age'   => $product['recommended_age'] ?? null,
//         'country_of_origin' => $product['country_of_origin'] ?? null,
//         'net_weight'        => $product['net_weight'] ?? null,
//         'gst'               => $product['gst'] ?? null,

//         'is_new_arrival'    => !empty($product['is_new_arrival']),
//         'show_in_card_slider' => !empty($product['show_in_card_slider']),
//         'is_live'           => ($product['status'] === 'published' || $product['status'] === 'live' || !empty($product['is_live'])),
//         'badge'             => $badge,

//         // Images (main first)
//         'primary_image'     => $primaryImage,
//         'images'            => $allImages,

//         // All variants (pricing + color + images live here)
//         'variants'          => $variants,

//         'created_at'        => $product['created_at'] ?? null
//     ]
// ];

// echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);


// if (!isset($pdo) || !$pdo) {
//     http_response_code(500);
//     echo json_encode(['status' => false, 'message' => 'DB connection error']);
//     exit;
// }

// $product_id = isset($_GET['product_id']) ? trim($_GET['product_id']) : null;
// $id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : null;

// if (!$product_id && !$id) {
//     http_response_code(400);
//     echo json_encode(['status' => false, 'message' => 'Missing product_id or id parameter']);
//     exit;
// }

// $sql = "SELECT 
//     p.id,
//     p.product_id,
//     p.product_name,
//     p.generic_name,
//     p.brand,
//     p.category_id,
//     p.short_description,
//     p.description,
//     p.price,
//     p.discount_price,
//     p.mrp,
//     p.stock,
//     p.status,
//     p.is_new_arrival,
//     p.show_in_card_slider,
//     p.size,
//     p.country_of_origin,
//     p.material,
//     p.pattern,
//     p.gender,
//     p.capacity AS bag_capacity,
//     p.net_weight,
//     p.recommended_age,
//     p.backpack_style,
//     p.color,
//     p.created_at,
//     c.category_id AS category_slug,
//     c.name AS category_name
// FROM products p
// LEFT JOIN categories c ON p.category_id = c.id
// WHERE ";
// $params = [];

// if ($product_id) {
//     $sql .= "p.product_id = :product_id";
//     $params[':product_id'] = $product_id;
// } else {
//     $sql .= "p.id = :id";
//     $params[':id'] = $id;
// }

// $sql .= " AND (p.status = 'published' OR p.status = 'live' OR p.is_live = 1) LIMIT 1";

// $stmt = $pdo->prepare($sql);
// $stmt->execute($params);
// $product = $stmt->fetch(PDO::FETCH_ASSOC);

// if (!$product) {
//     http_response_code(404);
//     echo json_encode(['status' => false, 'message' => 'Product not found']);
//     exit;
// }

// $image_stmt = $pdo->prepare("SELECT image_url, is_main FROM product_images WHERE product_id = ? ORDER BY is_main DESC, id ASC");
// $image_stmt->execute([$product['id']]);
// $images = [];
// $primary_image = null;
// while ($row = $image_stmt->fetch(PDO::FETCH_ASSOC)) {
//     $url = $row['image_url'];
//     if (!preg_match('#^https?://#', $url) && strpos($url, '/') !== 0) {
//         $url = '/uploads/products/' . ltrim($url, '/');
//     }
//     if ($primary_image === null && !empty($row['is_main'])) {
//         $primary_image = $url;
//     }
//     $images[] = $url;
// }
// if ($primary_image === null && count($images) > 0) {
//     $primary_image = $images[0];
// }

// function parse_colors($raw) {
//     if ($raw === null || $raw === '') {
//         return [];
//     }
//     if (is_array($raw)) {
//         return $raw;
//     }
//     $raw = str_replace(['|', ';'], ',', $raw);
//     return array_values(array_filter(array_map('trim', explode(',', $raw)), fn($v) => $v !== ''));
// }

// $discount_percent = null;
// if (
//     isset($product['price'], $product['discount_price']) &&
//     is_numeric($product['price']) &&
//     is_numeric($product['discount_price']) &&
//     $product['price'] > 0 &&
//     $product['discount_price'] > 0
// ) {
//     $discount_percent = round(100 * ($product['price'] - $product['discount_price']) / $product['price']);
// }

// $badge = null;
// if (!empty($product['is_new_arrival'])) {
//     $badge = 'New';
// }
// if (!empty($product['show_in_card_slider'])) {
//     $badge = $badge ? $badge . ',Limited' : 'Limited';
// }

// $response = [
//     'status' => true,
//     'message' => 'Product details fetched successfully',
//     'product' => [
//         'id' => (int)$product['id'],
//         'product_id' => $product['product_id'],
//         'product_name' => $product['product_name'],
//         'generic_name' => $product['generic_name'] ?? null,
//         'brand' => $product['brand'],
//         'category_id' => $product['category_id'] ? (string)$product['category_id'] : null,
//         'category_slug' => $product['category_slug'] ?? null,
//         'category_name' => $product['category_name'] ?? null,
//         'short_description' => $product['short_description'] ?? null,
//         'description' => $product['description'] ?? null,
//         'price' => isset($product['price']) ? (float)$product['price'] : null,
//         'selling_price' => isset($product['discount_price']) && $product['discount_price'] ? (float)$product['discount_price'] : (isset($product['price']) ? (float)$product['price'] : null),
//         'mrp' => isset($product['mrp']) && $product['mrp'] ? (float)$product['mrp'] : (isset($product['price']) ? (float)$product['price'] : null),
//         'discount_percent' => $discount_percent,
//         'stock' => isset($product['stock']) ? (int)$product['stock'] : 0,
//         'is_live' => isset($product['status']) && ($product['status'] === 'published' || $product['status'] === 'live' || $product['is_live'] == 1),
//         'is_new_arrival' => !empty($product['is_new_arrival']),
//         'show_in_card_slider' => !empty($product['show_in_card_slider']),
//         'size' => $product['size'] ?? null,
//         'country_of_origin' => $product['country_of_origin'] ?? null,
//         'material' => $product['material'] ?? null,
//         'pattern' => $product['pattern'] ?? null,
//         'gender' => $product['gender'] ?? null,
//         'bag_capacity' => $product['bag_capacity'] ?? null,
//         'net_weight' => $product['net_weight'] ?? null,
//         'recommended_age' => $product['recommended_age'] ?? null,
//         'backpack_style' => $product['backpack_style'] ?? null,
//         'colors' => parse_colors($product['color'] ?? ''),
//         'images' => $images,
//         'primary_image' => $primary_image,
//         'badge' => $badge,
//         'created_at' => $product['created_at'] ?? null,
//     ]
// ];

// echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
?>
