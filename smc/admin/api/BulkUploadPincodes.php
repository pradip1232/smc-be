<?php
// admin/api/BulkUploadPincodes.php



require_once __DIR__ . '/db.php';

header("Content-Type: application/json");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

function fail(string $msg, int $code = 400, array $extra = []): void {
    http_response_code($code);
    echo json_encode(['status' => false, 'message' => $msg, ...$extra]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Only POST method allowed', 405);
}

if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    fail('Please upload a valid file');
}

$file = $_FILES['file']['tmp_name'];
$ext  = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));

if (!in_array($ext, ['csv'])) {
    fail('Please upload a CSV file');
}

$handle = fopen($file, 'r');
if (!$handle) {
    fail('Unable to read uploaded file');
}

// Read header
$header = fgetcsv($handle);
$header = array_map(function($h) {
    return strtolower(trim($h));
}, $header);

$pincodeIndex = false;
$amountIndex  = false;

foreach ($header as $i => $col) {
    if (in_array($col, ['pincode', 'pin code', 'pin_code'])) {
        $pincodeIndex = $i;
    }
    if (in_array($col, ['delivery charge', 'delivery_charge', 'amount', 'charge'])) {
        $amountIndex = $i;
    }
}

if ($pincodeIndex === false) {
    fail('CSV must have a column named "Pincode"');
}

$success  = 0;
$failed   = 0;
$errors   = [];
$inserted = [];

while (($row = fgetcsv($handle)) !== false) {
    $pincode = trim($row[$pincodeIndex] ?? '');

    if (empty($pincode) || !preg_match('/^\d{6}$/', $pincode)) {
        $failed++;
        $errors[] = "Invalid pincode: $pincode";
        continue;
    }

    $amount = 0;
    if ($amountIndex !== false && isset($row[$amountIndex])) {
        $amount = is_numeric($row[$amountIndex]) ? (float)$row[$amountIndex] : 0;
    }

    // Skip if already exists
    $check = $pdo->prepare("SELECT id FROM pincodes WHERE pincode = ?");
    $check->execute([$pincode]);
    if ($check->fetch()) {
        $failed++;
        $errors[] = "Already exists: $pincode";
        continue;
    }

    // Call free API
    $apiUrl = "https://api.postalpincode.in/pincode/" . $pincode;
    $response = @file_get_contents($apiUrl);

    if ($response === false) {
        $failed++;
        $errors[] = "API failed: $pincode";
        continue;
    }

    $apiData = json_decode($response, true);

    if (
        !isset($apiData[0]['Status']) ||
        $apiData[0]['Status'] !== 'Success' ||
        empty($apiData[0]['PostOffice'][0])
    ) {
        $failed++;
        $errors[] = "Invalid pincode: $pincode";
        continue;
    }

    $post = $apiData[0]['PostOffice'][0];
    $state = trim($post['State'] ?? '');
    $city  = trim($post['District'] ?? $post['Name'] ?? '');

    if (empty($state) || empty($city)) {
        $failed++;
        $errors[] = "No state/city found: $pincode";
        continue;
    }

    // Insert
    $sql = "INSERT INTO pincodes 
            (pincode, state, city, delivery_charge, status, created_at, updated_at)
            VALUES 
            (:pincode, :state, :city, :delivery_charge, 'serviceable', NOW(), NOW())";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':pincode'         => $pincode,
        ':state'           => $state,
        ':city'            => $city,
        ':delivery_charge' => $amount
    ]);

    $success++;
    $inserted[] = [
        'pincode' => $pincode,
        'state'   => $state,
        'city'    => $city,
        'charge'  => $amount
    ];

    usleep(120000); // avoid rate limit
}

fclose($handle);

echo json_encode([
    'status'   => true,
    'message'  => 'Upload completed',
    'success'  => $success,
    'failed'   => $failed,
    'errors'   => $errors,
    'inserted' => $inserted
]);




// require_once __DIR__ . '/db.php';

// // Load PhpSpreadsheet (if you have it via Composer)
// require_once __DIR__ . '/../../vendor/autoload.php'; // adjust path if needed

// use PhpOffice\PhpSpreadsheet\IOFactory;

// header("Content-Type: application/json");
// header("Access-Control-Allow-Origin: *");
// header("Access-Control-Allow-Methods: POST, OPTIONS");
// header("Access-Control-Allow-Headers: Content-Type");

// if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
//     http_response_code(200);
//     exit;
// }

// function fail(string $msg, int $code = 400, array $extra = []): void {
//     http_response_code($code);
//     echo json_encode(['status' => false, 'message' => $msg, ...$extra]);
//     exit;
// }

// if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
//     fail('Only POST method allowed', 405);
// }

// if (!isset($_FILES['excel']) || $_FILES['excel']['error'] !== UPLOAD_ERR_OK) {
//     fail('Please upload a valid Excel file');
// }

// $file = $_FILES['excel']['tmp_name'];
// $ext  = strtolower(pathinfo($_FILES['excel']['name'], PATHINFO_EXTENSION));

// if (!in_array($ext, ['xlsx', 'xls'])) {
//     fail('Only .xlsx or .xls files are allowed');
// }

// try {
//     $spreadsheet = IOFactory::load($file);
//     $sheet = $spreadsheet->getActiveSheet();
//     $rows  = $sheet->toArray(null, true, true, true);

//     // Detect header row
//     $header = array_map('strtolower', array_map('trim', $rows[1] ?? []));
//     $pincodeCol = null;
//     $amountCol  = null;

//     foreach ($header as $col => $name) {
//         if (in_array($name, ['pincode', 'pin code', 'pin_code', 'pincode '])) {
//             $pincodeCol = $col;
//         }
//         if (in_array($name, ['amount', 'delivery_charge', 'delivery charge', 'charge'])) {
//             $amountCol = $col;
//         }
//     }

//     if (!$pincodeCol) {
//         fail('Excel must contain a column named "pincode"');
//     }

//     $success = 0;
//     $failed  = 0;
//     $errors  = [];
//     $inserted = [];

//     // Start from row 2 (skip header)
//     for ($i = 2; $i <= count($rows); $i++) {
//         $pincode = trim($rows[$i][$pincodeCol] ?? '');

//         if (empty($pincode) || !preg_match('/^\d{6}$/', $pincode)) {
//             $failed++;
//             $errors[] = "Row $i: Invalid pincode → $pincode";
//             continue;
//         }

//         $amount = 0;
//         if ($amountCol && isset($rows[$i][$amountCol])) {
//             $amount = is_numeric($rows[$i][$amountCol]) ? (float)$rows[$i][$amountCol] : 0;
//         }

//         // Check if already exists
//         $check = $pdo->prepare("SELECT id FROM pincodes WHERE pincode = ?");
//         $check->execute([$pincode]);
//         if ($check->fetch()) {
//             $failed++;
//             $errors[] = "Row $i: Pincode $pincode already exists";
//             continue;
//         }

//         // Call Postalpincode API
//         $apiUrl = "https://api.postalpincode.in/pincode/" . $pincode;
//         $response = @file_get_contents($apiUrl);

//         if ($response === false) {
//             $failed++;
//             $errors[] = "Row $i: Failed to fetch data for $pincode";
//             continue;
//         }

//         $apiData = json_decode($response, true);

//         if (
//             !isset($apiData[0]['Status']) ||
//             $apiData[0]['Status'] !== 'Success' ||
//             empty($apiData[0]['PostOffice'])
//         ) {
//             $failed++;
//             $errors[] = "Row $i: Invalid or not found pincode $pincode";
//             continue;
//         }

//         $postOffice = $apiData[0]['PostOffice'][0];
//         $state = $postOffice['State'] ?? '';
//         $city  = $postOffice['District'] ?? $postOffice['Name'] ?? '';

//         if (empty($state) || empty($city)) {
//             $failed++;
//             $errors[] = "Row $i: Could not get state/city for $pincode";
//             continue;
//         }

//         // Insert into database
//         $sql = "INSERT INTO pincodes 
//                 (pincode, state, city, delivery_charge, status, created_at, updated_at)
//                 VALUES 
//                 (:pincode, :state, :city, :delivery_charge, 'serviceable', NOW(), NOW())";

//         $stmt = $pdo->prepare($sql);
//         $stmt->execute([
//             ':pincode'         => $pincode,
//             ':state'           => $state,
//             ':city'            => $city,
//             ':delivery_charge' => $amount
//         ]);

//         $success++;
//         $inserted[] = [
//             'pincode' => $pincode,
//             'state'   => $state,
//             'city'    => $city,
//             'amount'  => $amount
//         ];

//         // Small delay to avoid rate limiting
//         usleep(200000); // 0.2 second
//     }

//     echo json_encode([
//         'status'   => true,
//         'message'  => "Upload completed",
//         'success'  => $success,
//         'failed'   => $failed,
//         'errors'   => $errors,
//         'inserted' => $inserted
//     ]);

// } catch (Exception $e) {
//     fail('Error processing Excel: ' . $e->getMessage(), 500);
// }