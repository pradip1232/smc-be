<?php
// admin/api/BulkUploadColors.php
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

    echo json_encode([
        'success' => false,
        'message' => $msg,
        ...$extra
    ]);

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

if ($ext !== 'csv') {
    fail('Please upload a CSV file');
}

$handle = fopen($file, 'r');

if (!$handle) {
    fail('Unable to read uploaded file');
}


// --------------------------------------------------
// Read CSV Header
// --------------------------------------------------

$header = fgetcsv($handle);

if (!$header) {
    fail('CSV file is empty');
}

$header = array_map(function ($h) {
    return strtolower(trim($h));
}, $header);

$nameIndex = false;
$codeIndex = false;

foreach ($header as $i => $col) {

    if (in_array($col, [
        'color name',
        'color_name',
        'name',
        'colour name',
        'colour_name'
    ])) {
        $nameIndex = $i;
    }

    if (in_array($col, [
        'color code',
        'color_code',
        'code',
        'hex',
        'hex code',
        'colour code'
    ])) {
        $codeIndex = $i;
    }
}

if ($nameIndex === false) {
    fail('CSV must have a column named "Color name" (or Name)');
}

if ($codeIndex === false) {
    fail('CSV must have a column named "Color code" (or Code / Hex)');
}


// --------------------------------------------------
// Variables
// --------------------------------------------------

$success  = 0;
$failed   = 0;
$errors   = [];
$inserted = [];
$toInsert = [];

// Keep track of color codes already found in CSV
$csvCodes = [];

$rowNum = 1;


// --------------------------------------------------
// Read CSV Rows
// --------------------------------------------------

while (($row = fgetcsv($handle)) !== false) {

    $rowNum++;

    $name = trim($row[$nameIndex] ?? '');
    $code = trim($row[$codeIndex] ?? '');


    // --------------------------------------------------
    // Validate Color Name
    // --------------------------------------------------

    if ($name === '') {

        $failed++;

        $errors[] = [
            'Color name' => "Color name is empty (Row $rowNum)"
        ];

        continue;
    }


    // --------------------------------------------------
    // Validate Color Code
    // --------------------------------------------------

    if ($code === '') {

        $failed++;

        $errors[] = [
            'Color code' => "Color code is empty (Row $rowNum)"
        ];

        continue;
    }


    // --------------------------------------------------
    // Normalize HEX
    // --------------------------------------------------

    if ($code[0] !== '#') {
        $code = '#' . $code;
    }

    $code = strtoupper($code);


    // --------------------------------------------------
    // Validate HEX Format
    // --------------------------------------------------

    if (!preg_match('/^#[0-9A-F]{6}$/', $code)) {

        $failed++;

        $errors[] = [
            'Color code' => "'$code' is invalid (Row $rowNum)"
        ];

        continue;
    }


    // --------------------------------------------------
    // Check Duplicate Inside CSV
    // --------------------------------------------------

    if (isset($csvCodes[$code])) {

        $failed++;

        $errors[] = [
            'Color code' =>
                "'$code' already exists in CSV (Row $rowNum, first found in Row {$csvCodes[$code]})"
        ];

        continue;
    }

    // Store CSV code with row number
    $csvCodes[$code] = $rowNum;


    // --------------------------------------------------
    // Check Duplicate Color Code in Database
    // --------------------------------------------------

    $checkCode = $pdo->prepare("
        SELECT id
        FROM colors
        WHERE code = ?
        LIMIT 1
    ");

    $checkCode->execute([$code]);

    if ($checkCode->fetch()) {

        $failed++;

        $errors[] = [
            'Color code' =>
                "'$code' already exists in database (Row $rowNum)"
        ];

        continue;
    }


    // --------------------------------------------------
    // Check Duplicate Color Name in Database
    // --------------------------------------------------

    $checkName = $pdo->prepare("
        SELECT id
        FROM colors
        WHERE name = ?
        LIMIT 1
    ");

    $checkName->execute([$name]);

    if ($checkName->fetch()) {

        $failed++;

        $errors[] = [
            'Color name' =>
                "'$name' already exists in database (Row $rowNum)"
        ];

        continue;
    }


    // --------------------------------------------------
    // Valid Row
    // --------------------------------------------------

    $toInsert[] = [
        'name' => $name,
        'code' => $code,
        'row'  => $rowNum
    ];
}

fclose($handle);


// --------------------------------------------------
// If Any Error → Don't Insert Anything
// --------------------------------------------------

if (!empty($errors)) {

    echo json_encode([
        'success' => false,
        'message' => 'Some colors already exist or contain invalid data. Nothing was uploaded.',
        'success_count' => 0,
        'failed' => $failed,
        'errors' => $errors
    ]);

    exit;
}


// --------------------------------------------------
// No Valid Rows
// --------------------------------------------------

if (empty($toInsert)) {

    fail('No valid rows found in the CSV');
}


// --------------------------------------------------
// Insert All Colors
// --------------------------------------------------

try {

    $pdo->beginTransaction();

    $sql = "
        INSERT INTO colors (name, code)
        VALUES (:name, :code)
    ";

    $stmt = $pdo->prepare($sql);


    foreach ($toInsert as $item) {

        $stmt->execute([
            ':name' => $item['name'],
            ':code' => $item['code']
        ]);

        $success++;

        $inserted[] = [
            'name' => $item['name'],
            'code' => $item['code']
        ];
    }


    $pdo->commit();


    echo json_encode([
        'success' => true,
        'message' => 'Colors uploaded successfully',
        'success_count' => $success,
        'failed' => 0,
        'errors' => [],
        'inserted' => $inserted
    ]);

} catch (Exception $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fail(
        'Database error while inserting: ' . $e->getMessage(),
        500
    );
}