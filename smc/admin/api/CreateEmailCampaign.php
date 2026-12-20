<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/db.php';

// ========== Get Input ==========
$subject          = trim($_POST['subject'] ?? '');
$email_body       = $_POST['email_body'] ?? '';
$recipient_type   = trim($_POST['recipient_type'] ?? '');
$custom_emails    = $_POST['custom_emails'] ?? '';
$email_footer     = $_POST['email_footer'] ?? 'Shree Mahaveer Collections | Unsubscribe';
$created_by_id    = $_POST['created_by_user_id'] ?? null;
$created_by_email = $_POST['created_by_email'] ?? null;

// ========== Validation ==========
if (empty($subject) || empty($email_body) || empty($recipient_type)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Subject, Email Body and Recipient Type are required'
    ]);
    exit;
}

$allowed_types = ['all_users', 'customers_with_orders', 'inactive_users', 'custom'];
if (!in_array($recipient_type, $allowed_types)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid recipient_type. Allowed: all_users, customers_with_orders, inactive_users, custom'
    ]);
    exit;
}

// ========== Handle Banner Image ==========
$banner_image = null;

if (!empty($_FILES['banner_image']['name'])) {
    $file = $_FILES['banner_image'];
    $allowed_types_img = ['image/jpeg', 'image/png', 'image/webp'];

    if (!in_array($file['type'], $allowed_types_img)) {
        echo json_encode(['success' => false, 'message' => 'Only JPG, PNG, WebP allowed']);
        exit;
    }

    if ($file['size'] > 2 * 1024 * 1024) {
        echo json_encode(['success' => false, 'message' => 'Banner image max size is 2MB']);
        exit;
    }

    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = 'banner_' . time() . '_' . uniqid() . '.' . $ext;
    $upload_dir = __DIR__ . '/uploads/email_banners/';

    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }

    if (move_uploaded_file($file['tmp_name'], $upload_dir . $filename)) {
        $banner_image = 'uploads/email_banners/' . $filename;
    }
}

// ========== Prepare Custom Emails ==========
$custom_emails_json = null;
if ($recipient_type === 'custom' && !empty($custom_emails)) {
    if (is_string($custom_emails)) {
        $emails = array_filter(array_map('trim', explode(',', $custom_emails)));
    } else {
        $emails = $custom_emails;
    }
    $custom_emails_json = json_encode(array_values($emails));
}

try {
    $sql = "INSERT INTO email_campaigns (
                subject, 
                email_body, 
                banner_image, 
                recipient_type, 
                custom_emails, 
                email_footer, 
                created_by_user_id, 
                created_by_email,
                status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'draft')";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $subject,
        $email_body,
        $banner_image,
        $recipient_type,
        $custom_emails_json,
        $email_footer,
        $created_by_id,
        $created_by_email
    ]);

    $campaign_id = $pdo->lastInsertId();

    echo json_encode([
        'success'     => true,
        'message'     => 'Email campaign created successfully',
        'campaign_id' => $campaign_id
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}