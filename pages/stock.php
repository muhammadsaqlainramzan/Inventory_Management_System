<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

$search = trim($_GET['search'] ?? '');
$availability = $_GET['availability'] ?? 'all';
$allowed_availability = ['all', 'available', 'not_available'];
if (!in_array($availability, $allowed_availability, true)) {
    $availability = 'all';
}

$where = [];
$params = [];

if ($search !== '') {
    $where[] = "(p.product_name LIKE ? OR p.brand LIKE ? OR p.model LIKE ? OR p.category LIKE ?)";
    $search_term = "%{$search}%";
    $params = array_fill(0, 4, $search_term);
}

$having = '';
if ($availability === 'available') {
    $having = 'HAVING total_stock > 0';
} elseif ($availability === 'not_available') {
    $having = 'HAVING total_stock <= 0';
}

$where_sql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT p.id, p.product_name, p.brand, p.model, p.category,
           COALESCE(SUM(sb.remaining_quantity), 0) as total_stock,
           COALESCE(SUM(sb.remaining_quantity * sb.invoice_rate), 0) as stock_value,
           COUNT(DISTINCT sb.id) as batch_count,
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
            LIMIT 1) as last_purchase_date
    FROM products p
    LEFT JOIN stock_batches sb ON p.id = sb.product_id
    GROUP BY p.id, p.product_name, p.brand, p.model, p.category
    ORDER BY total_stock ASC, p.product_name ASC
");
$stmt->execute();
$products = $stmt->fetchAll();

$selected_product = isset($_GET['product']) ? (int)$_GET['product'] : null;
$batches = [];
if ($selected_product) {
    $stmt = $pdo->prepare("
        SELECT sb.*, p.product_name
        FROM stock_batches sb
        JOIN products p ON sb.product_id = p.id
        WHERE sb.product_id = ?
        ORDER BY sb.purchase_date ASC, sb.created_at ASC, sb.id ASC
    ");
    $stmt->execute([$selected_product]);
    $batches = $stmt->fetchAll();
}
?>

<style>
.stock-management-page {
    max-width: 100%;
}
.stock-page-title {
    color: #1f2937;
    margin-bottom: 18px;
}
.stock-card {
    cursor: pointer;
    transition: all 0.3s;
    border-radius: 8px;
}
.stock-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
}
.stock-filter {
    background: #fff;
    border: 1px solid #edf2f7;
    border-radius: 8px;
    padding: 12px;
    margin-bottom: 15px;
}
.stock-filter-actions {
    display: grid;
    grid-template-columns: minmax(150px, 1fr) auto auto;
    gap: 8px;
}
.stock-list-body {
    max-height: 640px;
    overflow-y: auto;
}
.stock-card-row {
    display: flex;
    justify-content: space-between;
    gap: 14px;
}
.stock-product-info {
    min-width: 0;
    flex: 1;
}
.stock-product-name {
    display: block;
    color: #1f2937;
    line-height: 1.35;
    white-space: normal;
    overflow-wrap: anywhere;
}
.stock-meta-line {
    display: block;
    margin-top: 3px;
    line-height: 1.25;
    overflow-wrap: anywhere;
}
.stock-status {
    min-width: 112px;
    flex: 0 0 auto;
}
.stock-details-card {
    min-height: 320px;
}
@media (max-width: 991.98px) {
    .stock-filter-actions {
        grid-template-columns: 1fr;
    }
    .stock-list-body {
        max-height: 420px;
    }
}
</style>

<div class="container-fluid stock-management-page">
    <h2 class="stock-page-title"><i class="fas fa-warehouse"></i> Stock Management</h2>

    <div class="row g-3 align-items-start">
        <div class="col-xl-5 col-lg-5">
            <div class="card">
                <div class="card-header bg-white">
                    <h5 class="mb-0">Products Stock Summary</h5>
                </div>
                <div class="stock-filter">
                    <form method="GET" action="stock.php" onsubmit="filterStockProducts(); return false;">
                        <div class="input-group mb-2">
                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                            <input type="search" id="stockSearchInput" name="search" class="form-control" placeholder="Search product, brand, model..." value="<?php echo htmlspecialchars($search); ?>" autocomplete="off" oninput="filterStockProducts()" onkeyup="filterStockProducts()" onsearch="filterStockProducts()">
                        </div>
                        <div class="stock-filter-actions">
                            <select id="stockAvailabilityFilter" name="availability" class="form-select" onchange="filterStockProducts()">
                                <option value="all" <?php echo $availability === 'all' ? 'selected' : ''; ?>>All Products</option>
                                <option value="available" <?php echo $availability === 'available' ? 'selected' : ''; ?>>Available</option>
                                <option value="not_available" <?php echo $availability === 'not_available' ? 'selected' : ''; ?>>Not Available</option>
                            </select>
                            <button type="button" class="btn btn-primary" onclick="filterStockProducts()">Search</button>
                            <button type="button" id="stockResetFilters" class="btn btn-secondary" onclick="resetStockFilters(event)">Reset</button>
                        </div>
                    </form>
                </div>
                <div class="card-body stock-list-body">
                    <div id="stockNoResults" class="text-center py-4 text-muted" style="display: none;">
                        <i class="fas fa-search" style="font-size: 36px;"></i>
                        <p class="mt-2 mb-0">No products matched your search.</p>
                    </div>

                    <?php foreach($products as $product): ?>
                    <?php
                        $product_link = 'stock.php?' . http_build_query([
                            'product' => $product['id'],
                            'search' => $search,
                            'availability' => $availability
                        ]);
                    ?>
                    <div class="stock-card stock-product-card card mb-2 <?php echo $selected_product == $product['id'] ? 'border-danger' : ''; ?>"
                         data-name="<?php echo strtolower(htmlspecialchars($product['product_name'])); ?>"
                         data-brand="<?php echo strtolower(htmlspecialchars($product['brand'] ?? '')); ?>"
                         data-model="<?php echo strtolower(htmlspecialchars($product['model'] ?? '')); ?>"
                         data-category="<?php echo strtolower(htmlspecialchars($product['category'] ?? '')); ?>"
                         data-stock="<?php echo (int)$product['total_stock']; ?>"
                         onclick="window.location.href='<?php echo htmlspecialchars($product_link); ?>'">
                        <div class="card-body p-3">
                            <div class="stock-card-row">
                                <div class="stock-product-info">
                                    <strong class="stock-product-name"><?php echo htmlspecialchars($product['product_name']); ?></strong>
                                    <small class="text-muted stock-meta-line"><?php echo htmlspecialchars($product['category'] ?? 'Uncategorized'); ?></small>
                                    <?php if(!empty($product['brand']) || !empty($product['model'])): ?>
                                        <small class="text-muted stock-meta-line">
                                            <?php echo htmlspecialchars(trim(($product['brand'] ?? '') . ' ' . ($product['model'] ?? ''))); ?>
                                        </small>
                                    <?php endif; ?>
                                </div>
                                <div class="text-end stock-status">
                                    <?php if($product['total_stock'] > 0): ?>
                                        <span class="badge bg-success"><?php echo number_format($product['total_stock']); ?> units</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Not Available</span>
                                    <?php endif; ?>
                                    <br>
                                    <small><?php echo number_format($product['batch_count']); ?> batches</small>
                                </div>
                            </div>
                            <div class="mt-2">
                                <small>
                                    Selling: Rs. <?php echo number_format($product['current_selling_price'] ?? 0); ?>
                                    | Last Purchase: Rs. <?php echo number_format($product['last_purchase_price'] ?? 0); ?>
                                    <?php if(!empty($product['last_purchase_date'])): ?>
                                        (<?php echo date('d-m-Y', strtotime($product['last_purchase_date'])); ?>)
                                    <?php endif; ?>
                                </small>
                                <br>
                                <small>Stock Value: Rs. <?php echo number_format($product['stock_value'] ?? 0); ?></small>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="col-xl-7 col-lg-7">
            <div class="card stock-details-card">
                <div class="card-header bg-white">
                    <h5>
                        <?php if($selected_product): ?>
                            Batch History
                        <?php else: ?>
                            Select a product to view details
                        <?php endif; ?>
                    </h5>
                </div>
                <div class="card-body">
                    <?php if($selected_product && count($batches) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-bordered">
                                <thead class="bg-dark text-white">
                                    <tr>
                                        <th>Purchase Date</th>
                                        <th>Supplier</th>
                                        <th>Invoice #</th>
                                        <th>Purchase Price</th>
                                        <th>Selling Price</th>
                                        <th>Purchased Qty</th>
                                        <th>Remaining Qty</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($batches as $batch): ?>
                                    <tr>
                                        <td><?php echo date('d-m-Y', strtotime($batch['purchase_date'])); ?></td>
                                        <td><?php echo htmlspecialchars($batch['supplier_name'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($batch['invoice_no'] ?? '-'); ?></td>
                                        <td class="text-end">Rs. <?php echo number_format($batch['invoice_rate'], 2); ?></td>
                                        <td class="text-end">Rs. <?php echo number_format($batch['retail_rate'] ?? $batch['invoice_rate'], 2); ?></td>
                                        <td class="text-center"><?php echo number_format($batch['quantity']); ?></td>
                                        <td class="text-center">
                                            <?php if($batch['remaining_quantity'] > 0): ?>
                                                <span class="badge bg-success"><?php echo number_format($batch['remaining_quantity']); ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Sold Out</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php
                        $total_value = 0;
                        foreach($batches as $batch) {
                            $total_value += $batch['remaining_quantity'] * $batch['invoice_rate'];
                        }
                        ?>
                        <div class="alert alert-info mt-3">
                            <strong>Total Current Stock Value: Rs. <?php echo number_format($total_value, 2); ?></strong>
                        </div>
                    <?php elseif($selected_product): ?>
                        <div class="alert alert-warning">
                            No batch history found for this product.
                            <a href="purchase.php?product_id=<?php echo $selected_product; ?>">Add new stock</a>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <i class="fas fa-box-open" style="font-size: 64px; color: #ccc;"></i>
                            <p class="mt-3">Click on any product to view batch history</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function filterStockProducts() {
    let searchInput = document.getElementById('stockSearchInput');
    let availabilityFilter = document.getElementById('stockAvailabilityFilter');
    let noResults = document.getElementById('stockNoResults');
    let searchTerm = (searchInput.value || '').toLowerCase().trim();
    let availability = availabilityFilter.value;
    let visibleCount = 0;

    document.querySelectorAll('.stock-product-card').forEach(card => {
        let name = card.getAttribute('data-name') || '';
        let brand = card.getAttribute('data-brand') || '';
        let model = card.getAttribute('data-model') || '';
        let category = card.getAttribute('data-category') || '';
        let stock = parseInt(card.getAttribute('data-stock') || '0', 10);

        let matchesSearch = searchTerm === ''
            || name.includes(searchTerm)
            || brand.includes(searchTerm)
            || model.includes(searchTerm)
            || category.includes(searchTerm);
        let matchesAvailability = availability === 'all'
            || (availability === 'available' && stock > 0)
            || (availability === 'not_available' && stock <= 0);

        if (matchesSearch && matchesAvailability) {
            card.style.display = '';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });

    noResults.style.display = visibleCount === 0 ? 'block' : 'none';
}

function resetStockFilters(event) {
    if (event) {
        event.preventDefault();
    }

    let searchInput = document.getElementById('stockSearchInput');
    let availabilityFilter = document.getElementById('stockAvailabilityFilter');

    searchInput.value = '';
    availabilityFilter.value = 'all';
    filterStockProducts();
    searchInput.focus();
}

document.addEventListener('DOMContentLoaded', function() {
    let searchInput = document.getElementById('stockSearchInput');
    let availabilityFilter = document.getElementById('stockAvailabilityFilter');
    let resetFilters = document.getElementById('stockResetFilters');

    searchInput.addEventListener('input', filterStockProducts);
    searchInput.addEventListener('search', filterStockProducts);
    availabilityFilter.addEventListener('change', filterStockProducts);
    resetFilters.addEventListener('click', resetStockFilters);

    filterStockProducts();
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
