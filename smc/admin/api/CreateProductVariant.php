<?php
// admin/api/CreateProductVariant.php
require_once __DIR__ . '/db.php';

$uploadDir = __DIR__ . '/../../../uploads/products/';
$debugLog  = ["=== CreateProductVariant STARTED ==="];

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
    $debugLog[] = "Upload directory created";
}

// ==================== HELPERS ====================
function generateNextVariantId($pdo): string {
    $stmt = $pdo->prepare("SELECT variant_id FROM product_variants 
                           WHERE variant_id LIKE 'PROD_VAR_%' 
                           ORDER BY CAST(SUBSTRING(variant_id, 10) AS UNSIGNED) DESC LIMIT 1");
    $stmt->execute();
    $last = $stmt->fetchColumn();
    $number = $last ? (int)substr($last, 9) + 1 : 1;
    return 'PROD_VAR_' . str_pad($number, 5, '0', STR_PAD_LEFT);
}

function getUniqueVariantId($pdo): string {
    do {
        $newId = generateNextVariantId($pdo);
        $stmt  = $pdo->prepare("SELECT 1 FROM product_variants WHERE variant_id = ?");
        $stmt->execute([$newId]);
    } while ($stmt->fetchColumn());
    return $newId;
}

/*
// ========== SKU GENERATION COMMENTED OUT (now coming from UI) ==========
function generateNextSKU($pdo): string {
    $stmt = $pdo->prepare("SELECT sku FROM product_variants 
                           WHERE sku LIKE 'SKU-%' 
                           ORDER BY CAST(SUBSTRING(sku, 5) AS UNSIGNED) DESC LIMIT 1");
    $stmt->execute();
    $last = $stmt->fetchColumn();
    $next = $last ? (int)substr($last, 4) + 1 : 1;
    return 'SKU-' . str_pad($next, 5, '0', STR_PAD_LEFT);
}

function getUniqueSKU($pdo, ?string $proposed = null): string {
    if ($proposed) {
        $stmt = $pdo->prepare("SELECT 1 FROM product_variants WHERE sku = ?");
        $stmt->execute([$proposed]);
        if (!$stmt->fetchColumn()) return $proposed;
    }
    return generateNextSKU($pdo);
}
// ======================================================================
*/

function generateUniqueFilename($dir, $originalName) {
    $ext  = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $name = pathinfo($originalName, PATHINFO_FILENAME);
    $newName = $name . '.' . $ext;
    $counter = 1;
    while (file_exists($dir . $newName)) {
        $newName = $name . '_' . $counter . '.' . $ext;
        $counter++;
    }
    return $newName;
}

function fail($msg, $code = 400) {
    global $debugLog;
    http_response_code($code);
    echo json_encode(['status' => false, 'message' => $msg, 'debug' => $debugLog]);
    exit;
}

/**
 * Collect all uploaded image files no matter which field name the frontend used.
 */
function collectUploadedImages(): array {
    $files = [];

    foreach ($_FILES as $key => $file) {
        if (!preg_match('/(img|image)/i', $key)) continue;

        // Single file
        if (isset($file['tmp_name']) && is_string($file['tmp_name'])) {
            if ($file['error'] === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name'])) {
                $files[] = [
                    'tmp'  => $file['tmp_name'],
                    'name' => $file['name'],
                    'error'=> $file['error']
                ];
            }
            continue;
        }

        // Array / nested style
        if (isset($file['tmp_name']) && is_array($file['tmp_name'])) {
            $tmpNames = $file['tmp_name'];
            $names    = $file['name'];
            $errors   = $file['error'];

            $walker = function ($tmps, $nms, $errs) use (&$walker, &$files) {
                foreach ($tmps as $i => $tmp) {
                    if (is_array($tmp)) {
                        $walker($tmp, $nms[$i] ?? [], $errs[$i] ?? []);
                    } else {
                        if (($errs[$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && is_uploaded_file($tmp)) {
                            $files[] = [
                                'tmp'  => $tmp,
                                'name' => $nms[$i] ?? 'image.jpg',
                                'error'=> $errs[$i]
                            ];
                        }
                    }
                }
            };
            $walker($tmpNames, $names, $errors);
        }
    }

    return $files;
}

// ===================== MAIN =====================
$debugLog[] = "POST Data Received";
$debugLog[] = "POST keys: " . implode(', ', array_keys($_POST));
$debugLog[] = "FILES keys: " . implode(', ', array_keys($_FILES));

$productCode = $_POST['product_id'] ?? null;
if (!$productCode) fail('product_id is required');

$debugLog[] = "Product Code: " . $productCode;

// Resolve real product id
$stmt = $pdo->prepare("SELECT id FROM products WHERE product_id = ? LIMIT 1");
$stmt->execute([$productCode]);
$realProductId = $stmt->fetchColumn();
if (!$realProductId) fail('Master product not found');

// ---------- Build variants array ----------
$variantsInput = [];

// 1. Preferred: JSON in "variants"
$variantsRaw = $_POST['variants'] ?? '[]';
$decoded = json_decode($variantsRaw, true);
if (is_array($decoded) && count($decoded) > 0) {
    $variantsInput = $decoded;
    $debugLog[] = "Using variants JSON (" . count($variantsInput) . " items)";
} else {
    // 2. Fallback: individual form fields
    $variantsInput[] = [
        'sku'            => $_POST['sku'] ?? $_POST['sku_id'] ?? null,
        'color_name'     => $_POST['color_name'] ?? null,
        'color_hex'      => $_POST['color_hex'] ?? null,
        'size'           => $_POST['size'] ?? null,
        'mrp'            => $_POST['mrp'] ?? 0,
        'selling_price'  => $_POST['selling_price'] ?? 0,
        'discount_price' => $_POST['discount_price'] ?? 0,
        'stock'          => $_POST['stock'] ?? 0,
        'status'         => $_POST['status'] ?? 'active',
    ];
    $debugLog[] = "Using individual form fields as single variant";
}

$primaryIndex = (int)($_POST['primary_image_index'] ?? $_POST['primary_image_index[0]'] ?? 0);
$debugLog[] = "Primary image index: $primaryIndex";

// Collect all uploaded images
$uploadedImages = collectUploadedImages();
$debugLog[] = "Found " . count($uploadedImages) . " uploaded image(s)";

$results = [];

foreach ($variantsInput as $v) {

    // ========== SKU NOW COMES FROM UI (no generation) ==========
    $sku = $v['sku'] ?? $v['sku_id'] ?? null;

    if (empty($sku)) {
        fail('SKU is required (must come from UI)');
    }

    // Optional: trim spaces if needed
    $sku = trim($sku);
    // ==========================================================

    $variantId = getUniqueVariantId($pdo);

    $data = [
        'variant_id'        => $variantId,
        'product_id'        => $productCode,
        'sku'               => $sku,          // ← stored exactly as received
        'color_name'        => $v['color_name'] ?? null,
        'color_hex'         => $v['color_hex'] ?? null,
        'size'              => $v['size'] ?? null,
        'mrp'               => (float)($v['mrp'] ?? 0),
        'selling_price'     => (float)($v['selling_price'] ?? 0),
        'actual_cost_price' => (float)($v['actual_cost_price'] ?? 0),
        'discount_price'    => (float)($v['discount_price'] ?? 0),
        'stock'             => (int)($v['stock'] ?? 0),
        'status'            => (($v['status'] ?? 'active') === 'active') ? 1 : 0,
    ];

    $cols = array_keys($data);
    $sql  = "INSERT INTO product_variants (" . implode(", ", $cols) . ") 
             VALUES (" . str_repeat("?,", count($cols) - 1) . "?)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_values($data));

    // ---------- Save images ----------
    $imagesSaved = 0;
    foreach ($uploadedImages as $idx => $img) {
        $filename = generateUniqueFilename($uploadDir, $img['name']);
        $target   = $uploadDir . $filename;

        if (move_uploaded_file($img['tmp'], $target)) {
            $isMain  = ($idx === $primaryIndex) ? 1 : 0;
            $dbPath  = 'uploads/products/' . $filename;

            $imgStmt = $pdo->prepare(
                "INSERT INTO product_images (product_id, variant_id, image_url, is_main) 
                 VALUES (?, ?, ?, ?)"
            );
            $imgStmt->execute([$realProductId, $variantId, $dbPath, $isMain]);
            $imagesSaved++;
        }
    }

    $results[] = [
        'variant_id'   => $variantId,
        'sku'          => $sku,
        'images_saved' => $imagesSaved
    ];
}

echo json_encode([
    'status'     => true,
    'message'    => 'Variants created successfully',
    'product_id' => $productCode,
    'variants'   => $results,
    'debug'      => $debugLog
], JSON_PRETTY_PRINT);