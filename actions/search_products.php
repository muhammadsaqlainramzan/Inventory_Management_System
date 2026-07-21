<?php
require_once dirname(__DIR__) . '/includes/config.php';

header('Content-Type: application/json');

$search = isset($_GET['search']) ? trim($_GET['search']) : '';

if (strlen($search) < 1) {
    echo json_encode(['success' => true, 'products' => []]);
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT DISTINCT 
            p.id, 
            p.product_name, 
            p.brand, 
            p.model,
            COALESCE(MIN(sb.retail_rate), MIN(sb.invoice_rate)) as selling_price,
            COALESCE(SUM(sb.remaining_quantity), 0) as available_stock
        FROM products p
        LEFT JOIN stock_batches sb ON p.id = sb.product_id AND sb.remaining_quantity > 0
        WHERE p.product_name LIKE ? 
           OR p.brand LIKE ? 
           OR p.model LIKE ?
        GROUP BY p.id
        HAVING available_stock > 0
        ORDER BY p.product_name ASC
        LIMIT 20
    ");
    
    $searchParam = "%$search%";
    $stmt->execute([$searchParam, $searchParam, $searchParam]);
    $products = $stmt->fetchAll();
    
    echo json_encode([
        'success' => true,
        'products' => $products,
        'count' => count($products)
    ]);
    
} catch(Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>