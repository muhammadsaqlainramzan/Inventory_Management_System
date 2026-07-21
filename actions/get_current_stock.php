<?php
require_once dirname(__DIR__) . '/includes/config.php';

header('Content-Type: application/json');

$product_id = isset($_GET['product_id']) ? (int)$_GET['product_id'] : 0;

$stmt = $pdo->prepare("SELECT COALESCE(SUM(remaining_quantity), 0) as total FROM stock_batches WHERE product_id = ?");
$stmt->execute([$product_id]);
$stock = $stmt->fetch();

echo json_encode(['total_stock' => $stock['total']]);
?>
