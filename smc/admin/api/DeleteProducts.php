<?php
// admin/api/DeleteProducts.php

ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json');

require_once __DIR__ . '/db.php';

function fail(string $msg, int $code = 400, array $extra = []): void {
    http_response_code($code);
    echo json_encode(array_merge(['status' => false, 'message' => $msg], $extra));
    exit;
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    fail('Database connection error', 500);
}

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['DELETE', 'POST'], true)) {
    fail('Method not allowed', 405);
}

// Accept id (numeric or product_id string fallback) and/or product_id from query, JSON body, or $_POST
$jsonBody = json_decode(file_get_contents('php://input'), true);
$source = is_array($jsonBody) ? $jsonBody : [];
foreach ($_POST as $k => $v) {
    $source[$k] = $v;
}

$rawId = $source['id'] ?? ($_GET['id'] ?? null);
$rawProductId = $source['product_id'] ?? ($_GET['product_id'] ?? null);

$id = null;
$productId = null;

if ($rawId !== null && trim((string)$rawId) !== '') {
    $trimmedId = trim((string)$rawId);
    if (is_numeric($trimmedId) && (int)$trimmedId > 0) {
        $id = (int)$trimmedId;
    } else {
        $productId = $trimmedId;
    }
}

if ($rawProductId !== null && trim((string)$rawProductId) !== '') {
    $productId = trim((string)$rawProductId);
}

if (!$id && !$productId) {
    fail('Missing or invalid id', 400);
}

try {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // 1. Find existing master product
    if ($id) {
        $check = $pdo->prepare('SELECT id, product_id, product_name FROM products WHERE id = ? LIMIT 1');
        $check->execute([$id]);
    } else {
        $check = $pdo->prepare('SELECT id, product_id, product_name FROM products WHERE product_id = ? LIMIT 1');
        $check->execute([$productId]);
    }
    $product = $check->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        fail('Product not found', 404);
    }

    $dbProductId = (int)$product['id'];
    $productCode = $product['product_id'];

    // 2. Delete images, variants, and master product in a transaction
    $pdo->beginTransaction();

    $hasVariantsTable = (bool)$pdo->query("SHOW TABLES LIKE 'product_variants'")->fetchColumn();
    $variantIds = [];
    $deletedVariants = 0;

    if ($hasVariantsTable) {
        $varFetch = $pdo->prepare('SELECT variant_id FROM product_variants WHERE product_id = ?');
        $varFetch->execute([$productCode]);
        $variantIds = $varFetch->fetchAll(PDO::FETCH_COLUMN);
    }

    $imageUrls = [];
    $deletedImages = 0;
    $hasImagesTable = (bool)$pdo->query("SHOW TABLES LIKE 'product_images'")->fetchColumn();

    if ($hasImagesTable) {
        if (!empty($variantIds)) {
            $ph = implode(',', array_fill(0, count($variantIds), '?'));
            $imgFetch = $pdo->prepare("SELECT image_url FROM product_images WHERE product_id = ? OR variant_id IN ($ph)");
            $imgFetch->execute(array_merge([$dbProductId], $variantIds));
            $imageUrls = $imgFetch->fetchAll(PDO::FETCH_COLUMN);

            $imgDel = $pdo->prepare("DELETE FROM product_images WHERE product_id = ? OR variant_id IN ($ph)");
            $imgDel->execute(array_merge([$dbProductId], $variantIds));
            $deletedImages = $imgDel->rowCount();
        } else {
            $imgFetch = $pdo->prepare('SELECT image_url FROM product_images WHERE product_id = ?');
            $imgFetch->execute([$dbProductId]);
            $imageUrls = $imgFetch->fetchAll(PDO::FETCH_COLUMN);

            $imgDel = $pdo->prepare('DELETE FROM product_images WHERE product_id = ?');
            $imgDel->execute([$dbProductId]);
            $deletedImages = $imgDel->rowCount();
        }
    }

    if ($hasVariantsTable) {
        $varDel = $pdo->prepare('DELETE FROM product_variants WHERE product_id = ?');
        $varDel->execute([$productCode]);
        $deletedVariants = $varDel->rowCount();
    }

    $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
    $stmt->execute([$dbProductId]);
    $deletedRows = $stmt->rowCount();

    $verify = $pdo->prepare('SELECT COUNT(*) FROM products WHERE id = ?');
    $verify->execute([$dbProductId]);
    $stillExists = (int)$verify->fetchColumn();

    if ($deletedRows === 0 || $stillExists > 0) {
        $pdo->rollBack();
        fail('Delete failed – row still exists in database', 500, [
            'id'          => $dbProductId,
            'deletedRows' => $deletedRows,
            'stillExists' => $stillExists
        ]);
    }

    $pdo->commit();

    // 3. Best-effort cleanup of unreferenced local image files inside uploads/products
    $deletedFiles = 0;
    $uploadsRoot = realpath(__DIR__ . '/../../uploads/products');
    if ($uploadsRoot && !empty($imageUrls)) {
        $uniqueUrls = array_unique(array_filter($imageUrls, 'is_string'));
        foreach ($uniqueUrls as $url) {
            if ($hasImagesTable) {
                $refStmt = $pdo->prepare('SELECT 1 FROM product_images WHERE image_url = ? LIMIT 1');
                $refStmt->execute([$url]);
                if ($refStmt->fetchColumn()) {
                    continue;
                }
            }

            $relative = ltrim($url, '/');
            if (strpos($relative, 'uploads/products/') === 0) {
                $candidate = realpath(__DIR__ . '/../../' . $relative);
                if ($candidate && strpos($candidate, $uploadsRoot) === 0 && is_file($candidate)) {
                    if (@unlink($candidate)) {
                        $deletedFiles++;
                    }
                }
            }
        }
    }

    echo json_encode([
        'status'  => true,
        'message' => 'Product deleted successfully',
        'deleted' => [
            'id'               => $dbProductId,
            'product_id'       => $productCode,
            'product_name'     => $product['product_name'],
            'deleted_variants' => $deletedVariants,
            'deleted_images'   => $deletedImages,
            'deleted_files'    => $deletedFiles
        ]
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('DeleteProducts error: ' . $e->getMessage());
    fail('Database error: ' . $e->getMessage(), 500);
}
