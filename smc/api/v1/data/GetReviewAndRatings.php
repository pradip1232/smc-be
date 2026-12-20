<?php
// Force PHP to display all diagnostics immediately
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Allow-Credentials: false');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once '../../../db/db_con.php';

if (!isset($pdo) || !$pdo) {
    http_response_code(500);
    echo json_encode(['status' => false, 'message' => 'DB connection error']);
    exit;
}

try {
    $product_id = isset($_GET['product_id']) ? trim($_GET['product_id']) : null;

    if (empty($product_id)) {
        http_response_code(400);
        echo json_encode([
            'status'  => false,
            'message' => 'product_id is required'
        ]);
        exit;
    }

    // Fetch reviews (including updated fields)
    $stmt = $pdo->prepare("
        SELECT 
            id,
            rating,
            review_text,
            updated_rating,
            updated_text_review,
            user_name,
            user_email,
            created_at
        FROM product_reviews
        WHERE product_id = :product_id
          AND status = 1
        ORDER BY created_at DESC
    ");
    $stmt->execute(['product_id' => $product_id]);
    $rawReviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Process reviews → prefer updated values if available
    $reviews = [];
    foreach ($rawReviews as $row) {
        $reviews[] = [
            'id'          => $row['id'],
            'rating'      => $row['updated_rating'] !== null ? (float)$row['updated_rating'] : (float)$row['rating'],
            'review_text' => !empty($row['updated_text_review']) ? $row['updated_text_review'] : $row['review_text'],
            'user_name'   => $row['user_name'],
            'user_email'  => $row['user_email'],
            'created_at'  => $row['created_at']
        ];
    }

    // Calculate average using final (updated or original) ratings
    $totalReviews = count($reviews);
    $averageRating = 0;

    if ($totalReviews > 0) {
        $sum = 0;
        foreach ($reviews as $r) {
            $sum += $r['rating'];
        }
        $averageRating = round($sum / $totalReviews, 1);
    }

    echo json_encode([
        'status'         => true,
        'product_id'     => $product_id,
        'total_reviews'  => $totalReviews,
        'average_rating' => $averageRating,
        'reviews'        => $reviews
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => false,
        'message' => 'Database error',
        'error'   => $e->getMessage()
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => false,
        'message' => 'Server error',
        'error'   => $e->getMessage()
    ]);
}

// // Force PHP to display all diagnostics immediately
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

// header('Content-Type: application/json');
// header('Access-Control-Allow-Origin: *');
// header('Access-Control-Allow-Methods: GET, OPTIONS');
// header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
// header('Access-Control-Allow-Credentials: false');

// if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
//     http_response_code(204);
//     exit;
// }

// require_once '../../../db/db_con.php';

// if (!isset($pdo) || !$pdo) {
//     http_response_code(500);
//     echo json_encode(['status' => false, 'message' => 'DB connection error']);
//     exit;
// }

// try {
//     $product_id = isset($_GET['product_id']) ? trim($_GET['product_id']) : null;

//     if (empty($product_id)) {
//         http_response_code(400);
//         echo json_encode([
//             'status'  => false,
//             'message' => 'product_id is required'
//         ]);
//         exit;
//     }

//     // Fetch only required fields
//     $stmt = $pdo->prepare("
//         SELECT 
//             id,
//             rating,
//             review_text,
//             user_name,
//             user_email,
//             created_at
//         FROM product_reviews
//         WHERE product_id = :product_id
//           AND status = 1
//         ORDER BY created_at DESC
//     ");
//     $stmt->execute(['product_id' => $product_id]);
//     $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

//     // Get total reviews and average rating
//     $stmt2 = $pdo->prepare("
//         SELECT 
//             COUNT(*) AS total_reviews,
//             ROUND(AVG(rating), 1) AS average_rating
//         FROM product_reviews
//         WHERE product_id = :product_id
//           AND status = 1
//     ");
//     $stmt2->execute(['product_id' => $product_id]);
//     $summary = $stmt2->fetch(PDO::FETCH_ASSOC);

//     echo json_encode([
//         'status'         => true,
//         'product_id'     => $product_id,
//         'total_reviews'  => (int) $summary['total_reviews'],
//         'average_rating' => $summary['average_rating'] !== null ? (float) $summary['average_rating'] : 0,
//         'reviews'        => $reviews
//     ]);

// } catch (PDOException $e) {
//     http_response_code(500);
//     echo json_encode([
//         'status'  => false,
//         'message' => 'Database error',
//         'error'   => $e->getMessage()
//     ]);
// } catch (Exception $e) {
//     http_response_code(500);
//     echo json_encode([
//         'status'  => false,
//         'message' => 'Server error',
//         'error'   => $e->getMessage()
//     ]);
// }