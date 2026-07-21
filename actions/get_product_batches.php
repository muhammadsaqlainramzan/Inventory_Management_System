<?php
require_once dirname(__DIR__) . '/includes/config.php';

header('Content-Type: application/json');

$product_id = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;

if ($product_id) {
    $stmt = $pdo->prepare("
        SELECT sb.*, p.product_name, p.brand, p.model
        FROM stock_batches sb
        JOIN products p ON sb.product_id = p.id
        WHERE sb.product_id = ? AND sb.remaining_quantity > 0
        ORDER BY sb.purchase_date ASC, sb.created_at ASC, sb.id ASC
    ");
    $stmt->execute([$product_id]);
    $batches = $stmt->fetchAll();
    
    echo json_encode([
        'success' => true,
        'batches' => $batches
    ]);
} else {
    echo json_encode(['success' => false, 'error' => 'No product selected']);
}
?>
