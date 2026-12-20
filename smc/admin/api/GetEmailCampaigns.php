<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/db.php';

$page       = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit      = isset($_GET['limit']) ? max(1, intval($_GET['limit'])) : 10;
$offset     = ($page - 1) * $limit;
$search     = isset($_GET['search']) ? trim($_GET['search']) : '';
$start_date = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';
$end_date   = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';
$status     = isset($_GET['status']) ? trim($_GET['status']) : '';

try {
    // ========== Summary ==========
    $summarySql = "SELECT 
                        COUNT(*) as total_campaigns,
                        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                        SUM(CASE WHEN status = 'sending' THEN 1 ELSE 0 END) as sending,
                        SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft,
                        COALESCE(SUM(total_sent), 0) as total_emails_sent
                   FROM email_campaigns";
    $summary = $pdo->query($summarySql)->fetch(PDO::FETCH_ASSOC);

    // ========== WHERE Conditions ==========
    $where = " WHERE 1=1 ";
    $params = [];

    if (!empty($search)) {
        $where .= " AND (subject LIKE ? OR created_by_email LIKE ? OR recipient_type LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $params[] = "%$search%";
    }

    if (!empty($start_date)) {
        $where .= " AND DATE(created_at) >= ?";
        $params[] = $start_date;
    }

    if (!empty($end_date)) {
        $where .= " AND DATE(created_at) <= ?";
        $params[] = $end_date;
    }

    if (!empty($status)) {
        $where .= " AND status = ?";
        $params[] = $status;
    }

    // ========== Total Count ==========
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM email_campaigns $where");
    $countStmt->execute($params);
    $totalRecords = $countStmt->fetchColumn();
    $totalPages = $totalRecords > 0 ? ceil($totalRecords / $limit) : 0;

    // ========== Fetch List ==========
    $listSql = "SELECT * FROM email_campaigns 
                $where 
                ORDER BY id DESC 
                LIMIT $limit OFFSET $offset";

    $listStmt = $pdo->prepare($listSql);
    $listStmt->execute($params);
    $campaigns = $listStmt->fetchAll(PDO::FETCH_ASSOC);

    // Decode custom_emails
    foreach ($campaigns as &$campaign) {
        $campaign['custom_emails'] = $campaign['custom_emails'] 
            ? json_decode($campaign['custom_emails'], true) 
            : [];
    }

    // ========== Response ==========
    echo json_encode([
        'success' => true,
        'summary' => [
            'total_campaigns'   => (int)$summary['total_campaigns'],
            'completed'         => (int)$summary['completed'],
            'sending'           => (int)$summary['sending'],
            'draft'             => (int)$summary['draft'],
            'total_emails_sent' => (int)$summary['total_emails_sent']
        ],
        // 'pagination' => [
            'current_page'  => $page,
            'per_page'      => $limit,
            'total_records' => (int)$totalRecords,
            'total_pages'   => (int)$totalPages,
        // ],
        'data' => $campaigns
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}