<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

// Get all unique invoices
$invoices = $pdo->query("
    SELECT DISTINCT invoice_no, supplier_name, purchase_date 
    FROM stock_batches 
    WHERE invoice_no IS NOT NULL AND invoice_no != ''
    ORDER BY purchase_date DESC
")->fetchAll();

$selected_invoice = isset($_GET['invoice']) ? $_GET['invoice'] : '';
$products = [];

if ($selected_invoice) {
    $stmt = $pdo->prepare("
        SELECT 
            sb.id as batch_id,
            sb.product_id,
            sb.invoice_no,
            sb.invoice_rate as purchase_price,
            sb.retail_rate as selling_price,
            sb.quantity as total_quantity,
            sb.remaining_quantity as current_stock,
            p.product_name,
            p.brand,
            p.model
        FROM stock_batches sb
        JOIN products p ON sb.product_id = p.id
        WHERE sb.invoice_no = ?
    ");
    $stmt->execute([$selected_invoice]);
    $products = $stmt->fetchAll();
}

// Handle Add to Stock
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_to_stock'])) {
    $batch_id = (int)$_POST['batch_id'];
    $additional_qty = (int)$_POST['additional_qty'];
    $new_purchase_price = (float)$_POST['new_purchase_price'];
    $new_retail_price = (float)$_POST['new_retail_price'];
    
    if ($additional_qty <= 0) {
        $error = "Please enter a valid quantity greater than 0";
    } else {
        try {
            $pdo->beginTransaction();
            
            // FIFO requires a new purchase batch for every added stock entry.
            $stmt = $pdo->prepare("
                SELECT product_id, purchase_date, invoice_no, supplier_name
                FROM stock_batches
                WHERE id = ?
            ");
            $stmt->execute([$batch_id]);
            $source_batch = $stmt->fetch();

            if (!$source_batch) {
                throw new Exception('Selected stock batch was not found.');
            }

            $stmt = $pdo->prepare("
                INSERT INTO stock_batches
                    (product_id, invoice_rate, retail_rate, quantity, remaining_quantity, purchase_date, invoice_no, supplier_name)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $source_batch['product_id'],
                $new_purchase_price,
                $new_retail_price,
                $additional_qty,
                $additional_qty,
                $source_batch['purchase_date'],
                $source_batch['invoice_no'],
                $source_batch['supplier_name']
            ]);
            
            $pdo->commit();
            $success = "✅ Stock updated successfully! Added $additional_qty units.";
            
            $success = "Stock added successfully! Created a new FIFO batch with $additional_qty units.";

            // Refresh products list
            $stmt = $pdo->prepare("
                SELECT 
                    sb.id as batch_id,
                    sb.product_id,
                    sb.invoice_no,
                    sb.invoice_rate as purchase_price,
                    sb.retail_rate as selling_price,
                    sb.quantity as total_quantity,
                    sb.remaining_quantity as current_stock,
                    p.product_name,
                    p.brand,
                    p.model
                FROM stock_batches sb
                JOIN products p ON sb.product_id = p.id
                WHERE sb.invoice_no = ?
            ");
            $stmt->execute([$selected_invoice]);
            $products = $stmt->fetchAll();
            
        } catch(Exception $e) {
            $pdo->rollBack();
            $error = "Error: " . $e->getMessage();
        }
    }
}
?>

<style>
.stock-table-container {
    background: white;
    border-radius: 12px;
    overflow: hidden;
    border: 1px solid #edf2f7;
    margin-top: 20px;
}
.stock-table {
    width: 100%;
    border-collapse: collapse;
}
.stock-table th {
    background: #f8fafc;
    padding: 14px 12px;
    text-align: left;
    font-weight: 600;
    font-size: 13px;
    color: #475569;
    border-bottom: 1px solid #e2e8f0;
}
.stock-table td {
    padding: 12px;
    font-size: 14px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}
.qty-input {
    width: 100px;
    padding: 8px;
    border: 1px solid #ddd;
    border-radius: 6px;
    text-align: center;
}
.price-input {
    width: 120px;
    padding: 8px;
    border: 1px solid #ddd;
    border-radius: 6px;
}
.btn-add-stock {
    background: #28a745;
    color: white;
    border: none;
    padding: 8px 20px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: 500;
}
.btn-add-stock:hover {
    background: #218838;
}
.invoice-select {
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 8px;
    width: 100%;
    max-width: 400px;
}
.current-stock {
    font-weight: bold;
    color: #b62c0e;
}
</style>

<div class="container-fluid">
    <h2><i class="fas fa-plus-circle"></i> Add Stock by Invoice</h2>
    <p>Select an existing invoice to add more stock to its products</p>
    
    <?php if(isset($success)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?php echo $success; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <?php if(isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?php echo $error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    
    <!-- Invoice Selection -->
    <div class="card mb-4">
        <div class="card-header bg-white">
            <h5><i class="fas fa-file-invoice"></i> Step 1: Select Invoice Number</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <label>Invoice Number</label>
                    <select name="invoice" class="invoice-select" onchange="window.location.href='?invoice=' + this.value">
                        <option value="">-- Select Invoice --</option>
                        <?php foreach($invoices as $inv): ?>
                            <option value="<?php echo htmlspecialchars($inv['invoice_no']); ?>" <?php echo $selected_invoice == $inv['invoice_no'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($inv['invoice_no']); ?> - 
                                <?php echo htmlspecialchars($inv['supplier_name'] ?? 'Unknown Supplier'); ?> - 
                                <?php echo date('d-m-Y', strtotime($inv['purchase_date'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label>&nbsp;</label><br>
                    <a href="add_stock.php" class="btn btn-secondary">Clear Selection</a>
                    <a href="purchase.php" class="btn btn-primary">Create New Invoice</a>
                </div>
            </div>
        </div>
    </div>
    
    <?php if($selected_invoice && !empty($products)): ?>
        <!-- Products Table -->
        <div class="card">
            <div class="card-header bg-white">
                <h5><i class="fas fa-boxes"></i> Step 2: Add Stock to Products</h5>
                <p class="mb-0 text-muted">Invoice: <strong><?php echo htmlspecialchars($selected_invoice); ?></strong></p>
            </div>
            <div class="card-body">
                <div class="stock-table-container">
                    <table class="stock-table">
                        <thead>
                            <tr>
                                <th>S.No</th>
                                <th>Product Name</th>
                                <th>Model Name</th>
                                <th>Current Stock</th>
                                <th>Qty to Add</th>
                                <th>Purchase Price</th>
                                <th>Retail Price</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $s_no = 1;
                            foreach($products as $product): 
                            ?>
                            <tr>
                                <td><?php echo $s_no++; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($product['product_name']); ?></strong>
                                    <?php if($product['brand']): ?>
                                        <br><small class="text-muted">Brand: <?php echo htmlspecialchars($product['brand']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($product['model'] ?? '-'); ?></td>
                                <td class="current-stock"><?php echo $product['current_stock']; ?> units</td>
                                <td>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="batch_id" value="<?php echo $product['batch_id']; ?>">
                                        <input type="number" name="additional_qty" class="qty-input" value="0" min="0" step="1" required>
                                </td>
                                <td>
                                        <input type="number" name="new_purchase_price" class="price-input" value="<?php echo $product['purchase_price']; ?>" step="0.01" required>
                                </td>
                                <td>
                                        <input type="number" name="new_retail_price" class="price-input" value="<?php echo $product['selling_price']; ?>" step="0.01">
                                </td>
                                <td>
                                        <button type="submit" name="add_to_stock" class="btn-add-stock">
                                            <i class="fas fa-plus"></i> Add to Stock
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        
        <!-- Instructions -->
        <div class="alert alert-info mt-3">
            <strong><i class="fas fa-info-circle"></i> Instructions:</strong>
            <ul class="mb-0 mt-2">
                <li>Enter the quantity you want to add to current stock</li>
                <li>Update purchase price and retail price if needed</li>
                <li>Click "Add to Stock" to update the inventory</li>
                <li>Stock will be saved as a new FIFO batch so previous purchase prices remain unchanged</li>
            </ul>
        </div>
        
    <?php elseif($selected_invoice): ?>
        <div class="alert alert-warning">No products found for this invoice.</div>
    <?php endif; ?>
    
    <!-- Recent Stock Additions -->
    <div class="card mt-4">
        <div class="card-header bg-white">
            <h5><i class="fas fa-history"></i> Recent Stock Additions</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Invoice</th>
                            <th>Product</th>
                            <th>Quantity Added</th>
                            <th>New Price</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        // Get recent stock additions (via query log or create a history table)
                        // For now, show recent purchases
                        $recent = $pdo->query("
                            SELECT sb.*, p.product_name, p.brand
                            FROM stock_batches sb
                            JOIN products p ON sb.product_id = p.id
                            ORDER BY sb.created_at DESC
                            LIMIT 10
                        ")->fetchAll();
                        
                        foreach($recent as $item):
                        ?>
                        <tr>
                            <td><?php echo date('d-m-Y', strtotime($item['purchase_date'])); ?></td>
                            <td><?php echo htmlspecialchars($item['invoice_no'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($item['product_name']); ?> <?php if($item['brand']): ?>(<?php echo htmlspecialchars($item['brand']); ?>)<?php endif; ?></td>
                            <td><?php echo $item['quantity']; ?> units</td>
                            <td>₨ <?php echo number_format($item['invoice_rate'], 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
