<?php
// admin/api/DeleteMasterProduct.php

ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json');

try {
    require_once __DIR__ . '/db.php';

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new Exception('Database connection ($pdo) not found');
    }

    if (!in_array($_SERVER['REQUEST_METHOD'], ['DELETE', 'POST'], true)) {
        http_response_code(405);
        echo json_encode(['status' => false, 'message' => 'Method not allowed']);
        exit;
    }

    // Parse JSON body, $_POST, and $_GET
    $jsonBody = json_decode(file_get_contents('php://input'), true);
    $source = is_array($jsonBody) ? $jsonBody : [];
    foreach ($_POST as $k => $v) {
        $source[$k] = $v;
    }

    $id = isset($source['id']) && $source['id'] !== ''
        ? (int)$source['id']
        : (isset($_GET['id']) && $_GET['id'] !== '' ? (int)$_GET['id'] : null);
    $productId = isset($source['product_id']) && trim((string)$source['product_id']) !== ''
        ? trim((string)$source['product_id'])
        : (isset($_GET['product_id']) && trim((string)$_GET['product_id']) !== '' ? trim((string)$_GET['product_id']) : null);

    if ((!$id || $id <= 0) && !$productId) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Valid id or product_id is required']);
        exit;
    }

    if ($id && $id > 0) {
        $findStmt = $pdo->prepare('SELECT id, product_id, product_name FROM products WHERE id = ? LIMIT 1');
        $findStmt->execute([$id]);
    } else {
        $findStmt = $pdo->prepare('SELECT id, product_id, product_name FROM products WHERE product_id = ? LIMIT 1');
        $findStmt->execute([$productId]);
    }
    $product = $findStmt->fetch(PDO::FETCH_ASSOC);

    if (!$product) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Product not found']);
        exit;
    }

    $dbProductId = (int)$product['id'];
    $productCode = $product['product_id'];

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $pdo->beginTransaction();

    // Check whether product_variants table exists
    $hasVariantsTable = (bool)$pdo->query("SHOW TABLES LIKE 'product_variants'")->fetchColumn();
    $variantIds = [];
    $deletedVariants = 0;

    if ($hasVariantsTable) {
        $varFetch = $pdo->prepare('SELECT variant_id FROM product_variants WHERE product_id = ?');
        $varFetch->execute([$productCode]);
        $variantIds = $varFetch->fetchAll(PDO::FETCH_COLUMN);
    }

    // Collect image URLs before deleting DB rows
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

    // Delete variants linked to products.product_id
    if ($hasVariantsTable) {
        $varDel = $pdo->prepare('DELETE FROM product_variants WHERE product_id = ?');
        $varDel->execute([$productCode]);
        $deletedVariants = $varDel->rowCount();
    }

    // Delete master product
    $prodDel = $pdo->prepare('DELETE FROM products WHERE id = ?');
    $prodDel->execute([$dbProductId]);
    if ($prodDel->rowCount() === 0) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to delete product']);
        exit;
    }

    $pdo->commit();

    // Best-effort cleanup of unreferenced local image files inside uploads/products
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
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        'status'  => false,
        'message' => 'Server Error',
        'error'   => $e->getMessage()
    ]);
}
