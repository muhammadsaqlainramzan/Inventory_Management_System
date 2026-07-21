<?php
require_once dirname(__DIR__) . '/includes/config.php';

header('Content-Type: application/json');

$return_id = $_GET['return_id'] ?? 0;

// Get return details
$stmt = $pdo->prepare("SELECT * FROM sales_returns WHERE id = ?");
$stmt->execute([$return_id]);
$return = $stmt->fetch();

if($return) {
    // Get return items
    $stmt = $pdo->prepare("
        SELECT sri.*, p.product_name 
        FROM sales_return_items sri
        JOIN products p ON sri.product_id = p.id
        WHERE sri.return_id = ?
    ");
    $stmt->execute([$return_id]);
    $items = $stmt->fetchAll();
    
    echo json_encode([
        'return_date' => $return['return_date'],
        'original_invoice_no' => $return['original_invoice_no'],
        'customer_name' => $return['customer_name'],
        'customer_phone' => $return['customer_phone'],
        'total_return_amount' => $return['total_return_amount'],
        'reason' => $return['reason'],
        'items' => $items
    ]);
} else {
    echo json_encode(['error' => 'Return not found']);
}
?>