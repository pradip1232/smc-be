<?php
// GenerateAdminInvoice.php - Your Brand Only (Shree Mahaveer Collections)
ini_set('display_errors', 1);          // Enable for debugging (change to 0 later)
error_reporting(E_ALL);

require_once __DIR__ . '../../../vendor/autoload.php';
require_once __DIR__ . '/db.php';
header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
$order_id = trim($input['order_id'] ?? '');

$debug = []; // Collect all debug messages

// ======================
// STEP 1: Check Order ID
// ======================
$debug[] = "STEP 1: Received order_id = " . ($order_id ?: 'EMPTY');

if (empty($order_id)) {
    echo json_encode([
        'success' => false,
        'message' => 'Order ID is required',
        'debug'   => $debug
    ]);
    exit;
}

// ======================
// STEP 2: Fetch Order
// ======================
$debug[] = "STEP 2: Searching in orders table with order_id = $order_id";

$stmt = $pdo->prepare("SELECT * FROM orders WHERE order_id = ?");
$stmt->execute([$order_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    $debug[] = "STEP 2 FAILED: Order not found in orders table";
    echo json_encode([
        'success' => false,
        'message' => 'Order not found',
        'debug'   => $debug
    ]);
    exit;
}

$debug[] = "STEP 2 SUCCESS: Order found. Order ID = " . $order['order_id'];

// Numeric order_id
$numeric_order_id = (int) str_replace(['SMC-ODR-', 'ODR-'], '', $order_id);
$debug[] = "Numeric order_id = $numeric_order_id";

// ======================
// STEP 3: Fetch Items
// ======================
$itemStmt = $pdo->prepare("
    SELECT oi.*, p.product_name, p.price as base_price, p.discount_price,
           p.color, p.material, p.size
    FROM order_items oi
    LEFT JOIN products p ON oi.product_id = p.id
    WHERE oi.order_id = ?
");
$itemStmt->execute([$numeric_order_id]);
$items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

$debug[] = "STEP 3: Found " . count($items) . " items for this order";

// ======================
// STEP 4: Generate PDF
// ======================
try {
    $mpdf = new \Mpdf\Mpdf([
        'format' => 'A4',
        'margin_top' => 8,
        'margin_bottom' => 8,
        'margin_left' => 8,
        'margin_right' => 8
    ]);

    $html = '
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; line-height: 1.4; }
        .label { border: 2px solid #000; padding: 12px; margin-bottom: 15px; }
        .invoice { border: 2px solid #000; padding: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #000; padding: 6px; vertical-align: top; }
        th { background-color: #f0f0f0; }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .brand { font-size: 18px; font-weight: bold; color: #000; }
    </style>

    <!-- SHIPPING LABEL -->
    <div class="label">
        <table>
            <tr>
                <td width="25%" class="center">
                    <strong class="brand">Shree Mahaveer Collections</strong><br>
                    <small>Your Trusted Brand</small>
                </td>
                <td width="50%" class="center">
                    <strong>Shipping / Customer Address</strong><br><br>
                    <strong>Name:</strong> '. htmlspecialchars($order['customer_name'] ?? '') .'<br>
                    '. nl2br(htmlspecialchars($order['shipping_address'] ?? '')) .'
                </td>
                <td width="25%" class="center">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=140x140&data=https://shreemahaveercollections.com/products" /><br>
                    <strong>Scan for Products</strong>
                </td>
            </tr>
        </table>
        <hr>
        <table>
            <tr>
                <td><strong>Order ID:</strong> '. htmlspecialchars($order_id) .'</td>
                <td><strong>Sold By:</strong> Shree Mahaveer Collections</td>
            </tr>
        </table>
    </div>

    <!-- TAX INVOICE -->
    <div class="invoice">
        <h2 class="center bold">Tax Invoice</h2>
        
        <table>
            <tr>
                <td><strong>Order No:</strong> '. htmlspecialchars($order_id) .'</td>
                <td><strong>Invoice No:</strong> INV-'. substr($order_id, -6) .'</td>
            </tr>
        </table>

        <table>
            <tr>
                <th>Product</th>
                <th>Color / Size</th>
                <th>Qty</th>
                <th>Rate</th>
                <th>Amount</th>
            </tr>';

    $total = 0;
    foreach ($items as $item) {
        $amount = $item['quantity'] * ($item['unit_price'] ?? 0);
        $total += $amount;
        
        $colorSize = '';
        if (!empty($item['selected_color'])) $colorSize .= $item['selected_color'];
        if (!empty($item['selected_size'])) $colorSize .= ' | ' . $item['selected_size'];

        $html .= '
            <tr>
                <td>'. htmlspecialchars($item['product_name'] ?? 'N/A') .'</td>
                <td>'. htmlspecialchars($colorSize) .'</td>
                <td class="center">'. $item['quantity'] .'</td>
                <td class="right">₹'. number_format($item['unit_price'] ?? 0, 2) .'</td>
                <td class="right">₹'. number_format($amount, 2) .'</td>
            </tr>';
    }

    $html .= '
        </table>

        <table>
            <tr>
                <td class="right bold">Total Payable</td>
                <td class="right bold">₹'. number_format($order['total_amount'] ?? $total, 2) .'</td>
            </tr>
        </table>

        <div class="center">
            <img src="https://api.qrserver.com/v1/create-qr-code/?size=100x100&data=https://shreemahaveercollections.com/products" /><br>
            <strong>Authorized Signature - Shree Mahaveer Collections</strong>
        </div>
    </div>';

    $mpdf->WriteHTML($html);

    $filename = 'invoice_' . $order_id . '.pdf';
    $savePath = 'invoices/' . $filename;

    if (!is_dir('invoices')) {
        mkdir('invoices', 0777, true);
        $debug[] = "Created invoices folder";
    }

    $mpdf->Output($savePath, 'F');
    $debug[] = "STEP 4 SUCCESS: PDF generated → $savePath";

} catch (Exception $e) {
    $debug[] = "STEP 4 FAILED: PDF Error → " . $e->getMessage();
    echo json_encode([
        'success' => false,
        'message' => 'Failed to generate PDF',
        'debug'   => $debug
    ]);
    exit;
}

// ======================
// STEP 5: Update invoice_print_count
// ======================
$newCount = 0;

try {
    $debug[] = "STEP 5: Searching in order_actions table with order_id = $order_id";

    $checkStmt = $pdo->prepare("SELECT id, invoice_print_count FROM order_actions WHERE order_id = ? LIMIT 1");
    $checkStmt->execute([$order_id]);
    $action = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if ($action) {
        $debug[] = "STEP 5 FOUND: Record found in order_actions (ID = {$action['id']})";
        $debug[] = "Current invoice_print_count = " . $action['invoice_print_count'];

        $newCount = (int)$action['invoice_print_count'] + 1;

        $updateStmt = $pdo->prepare("UPDATE order_actions SET invoice_print_count = ? WHERE id = ?");
        $updateStmt->execute([$newCount, $action['id']]);

        $debug[] = "STEP 5 SUCCESS: invoice_print_count updated to $newCount";
    } else {
        $debug[] = "STEP 5 NOT FOUND: No record in order_actions for this order_id";

        $insertStmt = $pdo->prepare("
            INSERT INTO order_actions 
            (order_id, action_type, invoice_print_count, created_at) 
            VALUES (?, 'invoice_print', 1, NOW())
        ");
        $insertStmt->execute([$order_id]);
        $newCount = 1;

        $debug[] = "STEP 5 SUCCESS: New record inserted with invoice_print_count = 1";
    }

} catch (Exception $e) {
    $debug[] = "STEP 5 ERROR: " . $e->getMessage();
}

// ======================
// FINAL RESPONSE
// ======================
echo json_encode([
    'success'             => true,
    'message'             => 'Invoice generated successfully with your brand',
    'filename'            => $filename,
    'pdf_url'             => 'https://shreemahaveercollections.com/apis/v1/smc/admin/api/invoices/' . $filename,
    'invoice_print_count' => $newCount,
    'debug'               => $debug
], JSON_PRETTY_PRINT);
?>