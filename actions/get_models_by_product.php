<?php
require_once dirname(__DIR__) . '/includes/config.php';

header('Content-Type: application/json');

$product_id = $_GET['product_id'] ?? 0;

if($product_id) {
    $stmt = $pdo->prepare("
        SELECT pm.id, pm.model_name, b.brand_name
        FROM product_models pm
        JOIN brands b ON pm.brand_id = b.id
        WHERE pm.product_id = ?
        ORDER BY b.brand_name, pm.model_name
    ");
    $stmt->execute([$product_id]);
    $models = $stmt->fetchAll();
    echo json_encode($models);
} else {
    echo json_encode([]);
}
?>