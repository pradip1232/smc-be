<?php
// admin/api/UpdateMasterProduct.php

ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json');

try {
    require_once __DIR__ . '/db.php';

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new Exception('Database connection ($pdo) not found');
    }

    if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT'], true)) {
        http_response_code(405);
        echo json_encode(['status' => false, 'message' => 'Method not allowed']);
        exit;
    }

    // Parse JSON body, $_POST, and optional $_POST['data'] JSON payload
    $jsonBody = json_decode(file_get_contents('php://input'), true);
    $source = is_array($jsonBody) ? $jsonBody : [];
    foreach ($_POST as $k => $v) {
        $source[$k] = $v;
    }
    if (!empty($_POST['data']) && is_string($_POST['data'])) {
        $nested = json_decode($_POST['data'], true);
        if (is_array($nested)) {
            $source = array_merge($source, $nested);
        }
    }

    $id = isset($source['id']) && $source['id'] !== ''
        ? (int)$source['id']
        : (isset($_GET['id']) && $_GET['id'] !== '' ? (int)$_GET['id'] : null);
    $productId = isset($source['product_id']) && trim((string)$source['product_id']) !== ''
        ? trim((string)$source['product_id'])
        : (isset($_GET['product_id']) && trim((string)$_GET['product_id']) !== '' ? trim((string)$_GET['product_id']) : null);

    if ((!$id || $id <= 0) && !$productId) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'id or product_id is required']);
        exit;
    }

    // Ensure "gst" column exists (aligned with CreateProducts.php)
    $gstCheck = $pdo->query("SHOW COLUMNS FROM products LIKE 'gst'");
    if ($gstCheck->rowCount() === 0) {
        $pdo->exec("ALTER TABLE products ADD COLUMN gst VARCHAR(20) NULL AFTER generic_name");
    }

    // Verify existing master product
    if ($id && $id > 0) {
        $findStmt = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
        $findStmt->execute([$id]);
    } else {
        $findStmt = $pdo->prepare('SELECT * FROM products WHERE product_id = ? LIMIT 1');
        $findStmt->execute([$productId]);
    }
    $existing = $findStmt->fetch(PDO::FETCH_ASSOC);

    if (!$existing) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Product not found']);
        exit;
    }

    // Allowed master product columns (aligned with CreateProducts.php)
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

    $boolFields = [
        'homepage_banner_enabled',
        'is_live',
        'is_new_arrival',
        'show_in_card_slider',
        'is_published',
        'is_visible_on_website'
    ];

    $updates = [];
    foreach ($allowed as $col) {
        if (!array_key_exists($col, $source)) {
            continue;
        }
        $val = $source[$col];

        if ($col === 'product_name') {
            $trimmed = is_string($val) ? trim($val) : '';
            if ($trimmed === '') {
                http_response_code(400);
                echo json_encode(['status' => false, 'message' => 'product_name cannot be empty']);
                exit;
            }
            $updates[$col] = $trimmed;
            continue;
        }

        if (in_array($col, $boolFields, true)) {
            if ($val === '' || $val === null) {
                continue;
            }
            $parsedBool = filter_var($val, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            $updates[$col] = ($parsedBool !== null) ? (int)$parsedBool : (int)(bool)$val;
            continue;
        }

        if ($col === 'features') {
            if (is_array($val)) {
                $updates[$col] = json_encode($val, JSON_UNESCAPED_UNICODE);
            } elseif (is_string($val)) {
                $decoded = json_decode($val, true);
                $updates[$col] = (json_last_error() === JSON_ERROR_NONE)
                    ? json_encode($decoded, JSON_UNESCAPED_UNICODE)
                    : $val;
            } elseif ($val === null) {
                $updates[$col] = null;
            }
            continue;
        }

        if ($col === 'category_id') {
            if ($val === '' || $val === null) {
                $updates[$col] = null;
                continue;
            }
            $catStmt = $pdo->prepare('SELECT id FROM categories WHERE id = ? OR category_id = ? LIMIT 1');
            $catStmt->execute([$val, $val]);
            $cat = $catStmt->fetch(PDO::FETCH_ASSOC);
            if (!$cat) {
                http_response_code(400);
                echo json_encode(['status' => false, 'message' => 'Invalid category_id']);
                exit;
            }
            $updates[$col] = (int)$cat['id'];
            continue;
        }

        if ($col === 'net_quantity') {
            $updates[$col] = ($val === '' || $val === null) ? null : (int)$val;
            continue;
        }

        $updates[$col] = ($val === '') ? null : $val;
    }

    if (empty($updates)) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'No valid fields provided for update']);
        exit;
    }

    $setClauses = [];
    $params = [];
    foreach ($updates as $col => $val) {
        $setClauses[] = "$col = ?";
        $params[] = $val;
    }
    $params[] = (int)$existing['id'];

    $sql = 'UPDATE products SET ' . implode(', ', $setClauses) . ' WHERE id = ?';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $refetch = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
    $refetch->execute([(int)$existing['id']]);
    $updatedProduct = $refetch->fetch(PDO::FETCH_ASSOC);

    echo json_encode([
        'status'     => true,
        'message'    => 'Product updated successfully',
        'id'         => (int)$existing['id'],
        'product_id' => $existing['product_id'],
        'product'    => $updatedProduct
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => false,
        'message' => 'Server Error',
        'error'   => $e->getMessage()
    ]);
}
