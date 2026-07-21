<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

// Fetch products
$products = $pdo->query("SELECT id, product_name, brand, model FROM products ORDER BY product_name")->fetchAll();
$selected_product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : (int)($_GET['product_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $product_id = (int)$_POST['product_id'];
    $invoice_rate = $_POST['invoice_rate'];
    $retail_rate = $_POST['retail_rate'];
    $quantity = $_POST['quantity'];
    $purchase_date = $_POST['purchase_date'];
    $invoice_no = $_POST['invoice_no'];
    $supplier_name = $_POST['supplier_name'];
    
    $sql = "INSERT INTO stock_batches (product_id, invoice_rate, retail_rate, quantity, remaining_quantity, purchase_date, invoice_no, supplier_name) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $pdo->prepare($sql);
    
    if ($stmt->execute([$product_id, $invoice_rate, $retail_rate, $quantity, $quantity, $purchase_date, $invoice_no, $supplier_name])) {
        $success = "Stock added successfully!";
    } else {
        $error = "Error adding stock!";
    }
}
?>

<div class="container-fluid">
    <h2><i class="fas fa-shopping-cart"></i> New Purchase Entry</h2>
    
    <div class="card">
        <div class="card-body">
            <?php if(isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            <?php if(isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label>Select Product</label>
                        <select name="product_id" id="product_id" class="form-control" required>
                            <option value="">-- Select Product --</option>
                            <?php foreach($products as $product): ?>
                                <option value="<?php echo $product['id']; ?>" <?php echo $selected_product_id == $product['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($product['product_name']); ?>
                                    <?php if($product['brand']): ?> - <?php echo htmlspecialchars($product['brand']); ?><?php endif; ?>
                                    <?php if($product['model']): ?> - <?php echo htmlspecialchars($product['model']); ?><?php endif; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <div id="current_stock_display" class="alert alert-info" style="display: none;">
                            <strong>Current Stock:</strong> <span id="current_stock">0</span> units
                        </div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label>Invoice Number</label>
                        <input type="text" name="invoice_no" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label>Purchase Date</label>
                        <input type="date" name="purchase_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label>Purchase Price (₨)</label>
                        <input type="number" step="0.01" name="invoice_rate" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label>Retail Price (₨)</label>
                        <input type="number" step="0.01" name="retail_rate" class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label>Quantity</label>
                        <input type="number" name="quantity" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label>Supplier Name</label>
                        <input type="text" name="supplier_name" class="form-control">
                    </div>
                    <div class="col-md-12">
                        <button type="submit" class="btn btn-primary">Add Stock</button>
                        <a href="stock.php" class="btn btn-info">View All Stock</a>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function loadCurrentStock(productId) {
    if(productId) {
        fetch('../actions/get_current_stock.php?product_id=' + productId)
            .then(response => response.json())
            .then(data => {
                document.getElementById('current_stock').innerText = data.total_stock;
                document.getElementById('current_stock_display').style.display = 'block';
            });
    } else {
        document.getElementById('current_stock_display').style.display = 'none';
    }
}

document.getElementById('product_id').addEventListener('change', function() {
    loadCurrentStock(this.value);
});

loadCurrentStock(document.getElementById('product_id').value);
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
