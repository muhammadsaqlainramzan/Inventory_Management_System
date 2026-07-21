<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

// Handle Edit Purchase
if(isset($_POST['edit_purchase'])) {
    $batch_id = $_POST['batch_id'];
    $invoice_rate = $_POST['invoice_rate'];
    $retail_rate = $_POST['retail_rate'];
    $quantity = $_POST['quantity'];
    $supplier_name = $_POST['supplier_name'];
    $invoice_no = $_POST['invoice_no'];
    
    // Get old quantity and price data to keep FIFO history safe.
    $stmt = $pdo->prepare("SELECT quantity, remaining_quantity, invoice_rate, retail_rate FROM stock_batches WHERE id = ?");
    $stmt->execute([$batch_id]);
    $old = $stmt->fetch();

    $stmt = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) as sold_history FROM sale_items WHERE batch_id = ?");
    $stmt->execute([$batch_id]);
    $sold_history_qty = (int)$stmt->fetch()['sold_history'];

    $sold_qty = $old['quantity'] - $old['remaining_quantity'];
    $quantity_diff = $quantity - $old['quantity'];
    $new_remaining = $old['remaining_quantity'] + $quantity_diff;
    $price_changed = abs((float)$invoice_rate - (float)$old['invoice_rate']) > 0.009
        || abs((float)$retail_rate - (float)($old['retail_rate'] ?? 0)) > 0.009;

    if($sold_history_qty > 0 && $price_changed) {
        $error = "Cannot change purchase or retail price after items from this batch have been sold. FIFO profit history must stay unchanged.";
    } elseif($quantity < $sold_history_qty) {
        $error = "Cannot reduce quantity below items already recorded in sales history! Sold: " . $sold_history_qty;
    } elseif($new_remaining < 0) {
        $error = "Cannot reduce quantity below sold items! Sold: " . $sold_qty;
    } else {
        $stmt = $pdo->prepare("UPDATE stock_batches 
                               SET invoice_rate = ?, retail_rate = ?, quantity = ?, remaining_quantity = ?, supplier_name = ?, invoice_no = ?
                               WHERE id = ?");
        if($stmt->execute([$invoice_rate, $retail_rate, $quantity, $new_remaining, $supplier_name, $invoice_no, $batch_id])) {
            $success = "Purchase updated successfully!";
        } else {
            $error = "Error updating purchase!";
        }
    }
}

// Handle Delete Purchase
if(isset($_GET['delete'])) {
    $error = "Purchase records are kept permanently for FIFO inventory history and cannot be deleted.";
}

// Get filter parameters
$filter_date = isset($_GET['date']) ? $_GET['date'] : '';
$filter_product = isset($_GET['product']) ? $_GET['product'] : '';
$filter_supplier = isset($_GET['supplier']) ? $_GET['supplier'] : '';

// Build query with filters
$query = "
    SELECT sb.*, p.product_name,
           COALESCE((SELECT SUM(si.quantity) FROM sale_items si WHERE si.batch_id = sb.id), 0) as sold_history_qty,
           COALESCE(b.brand_name, '') as brand_name,
           COALESCE(pm.model_name, '') as model_name
    FROM stock_batches sb 
    JOIN products p ON sb.product_id = p.id 
    LEFT JOIN product_models pm ON sb.model_id = pm.id
    LEFT JOIN brands b ON pm.brand_id = b.id
    WHERE 1=1
";

$params = [];

if(!empty($filter_date)) {
    $query .= " AND DATE(sb.purchase_date) = ?";
    $params[] = $filter_date;
}

if(!empty($filter_product)) {
    $query .= " AND sb.product_id = ?";
    $params[] = $filter_product;
}

if(!empty($filter_supplier)) {
    $query .= " AND sb.supplier_name LIKE ?";
    $params[] = "%$filter_supplier%";
}

$query .= " ORDER BY sb.purchase_date DESC, sb.created_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$purchases = $stmt->fetchAll();

// Get products for filter dropdown
$products = $pdo->query("SELECT id, product_name FROM products ORDER BY product_name")->fetchAll();

// Get products with models for edit modal
$products_with_models = $pdo->query("
    SELECT p.id, p.product_name, 
           COALESCE(b.brand_name, '') as brand_name,
           COALESCE(pm.id, 0) as model_id,
           COALESCE(pm.model_name, '') as model_name
    FROM products p
    LEFT JOIN product_models pm ON p.id = pm.product_id
    LEFT JOIN brands b ON pm.brand_id = b.id
    ORDER BY p.product_name, b.brand_name, pm.model_name
")->fetchAll();

// Get unique suppliers for filter
$suppliers = $pdo->query("SELECT DISTINCT supplier_name FROM stock_batches WHERE supplier_name IS NOT NULL AND supplier_name != '' ORDER BY supplier_name")->fetchAll();

// Calculate totals
$total_quantity = 0;
$total_purchase_value = 0;
$total_remaining_value = 0;
$total_sold_value = 0;
$total_remaining_quantity = 0;
$total_sold_quantity = 0;

foreach($purchases as $purchase) {
    $total_quantity += $purchase['quantity'];
    $total_remaining_quantity += $purchase['remaining_quantity'];
    $sold_qty = $purchase['quantity'] - $purchase['remaining_quantity'];
    $total_sold_quantity += $sold_qty;
    $total_purchase_value += $purchase['invoice_rate'] * $purchase['quantity'];
    $total_remaining_value += $purchase['invoice_rate'] * $purchase['remaining_quantity'];
    $total_sold_value += $purchase['invoice_rate'] * $sold_qty;
}

$edit_purchase = null;
if(isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM stock_batches WHERE id = ?");
    $stmt->execute([$_GET['edit']]);
    $edit_purchase = $stmt->fetch();
}
?>

<style>
.summary-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 20px;
}
.filter-box {
    background: #f8f9fa;
    padding: 15px;
    border-radius: 10px;
    margin-bottom: 20px;
}
.table th {
    background-color: #b62c0e;
    color: white;
}
.badge-sold {
    background-color: #28a745;
}
.badge-remaining {
    background-color: #17a2b8;
}
.edit-btn {
    background-color: #ffc107;
    color: #333;
}
.edit-btn:hover {
    background-color: #e0a800;
}
.delete-btn {
    background-color: #dc3545;
    color: white;
}
.delete-btn:hover {
    background-color: #c82333;
}
.modal-header-edit {
    background: linear-gradient(135deg, #b62c0e 0%, #1a1a2e 100%);
    color: white;
}
</style>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-history"></i> Purchase History</h2>
        <div>
            <button onclick="window.print()" class="btn btn-secondary">
                <i class="fas fa-print"></i> Print
            </button>
            <a href="purchase.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> New Purchase
            </a>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="summary-card" style="background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);">
                <small>Total Quantity Purchased</small>
                <h3><?php echo number_format($total_quantity); ?> Units</h3>
            </div>
        </div>
        <div class="col-md-3">
            <div class="summary-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
                <small>Total Purchase Value</small>
                <h3>₨ <?php echo number_format($total_purchase_value, 2); ?></h3>
            </div>
        </div>
        <div class="col-md-3">
            <div class="summary-card" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);">
                <small>Sold Quantity / Value</small>
                <h3><?php echo number_format($total_sold_quantity); ?> Units</h3>
                <small>₨ <?php echo number_format($total_sold_value, 2); ?></small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="summary-card" style="background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);">
                <small>Remaining Stock Value</small>
                <h3>₨ <?php echo number_format($total_remaining_value, 2); ?></h3>
                <small><?php echo number_format($total_remaining_quantity); ?> Units left</small>
            </div>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="filter-box">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <label>Filter by Date</label>
                <input type="date" name="date" class="form-control" value="<?php echo $filter_date; ?>">
            </div>
            <div class="col-md-3">
                <label>Filter by Product</label>
                <select name="product" class="form-control">
                    <option value="">All Products</option>
                    <?php foreach($products as $product): ?>
                        <option value="<?php echo $product['id']; ?>" <?php echo $filter_product == $product['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($product['product_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label>Filter by Supplier</label>
                <select name="supplier" class="form-control">
                    <option value="">All Suppliers</option>
                    <?php foreach($suppliers as $supplier): ?>
                        <option value="<?php echo htmlspecialchars($supplier['supplier_name']); ?>" <?php echo $filter_supplier == $supplier['supplier_name'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($supplier['supplier_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fas fa-filter"></i> Apply Filters
                </button>
                <a href="purchase_history.php" class="btn btn-secondary w-100 ms-2">
                    <i class="fas fa-undo"></i> Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Edit Success/Error Messages -->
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

    <!-- Purchase Records Table -->
    <div class="card">
        <div class="card-header bg-white">
            <h5>Purchase Records (<?php echo count($purchases); ?> entries)</h5>
        </div>
        <div class="card-body">
            <?php if(count($purchases) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Date</th>
                                <th>Invoice #</th>
                                <th>Product</th>
                                <th>Brand/Model</th>
                                <th>Purchase Price</th>
                                <th>Retail Price</th>
                                <th>Qty</th>
                                <th>Sold</th>
                                <th>Remaining</th>
                                <th>Total Value</th>
                                <th>Supplier</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $counter = 1;
                            foreach($purchases as $purchase):
                                $sold_qty = $purchase['quantity'] - $purchase['remaining_quantity'];
                                $sold_history_qty = (int)($purchase['sold_history_qty'] ?? 0);
                                $sold_percentage = $purchase['quantity'] > 0 ? ($sold_qty / $purchase['quantity']) * 100 : 0;
                                $total_value = $purchase['invoice_rate'] * $purchase['quantity'];
                                $display_model = '';
                                if($purchase['brand_name']) {
                                    $display_model = $purchase['brand_name'];
                                    if($purchase['model_name']) {
                                        $display_model .= ' - ' . $purchase['model_name'];
                                    }
                                }
                            ?>
                            <tr>
                                <td><?php echo $counter++; ?></td>
                                <td><?php echo date('d-m-Y', strtotime($purchase['purchase_date'])); ?></td>
                                <td><strong><?php echo $purchase['invoice_no']; ?></strong></td>
                                <td><?php echo htmlspecialchars($purchase['product_name']); ?></td>
                                <td><?php echo htmlspecialchars($display_model) ?: '-'; ?></td>
                                <td class="text-end">₨ <?php echo number_format($purchase['invoice_rate'], 2); ?></td>
                                <td class="text-end">
                                    <?php if($purchase['retail_rate']): ?>
                                        ₨ <?php echo number_format($purchase['retail_rate'], 2); ?>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?php echo $purchase['quantity']; ?></td>
                                <td class="text-center text-success">
                                    <?php echo $sold_qty; ?>
                                    <br><small>(<?php echo number_format($sold_percentage, 1); ?>%)</small>
                                </td>
                                <td class="text-center">
                                    <?php if($purchase['remaining_quantity'] > 0): ?>
                                        <span class="badge bg-info"><?php echo $purchase['remaining_quantity']; ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">₨ <?php echo number_format($total_value, 2); ?></td>
                                <td><?php echo htmlspecialchars($purchase['supplier_name'] ?? '-'); ?></td>
                                <td>
                                    <button type="button" class="btn btn-sm edit-btn" data-bs-toggle="modal" data-bs-target="#editModal<?php echo $purchase['id']; ?>">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <span class="badge bg-secondary">Permanent</span>
                                </td>
                            </tr>
                            
                            <!-- Edit Modal for each purchase -->
                            <div class="modal fade" id="editModal<?php echo $purchase['id']; ?>" tabindex="-1">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <div class="modal-header modal-header-edit">
                                            <h5 class="modal-title">
                                                <i class="fas fa-edit"></i> Edit Purchase: <?php echo $purchase['invoice_no']; ?>
                                            </h5>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                        </div>
                                        <form method="POST">
                                            <div class="modal-body">
                                                <input type="hidden" name="batch_id" value="<?php echo $purchase['id']; ?>">
                                                
                                                <div class="mb-3">
                                                    <label>Invoice Number</label>
                                                    <input type="text" name="invoice_no" class="form-control" value="<?php echo htmlspecialchars($purchase['invoice_no']); ?>" required>
                                                </div>
                                                
                                                <div class="mb-3">
                                                    <label>Product</label>
                                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($purchase['product_name']); ?>" disabled>
                                                    <small class="text-muted">Product cannot be changed</small>
                                                </div>
                                                
                                                <div class="row">
                                                    <div class="col-md-6 mb-3">
                                                        <label>Purchase Price (₨)</label>
                                                        <input type="number" step="0.01" name="invoice_rate" class="form-control" value="<?php echo $purchase['invoice_rate']; ?>" <?php echo $sold_history_qty > 0 ? 'readonly' : ''; ?> required>
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label>Retail Price (₨)</label>
                                                        <input type="number" step="0.01" name="retail_rate" class="form-control" value="<?php echo $purchase['retail_rate']; ?>" <?php echo $sold_history_qty > 0 ? 'readonly' : ''; ?>>
                                                    </div>
                                                </div>
                                                
                                                <div class="mb-3">
                                                    <label>Quantity</label>
                                                    <input type="number" name="quantity" class="form-control" value="<?php echo $purchase['quantity']; ?>" required>
                                                    <small class="text-warning">
                                                        Sold: <?php echo $sold_qty; ?> units. 
                                                        Cannot reduce below sold quantity!
                                                    </small>
                                                </div>
                                                
                                                <div class="mb-3">
                                                    <label>Supplier Name</label>
                                                    <input type="text" name="supplier_name" class="form-control" value="<?php echo htmlspecialchars($purchase['supplier_name'] ?? ''); ?>">
                                                </div>
                                                
                                                <div class="alert alert-info">
                                                    <small>
                                                        <i class="fas fa-info-circle"></i> 
                                                        Purchase Date: <?php echo date('d-m-Y', strtotime($purchase['purchase_date'])); ?>
                                                    </small>
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                <button type="submit" name="edit_purchase" class="btn btn-primary">Save Changes</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="bg-light">
                            <tr>
                                <th colspan="7" class="text-end">TOTALS:</th>
                                <th class="text-center"><?php echo number_format($total_quantity); ?></th>
                                <th class="text-center"><?php echo number_format($total_sold_quantity); ?></th>
                                <th class="text-center"><?php echo number_format($total_remaining_quantity); ?></th>
                                <th class="text-end">₨ <?php echo number_format($total_purchase_value, 2); ?></th>
                                <th colspan="2"></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                
                <!-- Additional Statistics -->
                <div class="row mt-4">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header bg-white">
                                <h6>Purchase Statistics</h6>
                            </div>
                            <div class="card-body">
                                <table class="table table-sm">
                                    <tr>
                                        <td>Total Invoices:</th>
                                        <td class="text-end"><strong><?php echo count($purchases); ?></strong></td>
                                    </tr>
                                    <tr>
                                        <td>Average Purchase Price:</th>
                                        <td class="text-end">
                                            ₨ <?php 
                                            $avg_price = $total_quantity > 0 ? $total_purchase_value / $total_quantity : 0;
                                            echo number_format($avg_price, 2);
                                            ?>
                                        </th>
                                    </tr>
                                    <tr>
                                        <td>Stock Turnover Rate:</th>
                                        <td class="text-end">
                                            <?php 
                                            $turnover = $total_quantity > 0 ? ($total_sold_quantity / $total_quantity) * 100 : 0;
                                            echo number_format($turnover, 1); ?>%
                                        </th>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header bg-white">
                                <h6>Supplier Summary</h6>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-sm">
                                        <thead>
                                            <tr>
                                                <th>Supplier</th>
                                                <th class="text-end">Purchases</th>
                                                <th class="text-end">Total Value</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $supplier_summary = [];
                                            foreach($purchases as $purchase) {
                                                $supplier = $purchase['supplier_name'] ?? 'Unknown';
                                                if(!isset($supplier_summary[$supplier])) {
                                                    $supplier_summary[$supplier] = ['count' => 0, 'value' => 0];
                                                }
                                                $supplier_summary[$supplier]['count']++;
                                                $supplier_summary[$supplier]['value'] += $purchase['invoice_rate'] * $purchase['quantity'];
                                            }
                                            foreach($supplier_summary as $supplier => $data):
                                            ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($supplier); ?></th>
                                                <td class="text-end"><?php echo $data['count']; ?> invoices</th>
                                                <td class="text-end">₨ <?php echo number_format($data['value'], 2); ?></th>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
            <?php else: ?>
                <div class="alert alert-info text-center">
                    <i class="fas fa-info-circle fa-2x"></i>
                    <h5 class="mt-2">No purchase records found!</h5>
                    <a href="purchase.php" class="btn btn-primary">Add New Purchase</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style media="print">
    .sidebar, .top-bar, .filter-box, .btn, .summary-card, .edit-btn, .delete-btn {
        display: none !important;
    }
    .col-md-2, .col-md-10 {
        width: 100% !important;
    }
    .main-content {
        padding: 0 !important;
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
