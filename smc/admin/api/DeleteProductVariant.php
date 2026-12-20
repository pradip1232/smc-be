<?php
// admin/api/DeleteProductVariant.php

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

    // Parse JSON body, $_POST, and $_GET (UI sends identifiers in both query string and JSON body)
    $jsonBody = json_decode(file_get_contents('php://input'), true);
    $source = is_array($jsonBody) ? $jsonBody : [];
    foreach ($_POST as $k => $v) {
        $source[$k] = $v;
    }

    $pick = static function (array $keys) use ($source): ?string {
        foreach ($keys as $k) {
            if (isset($source[$k]) && trim((string)$source[$k]) !== '') {
                return trim((string)$source[$k]);
            }
            if (isset($_GET[$k]) && trim((string)$_GET[$k]) !== '') {
                return trim((string)$_GET[$k]);
            }
        }
        return null;
    };

    $rawProductId = $pick(['product_id', 'productId']);
    $variantId    = $pick(['variant_id']);
    $idRaw        = $pick(['id']);
    $sku          = $pick(['sku', 'sku_id']);

    $id = ($idRaw !== null && is_numeric($idRaw) && (int)$idRaw > 0) ? (int)$idRaw : null;

    if (!$variantId && !$id && !$sku) {
        http_response_code(400);
        echo json_encode(['status' => false, 'message' => 'Variant not found or missing product_id']);
        exit;
    }

    // Resolve optional product_id (supports canonical string e.g. SMC-PROD-001 or numeric products.id)
    $productCodes = [];
    if ($rawProductId !== null) {
        $productCodes[] = $rawProductId;
        if (is_numeric($rawProductId)) {
            $pStmt = $pdo->prepare('SELECT product_id FROM products WHERE id = ? OR product_id = ? LIMIT 1');
            $pStmt->execute([(int)$rawProductId, $rawProductId]);
        } else {
            $pStmt = $pdo->prepare('SELECT product_id FROM products WHERE product_id = ? LIMIT 1');
            $pStmt->execute([$rawProductId]);
        }
        $canonicalCode = $pStmt->fetchColumn();
        if ($canonicalCode && !in_array($canonicalCode, $productCodes, true)) {
            $productCodes[] = $canonicalCode;
        }
    }

    // Lookup variant in priority order: variant_id -> id -> sku/sku_id (scoped by product_id if provided)
    $variant = null;
    $scopeSql = '';
    $scopeParams = [];
    if (!empty($productCodes)) {
        $ph = implode(',', array_fill(0, count($productCodes), '?'));
        $scopeSql = " AND product_id IN ($ph)";
        $scopeParams = $productCodes;
    }

    if ($variantId) {
        $stmt = $pdo->prepare("SELECT id, variant_id, product_id, sku FROM product_variants WHERE variant_id = ?{$scopeSql} LIMIT 1");
        $stmt->execute(array_merge([$variantId], $scopeParams));
        $variant = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$variant && $id) {
        $stmt = $pdo->prepare("SELECT id, variant_id, product_id, sku FROM product_variants WHERE id = ?{$scopeSql} LIMIT 1");
        $stmt->execute(array_merge([$id], $scopeParams));
        $variant = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$variant && $sku) {
        $stmt = $pdo->prepare("SELECT id, variant_id, product_id, sku FROM product_variants WHERE sku = ?{$scopeSql} LIMIT 1");
        $stmt->execute(array_merge([$sku], $scopeParams));
        $variant = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$variant) {
        http_response_code(404);
        echo json_encode(['status' => false, 'message' => 'Variant not found or missing product_id']);
        exit;
    }

    $variantDbId = (int)$variant['id'];
    $targetVariantId = $variant['variant_id'];

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $pdo->beginTransaction();

    $imageUrls = [];
    $deletedImages = 0;
    $hasImagesTable = (bool)$pdo->query("SHOW TABLES LIKE 'product_images'")->fetchColumn();

    if ($hasImagesTable) {
        $imgFetch = $pdo->prepare('SELECT image_url FROM product_images WHERE variant_id = ?');
        $imgFetch->execute([$targetVariantId]);
        $imageUrls = $imgFetch->fetchAll(PDO::FETCH_COLUMN);

        $imgDel = $pdo->prepare('DELETE FROM product_images WHERE variant_id = ?');
        $imgDel->execute([$targetVariantId]);
        $deletedImages = $imgDel->rowCount();
    }

    $varDel = $pdo->prepare('DELETE FROM product_variants WHERE id = ?');
    $varDel->execute([$variantDbId]);
    if ($varDel->rowCount() === 0) {
        $pdo->rollBack();
        http_response_code(500);
        echo json_encode(['status' => false, 'message' => 'Failed to delete variant']);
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
        'message' => 'Variant deleted successfully',
        'deleted' => [
            'id'             => $variantDbId,
            'variant_id'     => $targetVariantId,
            'product_id'     => $variant['product_id'],
            'sku'            => $variant['sku'],
            'deleted_images' => $deletedImages,
            'deleted_files'  => $deletedFiles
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
