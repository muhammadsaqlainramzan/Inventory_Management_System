<?php
require_once dirname(__DIR__) . '/includes/config.php';

header('Content-Type: application/json');

$product_id = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;

if ($product_id <= 0) {
    echo json_encode(['success' => false, 'error' => 'Invalid product ID']);
    exit;
}

try {
    // Get product details with available stock
    $stmt = $pdo->prepare("
        SELECT 
            p.id,
            p.product_name,
            p.brand,
            p.model,
            COALESCE(SUM(sb.remaining_quantity), 0) as total_stock,
            COUNT(sb.id) as batch_count
        FROM products p
        LEFT JOIN stock_batches sb ON p.id = sb.product_id AND sb.remaining_quantity > 0
        WHERE p.id = ?
        GROUP BY p.id
    ");
    $stmt->execute([$product_id]);
    $product = $stmt->fetch();
    
    // Get individual batches with FIFO order
    $stmt = $pdo->prepare("
        SELECT 
            sb.id as batch_id,
            sb.batch_no,
            sb.invoice_no,
            sb.invoice_rate as purchase_price,
            sb.retail_rate as selling_price,
            sb.remaining_quantity as available_stock,
            sb.purchase_date,
            sb.supplier_name
        FROM stock_batches sb
        WHERE sb.product_id = ? AND sb.remaining_quantity > 0
        ORDER BY sb.purchase_date ASC, sb.created_at ASC, sb.id ASC
    ");
    $stmt->execute([$product_id]);
    $batches = $stmt->fetchAll();
    
    echo json_encode([
        'success' => true,
        'product' => $product,
        'batches' => $batches,
        'total_stock' => $product['total_stock'] ?? 0
    ]);
    
} catch(Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
