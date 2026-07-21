<?php
require_once dirname(__DIR__) . '/includes/config.php';

header('Content-Type: application/json');

$sale_id = $_GET['sale_id'] ?? 0;

if($sale_id == 0) {
    echo json_encode([]);
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT si.*, p.product_name,
               (SELECT COALESCE(SUM(sri.quantity), 0)
                FROM sales_return_items sri
                WHERE sri.sale_item_id = si.id) as already_returned
        FROM sale_items si
        JOIN products p ON si.product_id = p.id
        WHERE si.sale_id = ?
    ");
    $stmt->execute([$sale_id]);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format the data
    $result = [];
    foreach($items as $item) {
        $returnable_quantity = max(0, (int)$item['quantity'] - (int)$item['already_returned']);

        if ($returnable_quantity <= 0) {
            continue;
        }

        $net_selling_price = (float)$item['selling_price'] - ((float)$item['selling_price'] * (float)$item['discount_percent'] / 100);

        $result[] = [
            'id' => $item['id'],
            'product_id' => $item['product_id'],
            'product_name' => $item['product_name'],
            'quantity' => $returnable_quantity,
            'sold_quantity' => $item['quantity'],
            'already_returned' => $item['already_returned'],
            'selling_price' => $net_selling_price,
            'gross_selling_price' => $item['selling_price'],
            'purchase_price' => $item['purchase_price'],
            'discount_percent' => $item['discount_percent'],
            'total_price' => $item['total_price'],
            'profit' => $item['profit']
        ];
    }
    
    echo json_encode($result);
    
} catch(Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>
