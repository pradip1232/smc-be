<?php
// admin/api/UpdateProducts.php

ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json');

require_once __DIR__ . '/db.php';

function fail(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['status' => false, 'message' => $msg]);
    exit;
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    fail('Database connection error', 500);
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT'], true)) {
    fail('Method not allowed', 405);
}

try {
    // Support multipart/form-data ($_POST), JSON body, nested $_POST['data'], and query params
    $jsonBody = json_decode(file_get_contents('php://input'), true);
    $input = is_array($jsonBody) ? $jsonBody : [];

    foreach ($_POST as $k => $v) {
        $input[$k] = $v;
    }

    if (!empty($_POST['data']) && is_string($_POST['data'])) {
        $jsonData = json_decode($_POST['data'], true);
        if (is_array($jsonData)) {
            $input = array_merge($input, $jsonData);
        }
    }

    $idRaw = $input['id'] ?? ($_GET['id'] ?? null);
    $productIdRaw = $input['product_id'] ?? ($_GET['product_id'] ?? null);

    $id = ($idRaw !== null && $idRaw !== '' && is_numeric($idRaw)) ? (int)$idRaw : null;
    $productId = ($productIdRaw !== null && trim((string)$productIdRaw) !== '') ? trim((string)$productIdRaw) : null;

    if ((!$id || $id <= 0) && !$productId) {
        fail('Missing id or product_id for update', 400);
    }

    // Ensure "gst" column exists (aligned with CreateProducts.php)
    $gstCheck = $pdo->query("SHOW COLUMNS FROM products LIKE 'gst'");
    if ($gstCheck->rowCount() === 0) {
        $pdo->exec("ALTER TABLE products ADD COLUMN gst VARCHAR(20) NULL AFTER generic_name");
    }

    // Lookup existing product by numeric id or canonical product_id (also fallback if numeric passed in product_id)
    if ($id && $id > 0) {
        $findStmt = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
        $findStmt->execute([$id]);
    } elseif (is_numeric($productId)) {
        $findStmt = $pdo->prepare('SELECT * FROM products WHERE product_id = ? OR id = ? LIMIT 1');
        $findStmt->execute([$productId, (int)$productId]);
    } else {
        $findStmt = $pdo->prepare('SELECT * FROM products WHERE product_id = ? LIMIT 1');
        $findStmt->execute([$productId]);
    }

    $existing = $findStmt->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        fail('Product not found or invalid category_id', 404);
    }

    $pid = (int)$existing['id'];

    // Master product columns aligned with CreateProducts.php and UI FormData payload
    $allowedUp = [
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
        'status',
        // Optional legacy columns retained for backwards compatibility
        'color',
        'color_hex',
        'size',
        'price',
        'selling_price',
        'mrp',
        'stock',
        'is_on_offer',
        'is_discounted',
        'discount_type',
        'offer_title',
        'offer_description',
        'offer_start_date',
        'offer_end_date',
        'offer_active',
        'hero_banner_title',
        'hero_banner_subtitle',
        'hero_banner_cta',
        'hero_banner_url',
        'actual_cost_price'
    ];

    $boolFields = [
        'homepage_banner_enabled',
        'is_live',
        'is_new_arrival',
        'show_in_card_slider',
        'is_published',
        'is_visible_on_website',
        'is_on_offer',
        'is_discounted',
        'offer_active'
    ];

    $sets = [];
    $params = [];

    foreach ($allowedUp as $f) {
        if (!array_key_exists($f, $input)) {
            continue;
        }

        $val = $input[$f];

        if ($f === 'product_name') {
            $trimmed = is_string($val) ? trim($val) : '';
            if ($trimmed === '') {
                fail('product_name cannot be empty', 400);
            }
            $val = $trimmed;
        } elseif ($f === 'category_id') {
            if ($val === '' || $val === null) {
                $val = null;
            } else {
                $catStmt = $pdo->prepare('SELECT id FROM categories WHERE id = ? OR category_id = ? LIMIT 1');
                $catStmt->execute([$val, $val]);
                $cat = $catStmt->fetch(PDO::FETCH_ASSOC);
                if (!$cat) {
                    fail('Product not found or invalid category_id', 400);
                }
                $val = (int)$cat['id'];
            }
        } elseif ($f === 'gst') {
            if ($val !== '' && $val !== null && is_numeric($val) && (float)$val < 0) {
                fail('gst must be >= 0', 400);
            }
            $val = ($val === '') ? null : $val;
        } elseif (in_array($f, $boolFields, true)) {
            if ($val === '' || $val === null) {
                continue;
            }
            $parsedBool = filter_var($val, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $val = ($parsedBool !== null) ? (int)$parsedBool : (int)(bool)$val;
        } elseif ($f === 'features') {
            if (is_array($val)) {
                $val = json_encode($val, JSON_UNESCAPED_UNICODE);
            } elseif (is_string($val)) {
                $decoded = json_decode($val, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $val = json_encode($decoded, JSON_UNESCAPED_UNICODE);
                }
            } elseif ($val === null) {
                $val = null;
            }
        } elseif ($val === '') {
            $val = null;
        }

        $sets[] = "$f = ?";
        $params[] = $val;
    }

    if (empty($sets) && empty($_FILES['images'])) {
        fail('No update fields provided', 400);
    }

    if (!empty($sets)) {
        $params[] = $pid;
        $sql = 'UPDATE products SET ' . implode(', ', $sets) . ' WHERE id = ?';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    }

    // Handle optional new image uploads if provided
    if (!empty($_FILES['images'])) {
        $uploadDir = __DIR__ . '/../../uploads/products';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $primaryIdx = isset($input['primary_image_index']) ? (int)$input['primary_image_index'] : -1;

        if (is_array($_FILES['images']['name'])) {
            $count = count($_FILES['images']['name']);
            for ($i = 0; $i < $count; $i++) {
                if ($_FILES['images']['error'][$i] !== UPLOAD_ERR_OK) {
                    continue;
                }
                $tmp = $_FILES['images']['tmp_name'][$i];
                $orig = basename($_FILES['images']['name'][$i]);
                $safe = time() . '_' . bin2hex(random_bytes(6)) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $orig);
                $dest = $uploadDir . '/' . $safe;
                if (move_uploaded_file($tmp, $dest)) {
                    $isMain = ($i === $primaryIdx) ? 1 : 0;
                    $pdo->prepare('INSERT INTO product_images (product_id, image_url, is_main) VALUES (?, ?, ?)')
                        ->execute([$pid, 'uploads/products/' . $safe, $isMain]);
                }
            }
        } elseif ($_FILES['images']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['images']['tmp_name'];
            $orig = basename($_FILES['images']['name']);
            $safe = time() . '_' . bin2hex(random_bytes(6)) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $orig);
            $dest = $uploadDir . '/' . $safe;
            if (move_uploaded_file($tmp, $dest)) {
                $isMain = ($primaryIdx === 0) ? 1 : 0;
                $pdo->prepare('INSERT INTO product_images (product_id, image_url, is_main) VALUES (?, ?, ?)')
                    ->execute([$pid, 'uploads/products/' . $safe, $isMain]);
            }
        }
    }

    $refetch = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
    $refetch->execute([$pid]);
    $updatedProduct = $refetch->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'status'  => true,
        'message' => 'Product updated successfully',
        'product' => $updatedProduct
    ]);
} catch (Throwable $e) {
    fail('Database error: ' . $e->getMessage(), 500);
}
