<?php
require_once __DIR__ . '/db.php';

try {
    // Get all products (including product_name)
    $products = $pdo->query("SELECT `id`, `product_id`, `product_name` FROM `products` WHERE 1")
                    ->fetchAll(PDO::FETCH_ASSOC);

    // Get all variants
    $variants = $pdo->query("SELECT `id`, `variant_id`, `product_id` FROM `product_variants` WHERE 1")
                    ->fetchAll(PDO::FETCH_ASSOC);

    // Group variants by product_id
    $variantsByProduct = [];
    foreach ($variants as $v) {
        $pid = $v['product_id'];
        $variantsByProduct[$pid][] = [
            'id'         => $v['id'],
            'variant_id' => $v['variant_id']
        ];
    }

    // Build final data
    $data = [];
    foreach ($products as $product) {
        // Change to $product['id'] if that is the real key used in product_variants.product_id
        $pid = $product['product_id'];

        $data[] = [
            'product_id'   => $pid,
            'product_name' => $product['product_name'],
            'variants'     => $variantsByProduct[$pid] ?? []
        ];
    }

    // Success response
    $response = [
        'status' => 'success',
        'message'    => 'Products and variants fetched successfully',
        'data'   => $data
    ];

} catch (Exception $e) {
    // Error response
    $response = [
        'status' => 'error',
        'message'    => $e->getMessage(),
        'data'   => []
    ];
}

// Output JSON
header('Content-Type: application/json');
echo json_encode($response, JSON_PRETTY_PRINT);