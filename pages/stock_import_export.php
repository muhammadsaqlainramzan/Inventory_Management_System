<?php
// Start output buffering to prevent header issues
ob_start();
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

// Handle Stock Export
if (isset($_GET['export_stock'])) {
    // Clean output buffer
    ob_end_clean();
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="stock_export_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // CSV Headers - matching your database columns
    fputcsv($output, [
        'Product Name', 'Brand', 'Model', 'Category', 
        'Purchase Price', 'Retail Price', 'Quantity', 
        'Invoice No', 'Supplier Name', 'Purchase Date'
    ]);
    
    $stmt = $pdo->query("
        SELECT p.product_name, p.brand, p.model, p.category,
               sb.invoice_rate as purchase_price, sb.retail_rate as retail_price,
               sb.remaining_quantity as quantity, sb.invoice_no, 
               sb.supplier_name, sb.purchase_date
        FROM stock_batches sb
        JOIN products p ON sb.product_id = p.id
        ORDER BY sb.purchase_date DESC
    ");
    
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, [
            $row['product_name'],
            $row['brand'] ?? '',
            $row['model'] ?? '',
            $row['category'] ?? '',
            $row['purchase_price'],
            $row['retail_price'],
            $row['quantity'],
            $row['invoice_no'] ?? '',
            $row['supplier_name'] ?? '',
            $row['purchase_date']
        ]);
    }
    
    fclose($output);
    exit;
}

// Handle Product Export
if (isset($_GET['export_products'])) {
    // Clean output buffer
    ob_end_clean();
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="products_export_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // CSV Headers
    fputcsv($output, ['Product Name', 'Brand', 'Model', 'Category', 'Description']);
    
    $stmt = $pdo->query("SELECT product_name, brand, model, category, description FROM products ORDER BY product_name");
    
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, [
            $row['product_name'],
            $row['brand'] ?? '',
            $row['model'] ?? '',
            $row['category'] ?? '',
            $row['description'] ?? ''
        ]);
    }
    
    fclose($output);
    exit;
}

// Handle Stock Import
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['stock_csv']) && $_FILES['stock_csv']['error'] == 0) {
    $file = $_FILES['stock_csv']['tmp_name'];
    $handle = fopen($file, 'r');
    
    // Skip header row
    fgetcsv($handle);
    
    $success_count = 0;
    $error_count = 0;
    $errors = [];
    
    while (($data = fgetcsv($handle, 1000, ',')) !== FALSE) {
        if (count($data) < 7) continue;
        
        $product_name = trim($data[0]);
        $brand = trim($data[1]);
        $model = trim($data[2]);
        $category = trim($data[3]);
        $purchase_price = floatval($data[4]);
        $retail_price = floatval($data[5]);
        $quantity = intval($data[6]);
        $invoice_no = trim($data[7] ?? '');
        $supplier_name = trim($data[8] ?? '');
        $purchase_date = !empty($data[9]) ? date('Y-m-d', strtotime($data[9])) : date('Y-m-d');
        
        if (empty($product_name) || $quantity <= 0 || $purchase_price <= 0) {
            $error_count++;
            $errors[] = "Invalid data: Product: $product_name, Qty: $quantity, Price: $purchase_price";
            continue;
        }
        
        try {
            // Check if product exists
            $stmt = $pdo->prepare("SELECT id FROM products WHERE product_name = ?");
            $stmt->execute([$product_name]);
            $product = $stmt->fetch();
            // Handle Product Import
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['product_csv']) && $_FILES['product_csv']['error'] == 0) {
    $file = $_FILES['product_csv']['tmp_name'];
    $handle = fopen($file, 'r');
    
    // Skip header row
    fgetcsv($handle);
    
    $success_count = 0;
    $duplicate_count = 0;
    $error_count = 0;
    
    while (($data = fgetcsv($handle, 1000, ',')) !== FALSE) {
        if (count($data) < 2) continue;
        
        $product_name = trim($data[0]);
        $brand = trim($data[1] ?? '');
        $model = trim($data[2] ?? '');
        $category = trim($data[3] ?? '');
        $description = trim($data[4] ?? '');
        
        if (empty($product_name)) {
            $error_count++;
            continue;
        }
        
        try {
            // Check if product already exists (by name AND brand AND model)
            $stmt = $pdo->prepare("SELECT id FROM products WHERE product_name = ? AND brand = ? AND model = ?");
            $stmt->execute([$product_name, $brand, $model]);
            $existing = $stmt->fetch();
            
            if (!$existing) {
                // Check if product exists with same name but different brand/model
                $stmt = $pdo->prepare("SELECT id FROM products WHERE product_name = ?");
                $stmt->execute([$product_name]);
                $name_exists = $stmt->fetch();
                
                if ($name_exists) {
                    // Product exists with same name, update it
                    $stmt = $pdo->prepare("UPDATE products SET brand = ?, model = ?, category = ?, description = ? WHERE id = ?");
                    $stmt->execute([$brand, $model, $category, $description, $name_exists['id']]);
                    $success_count++;
                } else {
                    // Create new product
                    $stmt = $pdo->prepare("INSERT INTO products (product_name, brand, model, category, description) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$product_name, $brand, $model, $category, $description]);
                    $success_count++;
                }
            } else {
                // Exact duplicate found - skip
                $duplicate_count++;
            }
        } catch (Exception $e) {
            $error_count++;
        }
    }
    
    fclose($handle);
    
    $message = "Successfully imported $success_count products!";
    if ($duplicate_count > 0) {
        $message .= " Skipped $duplicate_count duplicates.";
    }
    if ($error_count > 0) {
        $warning = "$error_count entries failed.";
    }
    $success = $message;
}
            if (!$product) {
                // Create new product
                $stmt = $pdo->prepare("INSERT INTO products (product_name, brand, model, category) VALUES (?, ?, ?, ?)");
                $stmt->execute([$product_name, $brand, $model, $category]);
                $product_id = $pdo->lastInsertId();
            } else {
                $product_id = $product['id'];
            }
            
            // FIFO: every imported stock row is a separate purchase batch.
            $stmt = $pdo->prepare("
                INSERT INTO stock_batches
                (product_id, invoice_rate, retail_rate, quantity, remaining_quantity,
                 purchase_date, invoice_no, supplier_name)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $product_id, $purchase_price, $retail_price,
                $quantity, $quantity, $purchase_date, $invoice_no, $supplier_name
            ]);
            
            $success_count++;
            
        } catch (Exception $e) {
            $error_count++;
            $errors[] = "Error for {$product_name}: " . $e->getMessage();
        }
    }
    
    fclose($handle);
    
    if ($success_count > 0) {
        $success = "Successfully imported $success_count stock entries!";
        if ($error_count > 0) {
            $warning = "$error_count entries failed.";
        }
    } else {
        $error = "Import failed. No valid entries found.";
    }
}

// Handle Product Import
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['product_csv']) && $_FILES['product_csv']['error'] == 0) {
    $file = $_FILES['product_csv']['tmp_name'];
    $handle = fopen($file, 'r');
    
    // Skip header row
    fgetcsv($handle);
    
    $success_count = 0;
    $error_count = 0;
    
    while (($data = fgetcsv($handle, 1000, ',')) !== FALSE) {
        if (count($data) < 2) continue;
        
        $product_name = trim($data[0]);
        $brand = trim($data[1] ?? '');
        $model = trim($data[2] ?? '');
        $category = trim($data[3] ?? '');
        $description = trim($data[4] ?? '');
        
        if (empty($product_name)) {
            $error_count++;
            continue;
        }
        
        try {
            // Check if product exists
            $stmt = $pdo->prepare("SELECT id FROM products WHERE product_name = ?");
            $stmt->execute([$product_name]);
            $existing = $stmt->fetch();
            
            if (!$existing) {
                $stmt = $pdo->prepare("INSERT INTO products (product_name, brand, model, category, description) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$product_name, $brand, $model, $category, $description]);
                $success_count++;
            } else {
                // Update existing product
                $stmt = $pdo->prepare("UPDATE products SET brand = ?, model = ?, category = ?, description = ? WHERE id = ?");
                $stmt->execute([$brand, $model, $category, $description, $existing['id']]);
                $success_count++;
            }
        } catch (Exception $e) {
            $error_count++;
        }
    }
    
    fclose($handle);
    
    if ($success_count > 0) {
        $success = "Successfully imported $success_count products!";
    } else {
        $error = "Import failed. No valid entries found.";
    }
}

// Get stock summary
$total_batches = $pdo->query("SELECT COUNT(*) as count FROM stock_batches")->fetch()['count'] ?? 0;
$total_products = $pdo->query("SELECT COUNT(*) as count FROM products")->fetch()['count'] ?? 0;
$total_stock_value = $pdo->query("SELECT SUM(remaining_quantity * invoice_rate) as value FROM stock_batches")->fetch()['value'] ?? 0;
?>

<style>
.import-export-container {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 24px;
    margin-bottom: 30px;
}
.card-import {
    background: white;
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.08);
    border: 1px solid #edf2f7;
}
.card-header-custom {
    margin-bottom: 20px;
    padding-bottom: 15px;
    border-bottom: 2px solid #b62c0e;
}
.card-header-custom h4 {
    margin: 0;
    font-size: 18px;
    color: #1a1a2e;
}
.instruction-box {
    background: #f8fafc;
    border-radius: 12px;
    padding: 16px;
    margin-top: 20px;
    border-left: 4px solid #b62c0e;
}
.sample-btn {
    background: #f1f5f9;
    border: 1px solid #e2e8f0;
    padding: 8px 16px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 13px;
    transition: all 0.2s;
    display: inline-block;
    text-decoration: none;
    color: #333;
    margin-right: 10px;
    margin-bottom: 10px;
}
.sample-btn:hover {
    background: #e2e8f0;
}
.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
    margin-bottom: 24px;
}
.stat-box {
    background: linear-gradient(135deg, #b62c0e 0%, #1a1a2e 100%);
    color: white;
    padding: 16px;
    border-radius: 12px;
    text-align: center;
}
.stat-box h3 {
    font-size: 28px;
    margin: 0;
}
.stat-box p {
    margin: 5px 0 0;
    opacity: 0.8;
    font-size: 12px;
}
</style>

<div class="container-fluid">
    <h2><i class="fas fa-exchange-alt"></i> Stock Import / Export</h2>
    <p>Bulk import or export stock data using CSV files</p>

    <!-- Stats -->
    <div class="stats-grid">
        <div class="stat-box">
            <h3><?php echo $total_batches; ?></h3>
            <p>Total Stock Batches</p>
        </div>
        <div class="stat-box">
            <h3><?php echo $total_products; ?></h3>
            <p>Total Products</p>
        </div>
        <div class="stat-box">
            <h3>₨ <?php echo number_format($total_stock_value, 2); ?></h3>
            <p>Total Stock Value</p>
        </div>
    </div>

    <?php if(isset($success)): ?>
        <div class="alert alert-success"><?php echo $success; ?></div>
    <?php endif; ?>
    <?php if(isset($error)): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>
    <?php if(isset($warning)): ?>
        <div class="alert alert-warning"><?php echo $warning; ?></div>
    <?php endif; ?>

    <div class="import-export-container">
        <!-- Stock Import Section -->
        <div class="card-import">
            <div class="card-header-custom">
                <h4><i class="fas fa-upload"></i> Import Stock (CSV)</h4>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="mb-3">
                    <label>Select Stock CSV File</label>
                    <input type="file" name="stock_csv" class="form-control" accept=".csv" required>
                    <small class="text-muted">Upload CSV file with stock data</small>
                </div>
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fas fa-upload"></i> Import Stock
                </button>
            </form>
            
            <div class="instruction-box">
                <strong><i class="fas fa-download"></i> Export & Sample Files:</strong>
                <div class="mt-2">
                    <a href="?export_stock=1" class="sample-btn">
                        <i class="fas fa-file-excel"></i> Export Current Stock
                    </a>
                    <button onclick="downloadStockSample()" class="sample-btn">
                        <i class="fas fa-download"></i> Download Sample Stock CSV
                    </button>
                </div>
            </div>
        </div>

        <!-- Product Import Section -->
        <div class="card-import">
            <div class="card-header-custom">
                <h4><i class="fas fa-upload"></i> Import Products (CSV)</h4>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="mb-3">
                    <label>Select Product CSV File</label>
                    <input type="file" name="product_csv" class="form-control" accept=".csv" required>
                    <small class="text-muted">Upload CSV file with product data</small>
                </div>
                <button type="submit" class="btn btn-success w-100">
                    <i class="fas fa-upload"></i> Import Products
                </button>
            </form>
            
            <div class="instruction-box">
                <strong><i class="fas fa-download"></i> Export & Sample Files:</strong>
                <div class="mt-2">
                    <a href="?export_products=1" class="sample-btn">
                        <i class="fas fa-file-excel"></i> Export Current Products
                    </a>
                    <button onclick="downloadProductSample()" class="sample-btn">
                        <i class="fas fa-download"></i> Download Sample Product CSV
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Instructions Section -->
    <div class="card mt-3">
        <div class="card-header bg-white">
            <h5><i class="fas fa-info-circle"></i> Instructions for CSV Import</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <h6>📦 Stock CSV Format:</h6>
                    <pre class="bg-light p-2 rounded" style="font-size: 12px;">
Product Name, Brand, Model, Category, Purchase Price, Retail Price, Quantity, Invoice No, Supplier, Purchase Date
Samsung LED TV, Samsung, UA43TU7000, LED TV, 45000, 55000, 10, INV-001, ABC Traders, 2024-01-15
Haier Refrigerator, Haier, HRF-578TSG, Refrigerator, 180000, 192000, 5, INV-002, Haier Store, 2024-01-20
                    </pre>
                    <ul class="small">
                        <li><strong>Product Name</strong> - Required. Will create new product if not exists</li>
                        <li><strong>Purchase Price & Retail Price</strong> - Required for stock</li>
                        <li><strong>Quantity</strong> - Number of units to add</li>
                        <li><strong>Invoice No</strong> - If same invoice exists, quantity will be added</li>
                        <li><strong>Purchase Date</strong> - Format: YYYY-MM-DD</li>
                    </ul>
                </div>
                <div class="col-md-6">
                    <h6>🏷️ Product CSV Format:</h6>
                    <pre class="bg-light p-2 rounded" style="font-size: 12px;">
Product Name, Brand, Model, Category, Description
Samsung LED TV, Samsung, UA43TU7000, LED TV, 4K Smart TV with HDR
Haier Refrigerator, Haier, HRF-578TSG, Refrigerator, Double Door Frost Free
                    </pre>
                    <ul class="small">
                        <li><strong>Product Name</strong> - Required</li>
                        <li><strong>Brand & Model</strong> - Optional but recommended</li>
                        <li><strong>Category</strong> - For grouping products</li>
                        <li><strong>Description</strong> - Optional product details</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function downloadStockSample() {
    const sampleData = [
        ['Product Name', 'Brand', 'Model', 'Category', 'Purchase Price', 'Retail Price', 'Quantity', 'Invoice No', 'Supplier', 'Purchase Date'],
        ['Samsung LED TV', 'Samsung', 'UA43TU7000', 'LED TV', '45000', '55000', '10', 'INV-001', 'ABC Traders', '2024-01-15'],
        ['Haier Refrigerator', 'Haier', 'HRF-578TSG', 'Refrigerator', '180000', '192000', '5', 'INV-002', 'Haier Store', '2024-01-20'],
        ['LG AC', 'LG', 'GWH12K', 'AC', '130000', '140000', '8', 'INV-003', 'LG Distributor', '2024-01-25'],
        ['Dawlance Washing Machine', 'Dawlance', 'DW-918', 'Washing Machine', '85000', '95000', '12', 'INV-004', 'Dawlance Store', '2024-02-01']
    ];
    
    let csvContent = sampleData.map(row => row.join(',')).join('\n');
    let blob = new Blob([csvContent], { type: 'text/csv' });
    let link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = 'stock_sample_import.csv';
    link.click();
}

function downloadProductSample() {
    const sampleData = [
        ['Product Name', 'Brand', 'Model', 'Category', 'Description'],
        ['Samsung LED TV', 'Samsung', 'UA43TU7000', 'LED TV', '43 inch 4K Smart LED TV with HDR10+'],
        ['Haier Refrigerator', 'Haier', 'HRF-578TSG', 'Refrigerator', 'Double Door Frost Free Refrigerator 18 cu ft'],
        ['LG AC', 'LG', 'GWH12K', 'AC', '1.5 Ton Inverter AC with Wi-Fi Control'],
        ['Dawlance Washing Machine', 'Dawlance', 'DW-918', 'Washing Machine', 'Fully Automatic Front Load Washing Machine']
    ];
    
    let csvContent = sampleData.map(row => row.join(',')).join('\n');
    let blob = new Blob([csvContent], { type: 'text/csv' });
    let link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = 'products_sample_import.csv';
    link.click();
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
