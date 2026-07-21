<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

// Handle Delete Product
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM stock_batches WHERE product_id = ?");
    $stmt->execute([$id]);
    $hasStock = $stmt->fetchColumn();
    
    if($hasStock > 0) {
        $error = "Cannot delete product with purchase or stock history!";
    } else {
        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
        if($stmt->execute([$id])) {
            $success = "Product deleted successfully!";
        }
    }
}

// Handle Edit Product
if(isset($_POST['edit_product'])) {
    $id = $_POST['product_id'];
    $product_name = $_POST['product_name'];
    $brand = $_POST['brand'];
    $model = $_POST['model'];
    $category = $_POST['category'];
    $description = $_POST['description'];
    
    $stmt = $pdo->prepare("UPDATE products SET product_name = ?, brand = ?, model = ?, category = ?, description = ? WHERE id = ?");
    if($stmt->execute([$product_name, $brand, $model, $category, $description, $id])) {
        $success = "Product updated successfully!";
    }
}

// Fetch all products with stock info
$products = $pdo->query("
    SELECT p.*, 
           COALESCE(SUM(sb.remaining_quantity), 0) as total_stock,
           COALESCE(SUM(sb.remaining_quantity * sb.invoice_rate), 0) as stock_value,
           COUNT(DISTINCT sb.id) as batch_count,
           MIN(sb.invoice_rate) as min_price,
           MAX(sb.invoice_rate) as max_price,
           MIN(COALESCE(sb.retail_rate, sb.invoice_rate)) as min_retail_price,
           MAX(COALESCE(sb.retail_rate, sb.invoice_rate)) as max_retail_price,
           (SELECT COALESCE(sb2.retail_rate, sb2.invoice_rate)
            FROM stock_batches sb2
            WHERE sb2.product_id = p.id
            ORDER BY sb2.purchase_date DESC, sb2.created_at DESC, sb2.id DESC
            LIMIT 1) as current_selling_price,
           (SELECT sb2.invoice_rate
            FROM stock_batches sb2
            WHERE sb2.product_id = p.id
            ORDER BY sb2.purchase_date DESC, sb2.created_at DESC, sb2.id DESC
            LIMIT 1) as last_purchase_price,
           (SELECT sb2.purchase_date
            FROM stock_batches sb2
            WHERE sb2.product_id = p.id
            ORDER BY sb2.purchase_date DESC, sb2.created_at DESC, sb2.id DESC
            LIMIT 1) as last_purchase_date,
           (SELECT COUNT(*) FROM sale_items si WHERE si.product_id = p.id) as total_sold
    FROM products p
    LEFT JOIN stock_batches sb ON p.id = sb.product_id
    GROUP BY p.id
    ORDER BY p.created_at DESC
")->fetchAll();

// Calculate summary metrics
$total_products = count($products);
$total_stock_value = 0;
$total_stock_units = 0;
$low_stock_count = 0;
$out_of_stock_count = 0;

foreach($products as $product) {
    $total_stock_units += $product['total_stock'];
    $total_stock_value += $product['stock_value'] ?? 0;
    if($product['total_stock'] == 0) {
        $out_of_stock_count++;
    } elseif($product['total_stock'] < 10) {
        $low_stock_count++;
    }
}

// Get unique categories for filter
$categories = $pdo->query("SELECT DISTINCT category FROM products WHERE category IS NOT NULL AND category != '' ORDER BY category")->fetchAll();

if (!function_exists('formatProductPriceRange')) {
    function formatProductPriceRange($min, $max) {
        if ($min === null || $min === '') {
            return '-';
        }

        $min = (float)$min;
        $max = ($max === null || $max === '') ? $min : (float)$max;

        if (abs($min - $max) < 0.01) {
            return '₨ ' . number_format($min, 2);
        }

        return '₨ ' . number_format($min, 2) . ' - ₨ ' . number_format($max, 2);
    }
}
?>

<style>
/* Products Page Styles - Modern Dashboard */
.products-header {
    margin-bottom: 28px;
}
.products-header h2 {
    font-size: 24px;
    font-weight: 600;
    margin-bottom: 8px;
    color: #1a1a2e;
}
.products-header p {
    color: #6c757d;
    font-size: 14px;
}

/* Summary Cards Row */
.summary-cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-bottom: 28px;
}
.summary-card {
    background: white;
    border-radius: 16px;
    padding: 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    box-shadow: 0 2px 8px rgba(0,0,0,0.04);
    transition: all 0.3s ease;
    border: 1px solid #edf2f7;
}
.summary-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 24px rgba(0,0,0,0.08);
}
.summary-card-info h3 {
    font-size: 32px;
    font-weight: 700;
    margin: 0 0 6px 0;
    color: #1a1a2e;
}
.summary-card-info p {
    font-size: 13px;
    color: #718096;
    margin: 0;
}
.summary-card-icon {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 26px;
}
.icon-products { background: linear-gradient(135deg, #e0f2fe 0%, #bae6fd 100%); color: #0284c7; }
.icon-stock { background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%); color: #16a34a; }
.icon-value { background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); color: #d97706; }
.icon-lowstock { background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%); color: #dc2626; }

/* Filter Bar */
.filter-bar {
    background: white;
    border-radius: 14px;
    padding: 16px 20px;
    margin-bottom: 24px;
    border: 1px solid #edf2f7;
}
.filter-group {
    display: grid;
    grid-template-columns: minmax(420px, 2.4fr) minmax(145px, 0.75fr) minmax(145px, 0.75fr) auto auto;
    gap: 12px;
    align-items: center;
}
.filter-input {
    padding: 10px 14px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    font-size: 14px;
    min-width: 180px;
    transition: all 0.2s;
    background: white;
}
.filter-input:focus {
    outline: none;
    border-color: #b62c0e;
    box-shadow: 0 0 0 3px rgba(182,44,14,0.1);
}
.filter-input-group .input-group-text {
    background: #fff;
    border-color: #e2e8f0;
    color: #b62c0e;
}
.filter-input-group .filter-input {
    min-width: 0;
}
.filter-actions-row {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    align-items: center;
    margin-top: 12px;
}
.btn-add {
    background: #b62c0e;
    color: white;
    border: none;
    padding: 10px 22px;
    border-radius: 10px;
    font-weight: 500;
    font-size: 14px;
    display: flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s;
}
.btn-add:hover {
    background: #8c220b;
    transform: translateY(-1px);
}

/* Products Table Container */
.products-table-container {
    background: white;
    border-radius: 16px;
    overflow-x: auto;
    border: 1px solid #edf2f7;
}
.products-table {
    width: 100%;
    min-width: 1080px;
    border-collapse: collapse;
}
.products-table th {
    background: #f8fafc;
    padding: 16px 16px;
    text-align: left;
    font-weight: 600;
    font-size: 13px;
    color: #475569;
    border-bottom: 1px solid #e2e8f0;
    letter-spacing: 0.3px;
}
.products-table td {
    padding: 16px;
    font-size: 14px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
}
.products-table tr:hover {
    background: #fafcff;
}
.product-name-cell {
    font-weight: 600;
    color: #0f172a;
}
.brand-model {
    font-size: 12px;
    color: #64748b;
    margin-top: 4px;
}
.category-badge {
    display: inline-block;
    padding: 4px 10px;
    background: #f1f5f9;
    border-radius: 20px;
    font-size: 12px;
    color: #475569;
    font-weight: 500;
}
.quantity-cell {
    font-weight: 600;
}
.quantity-high {
    color: #10b981;
}
.quantity-medium {
    color: #f59e0b;
}
.quantity-low {
    color: #ef4444;
}
.price-cell {
    white-space: nowrap;
    font-weight: 600;
    color: #334155;
}
.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 12px;
    border-radius: 30px;
    font-size: 12px;
    font-weight: 500;
}
.status-in-stock {
    background: #e8fbe8;
    color: #2e7d32;
}
.status-low-stock {
    background: #fff8e1;
    color: #f57c00;
}
.status-out-stock {
    background: #ffe8e8;
    color: #c62828;
}
.action-buttons {
    display: flex;
    gap: 8px;
}
.action-btn {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    border: none;
    cursor: pointer;
    font-size: 14px;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.btn-edit {
    background: #fff3e0;
    color: #ff9800;
}
.btn-edit:hover {
    background: #ffe0b2;
    transform: scale(1.05);
}
.btn-stock {
    background: #e8f4ff;
    color: #2196f3;
}
.btn-stock:hover {
    background: #d4e8ff;
    transform: scale(1.05);
}
.btn-history {
    background: #eef2f7;
    color: #475569;
}
.btn-history:hover {
    background: #dce4ef;
    transform: scale(1.05);
}
.btn-delete {
    background: #ffe8e8;
    color: #f44336;
}
.btn-delete:hover {
    background: #ffcdd2;
    transform: scale(1.05);
}

/* Pagination */
.pagination {
    padding: 16px 20px;
    display: flex;
    justify-content: flex-end;
    gap: 8px;
    border-top: 1px solid #edf2f7;
    background: white;
}
.page-btn {
    padding: 8px 14px;
    border: 1px solid #e2e8f0;
    background: white;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.2s;
    font-size: 13px;
}
.page-btn:hover {
    background: #f8fafc;
    border-color: #b62c0e;
}
.page-btn.active {
    background: #b62c0e;
    color: white;
    border-color: #b62c0e;
}

/* Modal Styles */
.modal-content-custom {
    border-radius: 20px;
    border: none;
    overflow: hidden;
}
.modal-header-custom {
    background: linear-gradient(135deg, #b62c0e 0%, #1a1a2e 100%);
    color: white;
    padding: 20px 24px;
    border: none;
}
.modal-body-custom {
    padding: 24px;
}
.form-group {
    margin-bottom: 20px;
}
.form-label {
    font-weight: 500;
    margin-bottom: 8px;
    display: block;
    font-size: 13px;
    color: #334155;
}
.form-control-custom {
    width: 100%;
    padding: 10px 14px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    font-size: 14px;
    transition: all 0.2s;
}
.form-control-custom:focus {
    outline: none;
    border-color: #b62c0e;
    box-shadow: 0 0 0 3px rgba(182,44,14,0.1);
}
textarea.form-control-custom {
    resize: vertical;
}

/* Responsive */
@media (max-width: 1200px) {
    .summary-cards {
        grid-template-columns: repeat(2, 1fr);
    }
}
@media (max-width: 768px) {
    .summary-cards {
        grid-template-columns: 1fr;
    }
    .filter-bar {
        padding: 14px;
    }
    .filter-group {
        grid-template-columns: 1fr;
    }
    .filter-input {
        width: 100%;
    }
    .filter-actions-row {
        flex-direction: column;
        align-items: stretch;
    }
    .filter-actions-row .btn,
    .filter-actions-row .btn-add {
        justify-content: center;
        width: 100%;
    }
    .products-table {
        font-size: 12px;
    }
    .products-table th, .products-table td {
        padding: 10px 8px;
    }
    .action-buttons {
        flex-direction: column;
        align-items: center;
    }
}
</style>

<div class="container-fluid">
    <div class="products-header">
        <h2><i class="fas fa-box" style="color: #b62c0e;"></i> Products Management</h2>
        <p>Manage your product catalog, track inventory, and monitor stock levels</p>
    </div>

    <!-- Summary Cards Row -->
    <div class="summary-cards">
        <div class="summary-card">
            <div class="summary-card-info">
                <h3><?php echo $total_products; ?></h3>
                <p>Total Products</p>
            </div>
            <div class="summary-card-icon icon-products">
                <i class="fas fa-boxes"></i>
            </div>
        </div>
        <div class="summary-card">
            <div class="summary-card-info">
                <h3><?php echo number_format($total_stock_units); ?></h3>
                <p>Total Stock Units</p>
            </div>
            <div class="summary-card-icon icon-stock">
                <i class="fas fa-cubes"></i>
            </div>
        </div>
        <div class="summary-card">
            <div class="summary-card-info">
                <h3>₨ <?php echo number_format($total_stock_value); ?></h3>
                <p>Stock Value</p>
            </div>
            <div class="summary-card-icon icon-value">
                <i class="fas fa-rupee-sign"></i>
            </div>
        </div>
        <div class="summary-card">
            <div class="summary-card-info">
                <h3><?php echo $low_stock_count + $out_of_stock_count; ?></h3>
                <p>Low/Out of Stock</p>
            </div>
            <div class="summary-card-icon icon-lowstock">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="filter-bar">
        <form class="filter-group" onsubmit="filterProducts(); return false;">
            <div class="input-group filter-input-group">
                <span class="input-group-text"><i class="fas fa-search"></i></span>
                <input type="text" id="searchInput" class="form-control filter-input" placeholder="Search product, brand, model..." autocomplete="off">
            </div>
            <select id="categoryFilter" class="filter-input">
                <option value="">All Categories</option>
                <?php foreach($categories as $cat): ?>
                    <option value="<?php echo htmlspecialchars($cat['category']); ?>"><?php echo htmlspecialchars($cat['category']); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="stockFilter" class="filter-input">
                <option value="">All Products</option>
                <option value="available">Available</option>
                <option value="not_available">Not Available</option>
            </select>
            <button type="submit" class="btn btn-primary">Search</button>
            <button type="button" id="resetFilters" class="btn btn-secondary">Reset</button>
        </form>
        <div class="filter-actions-row">
            <a href="add_product.php" class="btn-add">
                <i class="fas fa-plus"></i> Add New Product
            </a>
        </div>
    </div>

    <?php if(isset($success)): ?>
        <div class="alert alert-success"><?php echo $success; ?></div>
    <?php endif; ?>
    <?php if(isset($error)): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <!-- Products Table -->
    <div class="products-table-container">
        <table class="products-table" id="productsTable">
            <thead>
                <tr>
                    <th>Product Name</th>
                    <th>Model Number</th>
                    <th>Brand</th>
                    <th>Category</th>
                    <th>Current Stock</th>
                    <th>Current Selling Price</th>
                    <th>Last Purchase Price</th>
                    <th>Last Purchase Date</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody id="productsTableBody">
                <?php foreach($products as $product): 
                    $status = '';
                    $status_class = '';
                    if($product['total_stock'] == 0) {
                        $status = 'Out of Stock';
                        $status_class = 'status-out-stock';
                    } elseif($product['total_stock'] < 10) {
                        $status = 'Low Stock';
                        $status_class = 'status-low-stock';
                    } else {
                        $status = 'In Stock';
                        $status_class = 'status-in-stock';
                    }
                    
                    $quantity_class = '';
                    if($product['total_stock'] > 50) $quantity_class = 'quantity-high';
                    elseif($product['total_stock'] > 10) $quantity_class = 'quantity-medium';
                    else $quantity_class = 'quantity-low';
                ?>
                <tr class="product-row" 
                    data-name="<?php echo strtolower(htmlspecialchars($product['product_name'])); ?>"
                    data-brand="<?php echo strtolower(htmlspecialchars($product['brand'] ?? '')); ?>"
                    data-model="<?php echo strtolower(htmlspecialchars($product['model'] ?? '')); ?>"
                    data-category="<?php echo htmlspecialchars($product['category'] ?? ''); ?>"
                    data-stock="<?php echo $product['total_stock']; ?>">
                    <td class="product-name-cell">
                        <?php echo htmlspecialchars($product['product_name']); ?>
                        <?php if($product['description']): ?>
                            <div class="brand-model"><?php echo htmlspecialchars(substr($product['description'], 0, 50)); ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars($product['model'] ?? '-'); ?></td>
                    <td><?php echo htmlspecialchars($product['brand'] ?? '-'); ?></td>
                    <td>
                        <?php if($product['category']): ?>
                            <span class="category-badge"><?php echo htmlspecialchars($product['category']); ?></span>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                    <td class="quantity-cell <?php echo $quantity_class; ?>">
                        <?php echo number_format($product['total_stock']); ?>
                        <?php if($product['total_stock'] > 0): ?>
                            <div class="brand-model">in <?php echo $product['batch_count']; ?> batches</div>
                        <?php endif; ?>
                    </td>
                    <td class="price-cell">Rs. <?php echo number_format($product['current_selling_price'] ?? 0, 2); ?></td>
                    <td class="price-cell">Rs. <?php echo number_format($product['last_purchase_price'] ?? 0, 2); ?></td>
                    <td>
                        <?php if(!empty($product['last_purchase_date'])): ?>
                            <?php echo date('d-m-Y', strtotime($product['last_purchase_date'])); ?>
                        <?php else: ?>
                            -
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="status-badge <?php echo $status_class; ?>">
                            <?php if($product['total_stock'] == 0): ?>
                                <i class="fas fa-times-circle"></i>
                            <?php elseif($product['total_stock'] < 10): ?>
                                <i class="fas fa-exclamation-triangle"></i>
                            <?php else: ?>
                                <i class="fas fa-check-circle"></i>
                            <?php endif; ?>
                            <?php echo $status; ?>
                        </span>
                    </td>
                    <td>
                        <div class="action-buttons">
                            <button class="action-btn btn-edit" onclick='editProduct(<?php echo json_encode($product); ?>)' title="Edit">
                                <i class="fas fa-edit"></i>
                            </button>
                            <a href="purchase.php?product_id=<?php echo $product['id']; ?>" class="action-btn btn-stock" title="Add Stock">
                                <i class="fas fa-plus"></i>
                            </a>
                            <a href="stock.php?product=<?php echo $product['id']; ?>" class="action-btn btn-history" title="View Stock">
                                <i class="fas fa-eye"></i>
                            </a>
                            <?php if($product['batch_count'] == 0): ?>
                                <a href="?delete=<?php echo $product['id']; ?>" class="action-btn btn-delete" onclick="return confirm('Delete this product?')" title="Delete">
                                    <i class="fas fa-trash"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
        <!-- Pagination -->
        <div class="pagination">
            <button class="page-btn" onclick="previousPage()">← Previous</button>
            <span id="pageInfo" style="padding: 8px 12px; font-size: 13px;">Page 1 of 1</span>
            <button class="page-btn" onclick="nextPage()">Next →</button>
        </div>
    </div>
</div>

<!-- Edit Product Modal -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-content-custom">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title"><i class="fas fa-edit"></i> Edit Product</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body modal-body-custom">
                    <input type="hidden" name="product_id" id="edit_product_id">
                    <div class="form-group">
                        <label class="form-label">Product Name</label>
                        <input type="text" name="product_name" id="edit_product_name" class="form-control-custom" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Brand</label>
                                <input type="text" name="brand" id="edit_brand" class="form-control-custom" placeholder="e.g., Samsung">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Model Number</label>
                                <input type="text" name="model" id="edit_model" class="form-control-custom" placeholder="e.g., UA43TU7000">
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Category</label>
                        <select name="category" id="edit_category" class="form-control-custom">
                            <option value="">Select Category</option>
                            <option value="LED TV">📺 LED TV</option>
                            <option value="Refrigerator">❄️ Refrigerator</option>
                            <option value="AC">🌬️ Air Conditioner</option>
                            <option value="Washing Machine">🧺 Washing Machine</option>
                            <option value="Mobile">📱 Mobile Phone</option>
                            <option value="Audio">🔊 Audio System</option>
                            <option value="Other">📦 Other</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Description</label>
                        <textarea name="description" id="edit_description" class="form-control-custom" rows="3" placeholder="Product specifications..."></textarea>
                    </div>
                </div>
                <div class="modal-footer" style="padding: 16px 24px; border-top: 1px solid #edf2f7;">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_product" class="btn btn-primary" style="background: #b62c0e; border: none;">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Filter functionality
let currentPage = 1;
let rowsPerPage = 1000;

function filterProducts() {
    let searchTerm = document.getElementById('searchInput').value.toLowerCase();
    let categoryTerm = document.getElementById('categoryFilter').value;
    let stockTerm = document.getElementById('stockFilter').value;
    
    let rows = document.querySelectorAll('.product-row');
    let visibleCount = 0;
    
    rows.forEach(row => {
        let name = row.getAttribute('data-name') || '';
        let brand = row.getAttribute('data-brand') || '';
        let model = row.getAttribute('data-model') || '';
        let category = row.getAttribute('data-category') || '';
        let stock = parseInt(row.getAttribute('data-stock')) || 0;
        
        let matchesSearch = searchTerm === '' || name.includes(searchTerm) || brand.includes(searchTerm) || model.includes(searchTerm) || category.toLowerCase().includes(searchTerm);
        let matchesCategory = categoryTerm === '' || category === categoryTerm;
        let matchesStock = true;
        
        if (stockTerm === 'available') {
            matchesStock = stock > 0;
        } else if (stockTerm === 'not_available') {
            matchesStock = stock === 0;
        }
        
        if (matchesSearch && matchesCategory && matchesStock) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });
    
    currentPage = 1;
    updatePagination();
}

function updatePagination() {
    let rows = Array.from(document.querySelectorAll('.product-row')).filter(row => row.style.display !== 'none');
    let totalPages = Math.ceil(rows.length / rowsPerPage);
    
    document.getElementById('pageInfo').innerText = `Page ${currentPage} of ${totalPages || 1}`;
    
    let start = (currentPage - 1) * rowsPerPage;
    let end = start + rowsPerPage;
    
    rows.forEach((row, index) => {
        if (index >= start && index < end) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

function previousPage() {
    if (currentPage > 1) {
        currentPage--;
        updatePagination();
    }
}

function nextPage() {
    let visibleRows = Array.from(document.querySelectorAll('.product-row')).filter(row => row.style.display !== 'none');
    let totalPages = Math.ceil(visibleRows.length / rowsPerPage);
    if (currentPage < totalPages) {
        currentPage++;
        updatePagination();
    }
}

function editProduct(product) {
    document.getElementById('edit_product_id').value = product.id;
    document.getElementById('edit_product_name').value = product.product_name;
    document.getElementById('edit_brand').value = product.brand || '';
    document.getElementById('edit_model').value = product.model || '';
    document.getElementById('edit_category').value = product.category || '';
    document.getElementById('edit_description').value = product.description || '';
    
    new bootstrap.Modal(document.getElementById('editModal')).show();
}

// Event listeners
document.addEventListener('DOMContentLoaded', function() {
    let searchInput = document.getElementById('searchInput');
    let categoryFilter = document.getElementById('categoryFilter');
    let stockFilter = document.getElementById('stockFilter');
    let resetFilters = document.getElementById('resetFilters');

    searchInput.addEventListener('input', filterProducts);
    searchInput.addEventListener('search', filterProducts);
    categoryFilter.addEventListener('change', filterProducts);
    stockFilter.addEventListener('change', filterProducts);
    resetFilters.addEventListener('click', function() {
        searchInput.value = '';
        categoryFilter.value = '';
        stockFilter.value = '';
        filterProducts();
        searchInput.focus();
    });

    filterProducts();
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
