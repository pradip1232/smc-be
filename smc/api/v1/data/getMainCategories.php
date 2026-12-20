
<?php
// Force PHP to display all diagnostics immediately


ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// React-friendly CORS support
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
    // Optional: filter by main_category_id
    $main_category_id = isset($_GET['main_category_id']) && is_numeric($_GET['main_category_id']) 
                        ? (int)$_GET['main_category_id'] 
                        : null;

    $sql = "
        SELECT 
            mc.id AS main_id,
            mc.name AS main_name,
            c.id AS sub_id,
            c.name AS sub_name,
            c.image AS sub_image
        FROM main_categories mc
        INNER JOIN categories c ON c.main_category_id = mc.id
    ";

    $params = [];
    if ($main_category_id) {
        $sql .= " WHERE mc.id = :main_category_id";
        $params[':main_category_id'] = $main_category_id;
    }

    $sql .= " ORDER BY mc.id ASC, c.id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Group data
    $result = [];
    foreach ($rows as $row) {
        $mainId = $row['main_id'];

        if (!isset($result[$mainId])) {
            $result[$mainId] = [
                'id'             => (int)$row['main_id'],
                'name'           => $row['main_name'],
                'sub_categories' => []
            ];
        }

        // Add subcategory (now includes image)
        $result[$mainId]['sub_categories'][] = [
            'id'    => (int)$row['sub_id'],
            'name'  => $row['sub_name'],
            'image' => $row['sub_image']   // ← added
        ];
    }

    // Convert to indexed array
    $data = array_values($result);

    echo json_encode([
        'status'                => true,
        'message'               => 'Main categories with subcategories fetched successfully',
        'total_main_categories' => count($data),
        'data'                  => $data
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => false,
        'message' => 'Server error: ' . $e->getMessage()
    ]);
}



// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

// // React-friendly CORS support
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
//     // Optional: filter by main_category_id
//     $main_category_id = isset($_GET['main_category_id']) && is_numeric($_GET['main_category_id']) 
//                         ? (int)$_GET['main_category_id'] 
//                         : null;

//     $sql = "
//         SELECT 
//             mc.id AS main_id,
//             mc.name AS main_name,
//             c.id AS sub_id,
//             c.name AS sub_name
//         FROM main_categories mc
//         INNER JOIN categories c ON c.main_category_id = mc.id
//     ";

//     $params = [];

//     if ($main_category_id) {
//         $sql .= " WHERE mc.id = :main_category_id";
//         $params[':main_category_id'] = $main_category_id;
//     }

//     $sql .= " ORDER BY mc.id ASC, c.id ASC";

//     $stmt = $pdo->prepare($sql);
//     $stmt->execute($params);
//     $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

//     // Group data
//     $result = [];

//     foreach ($rows as $row) {
//         $mainId = $row['main_id'];

//         if (!isset($result[$mainId])) {
//             $result[$mainId] = [
//                 'id'             => (int)$row['main_id'],
//                 'name'           => $row['main_name'],
//                 'sub_categories' => []
//             ];
//         }

//         // Add subcategory
//         $result[$mainId]['sub_categories'][] = [
//             'id'   => (int)$row['sub_id'],
//             'name' => $row['sub_name']
//         ];
//     }

//     // Convert to indexed array
//     $data = array_values($result);

//     echo json_encode([
//         'status'                => true,
//         'message'               => 'Main categories with subcategories fetched successfully',
//         'total_main_categories' => count($data),
//         'data'                  => $data
//     ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

// } catch (PDOException $e) {
//     http_response_code(500);
//     echo json_encode([
//         'status'  => false,
//         'message' => 'Database error: ' . $e->getMessage()
//     ]);
// } catch (Exception $e) {
//     http_response_code(500);
//     echo json_encode([
//         'status'  => false,
//         'message' => 'Server error: ' . $e->getMessage()
//     ]);
// }




// Force PHP to display all diagnostics immediately
// ini_set('display_errors', 1);
// ini_set('display_startup_errors', 1);
// error_reporting(E_ALL);

// // React-friendly CORS support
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
//     // Optional: filter by main_category_id
//     $main_category_id = isset($_GET['main_category_id']) && is_numeric($_GET['main_category_id']) 
//                         ? (int)$_GET['main_category_id'] 
//                         : null;

//     $sql = "
//         SELECT 
//             mc.id AS main_id,
//             mc.name AS main_name,
//             mc.image AS main_image,
//             mc.description AS main_description,
//             mc.status AS main_status,
//             mc.created_at AS main_created_at,
//             mc.updated_at AS main_updated_at,
//             c.id AS sub_id,
//             c.name AS sub_name,
//             c.description AS sub_description,
//             c.image AS sub_image,
//             c.main_category_id,
//             c.created_at AS sub_created_at,
//             c.updated_at AS sub_updated_at
//         FROM main_categories mc
//         LEFT JOIN categories c ON c.main_category_id = mc.id
//     ";

//     $params = [];

//     if ($main_category_id) {
//         $sql .= " WHERE mc.id = :main_category_id";
//         $params[':main_category_id'] = $main_category_id;
//     }

//     $sql .= " ORDER BY mc.id ASC, c.id ASC";

//     $stmt = $pdo->prepare($sql);
//     $stmt->execute($params);
//     $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

//     // Group data
//     $result = [];

//     foreach ($rows as $row) {
//         $mainId = $row['main_id'];

//         if (!isset($result[$mainId])) {
//             $result[$mainId] = [
//                 'id'                   => (int)$row['main_id'],
//                 'name'                 => $row['main_name'],
//                 'image'                => $row['main_image'],
//                 'description'          => $row['main_description'],
//                 'status'               => (int)$row['main_status'],
//                 'created_at'           => $row['main_created_at'],
//                 'updated_at'           => $row['main_updated_at'],
//                 'sub_categories_count' => 0,
//                 'sub_categories'       => []
//             ];
//         }

//         // Add subcategory only if it exists
//         if (!empty($row['sub_id'])) {
//             $result[$mainId]['sub_categories'][] = [
//                 'id'               => (int)$row['sub_id'],
//                 'name'             => $row['sub_name'],
//                 'description'      => $row['sub_description'],
//                 'image'            => $row['sub_image'],
//                 'main_category_id' => (int)$row['main_category_id'],
//                 'created_at'       => $row['sub_created_at'],
//                 'updated_at'       => $row['sub_updated_at']
//             ];
//             $result[$mainId]['sub_categories_count']++;
//         }
//     }

//     // Convert associative array to indexed array
//     $data = array_values($result);

//     echo json_encode([
//         'status'                 => true,
//         'message'                => 'Main categories with subcategories fetched successfully',
//         'total_main_categories'  => count($data),
//         'data'                   => $data
//     ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

// } catch (PDOException $e) {
//     http_response_code(500);
//     echo json_encode([
//         'status'  => false,
//         'message' => 'Database error: ' . $e->getMessage()
//     ]);
// } catch (Exception $e) {
//     http_response_code(500);
//     echo json_encode([
//         'status'  => false,
//         'message' => 'Server error: ' . $e->getMessage()
//     ]);
// }