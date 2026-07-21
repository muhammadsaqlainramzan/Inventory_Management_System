<?php
require_once dirname(__DIR__) . '/includes/config.php';

header('Content-Type: application/json');

$product_id = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;

if ($product_id) {
    // Get current stock from remaining batch quantities
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(remaining_quantity), 0) as total, COUNT(*) as count FROM stock_batches WHERE product_id = ?");
    $stmt->execute([$product_id]);
    $stock_data = $stmt->fetch();
    
    // Weighted average cost of currently available stock.
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(remaining_quantity * invoice_rate) / NULLIF(SUM(remaining_quantity), 0), 0) as avg_price
        FROM stock_batches
        WHERE product_id = ? AND remaining_quantity > 0
    ");
    $stmt->execute([$product_id]);
    $avg = $stmt->fetch();
    
    // Get all batches
    $stmt = $pdo->prepare("
        SELECT id, batch_no, invoice_no, invoice_rate, retail_rate, quantity, remaining_quantity, purchase_date, supplier_name
        FROM stock_batches 
        WHERE product_id = ? AND quantity > 0
        ORDER BY purchase_date ASC, created_at ASC, id ASC
    ");
    $stmt->execute([$product_id]);
    $batches = $stmt->fetchAll();
    
    echo json_encode([
        'success' => true,
        'total_stock' => $stock_data['total'],
        'batch_count' => $stock_data['count'],
        'avg_price' => number_format($avg['avg_price'], 2),
        'batches' => $batches
    ]);
} else {
    echo json_encode(['success' => false, 'error' => 'No product selected']);
}
?>
