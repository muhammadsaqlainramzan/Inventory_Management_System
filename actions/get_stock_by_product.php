<?php
require_once dirname(__DIR__) . '/includes/config.php';

header('Content-Type: application/json');

$product_id = $_GET['product_id'] ?? 0;

if($product_id) {
    $stmt = $pdo->prepare("
        SELECT id, invoice_rate, retail_rate, remaining_quantity, purchase_date, invoice_no, supplier_name
        FROM stock_batches
        WHERE product_id = ? AND remaining_quantity > 0
        ORDER BY purchase_date ASC, created_at ASC, id ASC
    ");
    $stmt->execute([$product_id]);
    $batches = $stmt->fetchAll();
    echo json_encode($batches);
} else {
    echo json_encode([]);
}
?>
