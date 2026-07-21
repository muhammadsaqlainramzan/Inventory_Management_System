<?php
// Start output buffering to prevent header issues
ob_start();
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

$batch_id = isset($_GET['batch_id']) ? (int)$_GET['batch_id'] : 0;
$message = '';
$message_type = '';

// If no batch_id, redirect to stock page
if ($batch_id == 0) {
    header('Location: stock.php');
    exit();
}

// Get batch details
$stmt = $pdo->prepare("SELECT sb.*, p.product_name, p.brand, p.model 
                       FROM stock_batches sb
                       JOIN products p ON sb.product_id = p.id
                       WHERE sb.id = ?");
$stmt->execute([$batch_id]);
$batch = $stmt->fetch();

if (!$batch) {
    header('Location: stock.php');
    exit();
}

// Handle update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_stock'])) {
    $invoice_rate = $_POST['invoice_rate'];
    $retail_rate = $_POST['retail_rate'];
    $quantity = $_POST['quantity'];
    $supplier_name = $_POST['supplier_name'];
    
    // Calculate sold quantity
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) as sold FROM sale_items WHERE batch_id = ?");
    $stmt->execute([$batch_id]);
    $sold_history_qty = (int)$stmt->fetch()['sold'];
    $sold = $batch['quantity'] - $batch['remaining_quantity'];
    
    $new_remaining = $quantity - $sold;
    
    $price_changed = abs((float)$invoice_rate - (float)$batch['invoice_rate']) > 0.009
        || abs((float)$retail_rate - (float)($batch['retail_rate'] ?? 0)) > 0.009;

    if ($sold_history_qty > 0 && $price_changed) {
        $message_type = 'danger';
        $message = 'Cannot change purchase or retail price after items from this batch have been sold. FIFO profit history must stay unchanged.';
    } elseif ($quantity < $sold_history_qty) {
        $message_type = 'danger';
        $message = 'Cannot reduce quantity below items already recorded in sales history! Sold: ' . $sold_history_qty . ' units';
    } elseif ($new_remaining < 0) {
        $message_type = 'danger';
        $message = 'Cannot reduce quantity below sold items! Sold: ' . $sold . ' units';
    } else {
        $stmt = $pdo->prepare("
            UPDATE stock_batches 
            SET invoice_rate = ?, retail_rate = ?, quantity = ?, remaining_quantity = ?, supplier_name = ?
            WHERE id = ?
        ");
        if ($stmt->execute([$invoice_rate, $retail_rate, $quantity, $new_remaining, $supplier_name, $batch_id])) {
            $message_type = 'success';
            $message = 'Stock updated successfully!';
            // Refresh batch data
            $stmt = $pdo->prepare("SELECT sb.*, p.product_name, p.brand, p.model 
                                   FROM stock_batches sb
                                   JOIN products p ON sb.product_id = p.id
                                   WHERE sb.id = ?");
            $stmt->execute([$batch_id]);
            $batch = $stmt->fetch();
        } else {
            $message_type = 'danger';
            $message = 'Error updating stock!';
        }
    }
}

// Get sold items from this batch
$stmt = $pdo->prepare("
    SELECT si.*, s.invoice_no, s.customer_name, s.sale_date
    FROM sale_items si
    JOIN sales s ON si.sale_id = s.id
    WHERE si.batch_id = ?
    ORDER BY s.sale_date DESC
");
$stmt->execute([$batch_id]);
$sold_items = $stmt->fetchAll();
$total_sold = array_sum(array_column($sold_items, 'quantity'));
?>

<style>
.stock-info-card {
    background: #f8f9fa;
    border-radius: 12px;
    padding: 20px;
    margin-bottom: 20px;
}
.info-row {
    display: flex;
    justify-content: space-between;
    padding: 8px 0;
    border-bottom: 1px solid #e0e0e0;
}
.sold-item {
    background: #fff3cd;
    padding: 10px;
    margin-bottom: 8px;
    border-radius: 8px;
}
</style>

<div class="container-fluid">
    <h2><i class="fas fa-edit"></i> Edit Stock Batch</h2>
    
    <?php if($message): ?>
        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
            <?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <div class="row">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-white">
                    <h5>Batch Information</h5>
                </div>
                <div class="card-body">
                    <div class="stock-info-card">
                        <div class="info-row">
                            <strong>Product:</strong>
                            <span><?php echo htmlspecialchars($batch['product_name']); ?> 
                                  <?php if($batch['brand']): ?>[<?php echo htmlspecialchars($batch['brand']); ?>]<?php endif; ?>
                                  <?php if($batch['model']): ?>- <?php echo htmlspecialchars($batch['model']); ?><?php endif; ?>
                            </span>
                        </div>
                        <div class="info-row">
                            <strong>Invoice No:</strong>
                            <span><?php echo htmlspecialchars($batch['invoice_no'] ?? '-'); ?></span>
                        </div>
                        <div class="info-row">
                            <strong>Purchase Date:</strong>
                            <span><?php echo date('d-m-Y', strtotime($batch['purchase_date'])); ?></span>
                        </div>
                        <div class="info-row">
                            <strong>Sold Units:</strong>
                            <span class="text-warning"><?php echo $total_sold; ?> units</span>
                        </div>
                    </div>
                    
                    <form method="POST">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label>Purchase Price (₨)</label>
                                <input type="number" step="0.01" name="invoice_rate" class="form-control" value="<?php echo $batch['invoice_rate']; ?>" <?php echo $total_sold > 0 ? 'readonly' : ''; ?> required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>Retail Price (₨)</label>
                                <input type="number" step="0.01" name="retail_rate" class="form-control" value="<?php echo $batch['retail_rate']; ?>" <?php echo $total_sold > 0 ? 'readonly' : ''; ?>>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>Total Quantity</label>
                                <input type="number" name="quantity" class="form-control" value="<?php echo $batch['quantity']; ?>" required>
                                <small class="text-muted">Sold: <?php echo $total_sold; ?> units</small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>Supplier Name</label>
                                <input type="text" name="supplier_name" class="form-control" value="<?php echo htmlspecialchars($batch['supplier_name'] ?? ''); ?>">
                            </div>
                        </div>
                        <button type="submit" name="update_stock" class="btn btn-primary">Update Stock</button>
                        <a href="stock.php" class="btn btn-secondary">Back to Stock</a>
                    </form>
                </div>
            </div>
        </div>
        
        <div class="col-md-6">
            <div class="card">
                <div class="card-header bg-white">
                    <h5><i class="fas fa-history"></i> Sales from this Batch</h5>
                </div>
                <div class="card-body">
                    <?php if(count($sold_items) > 0): ?>
                        <?php foreach($sold_items as $item): ?>
                        <div class="sold-item">
                            <div class="row">
                                <div class="col-6">
                                    <strong>Invoice:</strong> <?php echo $item['invoice_no']; ?><br>
                                    <small>Customer: <?php echo htmlspecialchars($item['customer_name'] ?? 'Walk-in'); ?></small>
                                </div>
                                <div class="col-6 text-end">
                                    <strong>Qty:</strong> <?php echo $item['quantity']; ?><br>
                                    <strong>Sold at:</strong> ₨ <?php echo number_format($item['selling_price'], 2); ?>
                                </div>
                            </div>
                            <div class="small text-muted mt-1">
                                Date: <?php echo date('d-m-Y', strtotime($item['sale_date'])); ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="text-center text-muted py-4">
                            <i class="fas fa-info-circle"></i> No items sold from this batch yet
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php 
require_once dirname(__DIR__) . '/includes/footer.php';
// End output buffering and flush
ob_end_flush();
?>
