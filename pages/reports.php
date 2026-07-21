<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

$report_type = $_GET['type'] ?? 'daily';
$date = $_GET['date'] ?? date('Y-m-d');
$custom_start = $_GET['start_date'] ?? date('Y-m-01');
$custom_end = $_GET['end_date'] ?? date('Y-m-t');

// Initialize variables
$gross_sales = 0;
$total_returns = 0;
$net_sales = 0;
$cogs = 0;
$gross_profit = 0;
$total_expenses = 0;
$net_profit = 0;
$sale_count = 0;
$total_items = 0;
$total_discount = 0;
$title = "";
$date_range = "";

if($report_type == 'daily') {
    $start_date = $date;
    $end_date = $date;
    $title = "Daily Report";
    $date_range = date('d-m-Y', strtotime($date));
} elseif($report_type == 'weekly') {
    $start_date = date('Y-m-d', strtotime('monday this week', strtotime($date)));
    $end_date = date('Y-m-d', strtotime('sunday this week', strtotime($date)));
    $title = "Weekly Report";
    $date_range = date('d-m-Y', strtotime($start_date)) . " to " . date('d-m-Y', strtotime($end_date));
} elseif($report_type == 'monthly') {
    $start_date = date('Y-m-01', strtotime($date));
    $end_date = date('Y-m-t', strtotime($date));
    $title = "Monthly Report";
    $date_range = date('F Y', strtotime($date));
} else {
    $start_date = $custom_start;
    $end_date = $custom_end;
    $title = "Custom Report";
    $date_range = date('d-m-Y', strtotime($start_date)) . " to " . date('d-m-Y', strtotime($end_date));
}

// ==================== CALCULATIONS ====================
$direct_sale_filter = "NOT EXISTS (SELECT 1 FROM credit_sales cs WHERE cs.sale_id = s.id)";

// 1. Gross Sales
$stmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) as total, 
                              COALESCE(SUM(discount), 0) as discount,
                              COUNT(*) as count
                       FROM sales s
                       WHERE DATE(s.sale_date) BETWEEN ? AND ?
                       AND $direct_sale_filter");
$stmt->execute([$start_date, $end_date]);
$sales = $stmt->fetch();
$gross_sales = $sales['total'];
$total_discount = $sales['discount'];
$sale_count = $sales['count'];

// 2. Total Returns
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(sri.total_return), 0) as total_returns
    FROM sales_return_items sri
    JOIN sales_returns sr ON sri.return_id = sr.id
    JOIN sale_items si ON sri.sale_item_id = si.id
    JOIN sales s ON si.sale_id = s.id
    WHERE DATE(sr.return_date) BETWEEN ? AND ?
    AND $direct_sale_filter
");
$stmt->execute([$start_date, $end_date]);
$total_returns = $stmt->fetch()['total_returns'];

// 3. Net Sales
$net_sales = $gross_sales - $total_returns;

// 4. Cost of Goods Sold using FIFO sale item cost, adjusted for returned quantities
$stmt = $pdo->prepare("
    SELECT
        COALESCE((
            SELECT SUM(si.quantity * si.purchase_price)
            FROM sale_items si
            JOIN sales s ON si.sale_id = s.id
            WHERE DATE(s.sale_date) BETWEEN ? AND ?
            AND $direct_sale_filter
        ), 0)
        -
        COALESCE((
            SELECT SUM(sri.quantity * si.purchase_price)
            FROM sales_return_items sri
            JOIN sales_returns sr ON sri.return_id = sr.id
            JOIN sale_items si ON sri.sale_item_id = si.id
            JOIN sales s ON si.sale_id = s.id
            WHERE DATE(sr.return_date) BETWEEN ? AND ?
            AND $direct_sale_filter
        ), 0) as cogs
");
$stmt->execute([$start_date, $end_date, $start_date, $end_date]);
$cogs = $stmt->fetch()['cogs'];

// 5. Gross Profit
$gross_profit = $net_sales - $cogs;

// 6. Total Expenses
$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) as total_expenses
                       FROM expenses 
                       WHERE DATE(expense_date) BETWEEN ? AND ?");
$stmt->execute([$start_date, $end_date]);
$total_expenses = $stmt->fetch()['total_expenses'];

// 7. Net Profit
$net_profit = $gross_profit - $total_expenses;

// 8. Total Items Sold, adjusted for returned quantities
$stmt = $pdo->prepare("
    SELECT
        COALESCE((
            SELECT SUM(si.quantity)
            FROM sale_items si
            JOIN sales s ON si.sale_id = s.id
            WHERE DATE(s.sale_date) BETWEEN ? AND ?
            AND $direct_sale_filter
        ), 0)
        -
        COALESCE((
            SELECT SUM(sri.quantity)
            FROM sales_return_items sri
            JOIN sales_returns sr ON sri.return_id = sr.id
            JOIN sale_items si ON sri.sale_item_id = si.id
            JOIN sales s ON si.sale_id = s.id
            WHERE DATE(sr.return_date) BETWEEN ? AND ?
            AND $direct_sale_filter
        ), 0) as total_items
");
$stmt->execute([$start_date, $end_date, $start_date, $end_date]);
$total_items = $stmt->fetch()['total_items'];

// 9. Unique Products Sold
$stmt = $pdo->prepare("
    SELECT COUNT(DISTINCT si.product_id) as unique_products
    FROM sale_items si
    JOIN sales s ON si.sale_id = s.id
    WHERE DATE(s.sale_date) BETWEEN ? AND ?
    AND $direct_sale_filter
");
$stmt->execute([$start_date, $end_date]);
$unique_products = $stmt->fetch()['unique_products'];

// 10. Calculate Ratios
$profit_margin = $net_sales > 0 ? ($net_profit / $net_sales) * 100 : 0;
$expense_ratio = $net_sales > 0 ? ($total_expenses / $net_sales) * 100 : 0;
$avg_sale_value = $sale_count > 0 ? $net_sales / $sale_count : 0;
$profit_per_transaction = $sale_count > 0 ? $net_profit / $sale_count : 0;
$profit_per_item = $total_items > 0 ? $net_profit / $total_items : 0;
$expense_per_transaction = $sale_count > 0 ? $total_expenses / $sale_count : 0;
$roi = $cogs > 0 ? ($gross_profit / $cogs) * 100 : 0;

// Get top products
$top_products = $pdo->prepare("
    SELECT p.product_name,
           SUM(si.quantity - COALESCE(r.returned_quantity, 0)) as total_quantity,
           SUM(
               (si.selling_price - (si.selling_price * si.discount_percent / 100))
               * (si.quantity - COALESCE(r.returned_quantity, 0))
           ) as total_sales,
           SUM(
               ((si.selling_price - (si.selling_price * si.discount_percent / 100)) - si.purchase_price)
               * (si.quantity - COALESCE(r.returned_quantity, 0))
           ) as total_profit
    FROM sale_items si
    JOIN products p ON si.product_id = p.id
    JOIN sales s ON si.sale_id = s.id
    LEFT JOIN (
        SELECT sri.sale_item_id, SUM(sri.quantity) as returned_quantity
        FROM sales_return_items sri
        JOIN sales_returns sr ON sri.return_id = sr.id
        WHERE DATE(sr.return_date) BETWEEN ? AND ?
        GROUP BY sri.sale_item_id
    ) r ON r.sale_item_id = si.id
    WHERE DATE(s.sale_date) BETWEEN ? AND ?
    AND $direct_sale_filter
    GROUP BY si.product_id
    HAVING total_quantity > 0
    ORDER BY total_quantity DESC
    LIMIT 5
");
$top_products->execute([$start_date, $end_date, $start_date, $end_date]);
$top_products_list = $top_products->fetchAll();

// Get daily sales for chart (weekly/monthly only)
$chart_labels = [];
$chart_sales = [];
$chart_profit = [];

if($report_type == 'weekly') {
    for($i = 0; $i < 7; $i++) {
        $day = date('Y-m-d', strtotime("$start_date +$i days"));
        $chart_labels[] = date('D', strtotime($day));
        
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(s.net_amount), 0) as total,
                   COALESCE((
                       SELECT SUM(si.profit)
                       FROM sale_items si
                       JOIN sales s2 ON si.sale_id = s2.id
                       WHERE DATE(s2.sale_date) = ?
                       AND NOT EXISTS (SELECT 1 FROM credit_sales cs WHERE cs.sale_id = s2.id)
                   ), 0) as profit
            FROM sales s
            WHERE DATE(s.sale_date) = ? AND $direct_sale_filter
        ");
        $stmt->execute([$day, $day]);
        $data = $stmt->fetch();
        $chart_sales[] = $data['total'];
        $chart_profit[] = $data['profit'];
    }
} elseif($report_type == 'monthly') {
    $days_in_month = date('t', strtotime($start_date));
    for($i = 1; $i <= $days_in_month; $i++) {
        $chart_labels[] = $i;
        $day = date('Y-m-d', strtotime($start_date . ' +' . ($i - 1) . ' days'));
        $stmt = $pdo->prepare("
            SELECT COALESCE(SUM(s.net_amount), 0) as total,
                   COALESCE((
                       SELECT SUM(si.profit)
                       FROM sale_items si
                       JOIN sales s2 ON si.sale_id = s2.id
                       WHERE DATE(s2.sale_date) = ?
                       AND NOT EXISTS (SELECT 1 FROM credit_sales cs WHERE cs.sale_id = s2.id)
                   ), 0) as profit
            FROM sales s
            WHERE DATE(s.sale_date) = ? AND $direct_sale_filter
        ");
        $stmt->execute([$day, $day]);
        $data = $stmt->fetch();
        $chart_sales[] = $data['total'];
        $chart_profit[] = $data['profit'];
    }
}
?>

<style>
.report-header {
    background: linear-gradient(135deg, #b62c0e 0%, #1a1a2e 100%);
    color: white;
    padding: 20px;
    border-radius: 10px;
    margin-bottom: 20px;
}
.stat-card {
    background: white;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.08);
    text-align: center;
}
.stat-card h3 {
    margin: 0;
    font-size: 28px;
    font-weight: bold;
}
.stat-card .label {
    color: #666;
    font-size: 12px;
    margin-top: 5px;
}
.profit-positive {
    color: #28a745;
}
.profit-negative {
    color: #dc3545;
}
.filter-box {
    background: #f8f9fa;
    padding: 20px;
    border-radius: 10px;
    margin-bottom: 20px;
}
.chart-container {
    background: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 20px;
}
.metric-card {
    background: white;
    border-radius: 10px;
    padding: 15px;
    height: 100%;
    border-left: 4px solid #b62c0e;
}
.metric-value {
    font-size: 24px;
    font-weight: bold;
    margin-bottom: 5px;
}
.metric-label {
    color: #666;
    font-size: 12px;
}
</style>

<div class="container-fluid">
    <!-- Header -->
    <div class="report-header">
        <h2><i class="fas fa-chart-line"></i> <?php echo $title; ?></h2>
        <p class="mb-0"><?php echo $date_range; ?></p>
    </div>
    
    <!-- Filter Section -->
    <div class="filter-box">
        <form method="GET" class="row g-3">
            <div class="col-md-2">
                <label>Report Type</label>
                <select name="type" class="form-control" onchange="this.form.submit()">
                    <option value="daily" <?php echo $report_type == 'daily' ? 'selected' : ''; ?>>Daily</option>
                    <option value="weekly" <?php echo $report_type == 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                    <option value="monthly" <?php echo $report_type == 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                    <option value="custom" <?php echo $report_type == 'custom' ? 'selected' : ''; ?>>Custom Range</option>
                </select>
            </div>
            
            <?php if($report_type == 'daily' || $report_type == 'weekly' || $report_type == 'monthly'): ?>
            <div class="col-md-2">
                <label>Date</label>
                <?php if($report_type == 'monthly'): ?>
                    <input type="month" name="date" class="form-control" value="<?php echo substr($date, 0, 7); ?>" onchange="this.form.submit()">
                <?php else: ?>
                    <input type="date" name="date" class="form-control" value="<?php echo $date; ?>" onchange="this.form.submit()">
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="col-md-3">
                <label>Start Date</label>
                <input type="date" name="start_date" class="form-control" value="<?php echo $custom_start; ?>">
            </div>
            <div class="col-md-3">
                <label>End Date</label>
                <input type="date" name="end_date" class="form-control" value="<?php echo $custom_end; ?>">
            </div>
            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">Generate</button>
            </div>
            <?php endif; ?>
            
            <div class="col-md-2 d-flex align-items-end ms-auto">
                <button type="button" class="btn btn-secondary w-100" onclick="window.print()">
                    <i class="fas fa-print"></i> Print
                </button>
            </div>
        </form>
    </div>
    
    <!-- 4 Main Stats Cards -->
    <div class="row">
        <div class="col-md-3">
            <div class="stat-card">
                <h3>₨ <?php echo number_format($net_sales); ?></h3>
                <div class="label">Net Sales</div>
                <small><?php echo $sale_count; ?> transactions</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <h3>₨ <?php echo number_format($total_discount); ?></h3>
                <div class="label">Total Discount</div>
                <small>Avg: <?php echo number_format($avg_sale_value, 2); ?> per sale</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <h3>₨ <?php echo number_format($gross_profit); ?></h3>
                <div class="label">Gross Profit</div>
                <small>Before expenses</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <h3 class="<?php echo $net_profit >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                    ₨ <?php echo number_format($net_profit); ?>
                </h3>
                <div class="label">Net Profit / Loss</div>
                <small>Margin: <?php echo number_format($profit_margin, 2); ?>%</small>
            </div>
        </div>
    </div>
    
    <!-- Sales & Profit Metrics -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="metric-card">
                <div class="metric-label">Gross Sales</div>
                <div class="metric-value">₨ <?php echo number_format($gross_sales, 2); ?></div>
                <small class="text-muted">Total revenue before returns</small>
                <?php if($total_returns > 0): ?>
                <div class="text-warning mt-1">Less Returns: - ₨ <?php echo number_format($total_returns, 2); ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-md-4">
            <div class="metric-card">
                <div class="metric-label">Net Sales</div>
                <div class="metric-value">₨ <?php echo number_format($net_sales, 2); ?></div>
                <small class="text-muted">Revenue after returns</small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="metric-card">
                <div class="metric-label">Average Sale Value</div>
                <div class="metric-value">₨ <?php echo number_format($avg_sale_value, 2); ?></div>
                <small class="text-muted">Per transaction</small>
            </div>
        </div>
    </div>
    
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="metric-card">
                <div class="metric-label">Total Items Sold</div>
                <div class="metric-value"><?php echo $total_items; ?> units</div>
                <small class="text-muted"><?php echo $unique_products; ?> unique products</small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="metric-card">
                <div class="metric-label">Cost of Goods Sold (COGS)</div>
                <div class="metric-value">₨ <?php echo number_format($cogs, 2); ?></div>
                <small class="text-muted">Purchase cost of sold items</small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="metric-card">
                <div class="metric-label">Gross Profit</div>
                <div class="metric-value text-success">₨ <?php echo number_format($gross_profit, 2); ?></div>
                <small class="text-muted">Net Sales - COGS</small>
            </div>
        </div>
    </div>
    
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="metric-card">
                <div class="metric-label">Total Expenses</div>
                <div class="metric-value text-danger">₨ <?php echo number_format($total_expenses, 2); ?></div>
                <small class="text-muted">Operational costs</small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="metric-card <?php echo $net_profit >= 0 ? 'border-success' : 'border-danger'; ?>">
                <div class="metric-label">Net Profit</div>
                <div class="metric-value <?php echo $net_profit >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                    ₨ <?php echo number_format($net_profit, 2); ?>
                </div>
                <small class="text-muted">Gross Profit - Expenses</small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="metric-card">
                <div class="metric-label">Profit Margin</div>
                <div class="metric-value <?php echo $profit_margin >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                    <?php echo number_format($profit_margin, 2); ?>%
                </div>
                <small class="text-muted">Net Profit / Net Sales × 100</small>
            </div>
        </div>
    </div>
    
    <!-- Key Ratios Row -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="metric-card">
                <div class="metric-label">Profit per Transaction</div>
                <div class="metric-value">₨ <?php echo number_format($profit_per_transaction, 2); ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="metric-card">
                <div class="metric-label">Profit per Item</div>
                <div class="metric-value">₨ <?php echo number_format($profit_per_item, 2); ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="metric-card">
                <div class="metric-label">Expense per Transaction</div>
                <div class="metric-value">₨ <?php echo number_format($expense_per_transaction, 2); ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="metric-card">
                <div class="metric-label">ROI</div>
                <div class="metric-value"><?php echo number_format($roi, 2); ?>%</div>
                <small class="text-muted">Gross Profit / COGS × 100</small>
            </div>
        </div>
    </div>
    
    <!-- Chart (for weekly/monthly) -->
    <?php if(($report_type == 'weekly' || $report_type == 'monthly') && count($chart_labels) > 0): ?>
    <div class="chart-container">
        <h6><i class="fas fa-chart-line"></i> Daily Performance</h6>
        <canvas id="performanceChart" height="100"></canvas>
    </div>
    <?php endif; ?>
    
    <!-- Top Products -->
    <?php if(count($top_products_list) > 0): ?>
    <div class="card mb-4">
        <div class="card-header bg-white">
            <h6><i class="fas fa-trophy"></i> Top Selling Products</h6>
        </div>
        <div class="card-body">
            <table class="table table-bordered">
                <thead class="bg-dark text-white">
                    <tr><th>Product</th><th class="text-center">Quantity Sold</th><th class="text-end">Profit</th><th class="text-center">Margin</th></tr>
                </thead>
                <tbody>
                    <?php foreach($top_products_list as $product): 
                        $margin = $product['total_sales'] > 0 ? ($product['total_profit'] / $product['total_sales']) * 100 : 0;
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($product['product_name']); ?></td>
                        <td class="text-center"><?php echo $product['total_quantity']; ?></td>
                        <td class="text-end text-success">₨ <?php echo number_format($product['total_profit'], 2); ?></td>
                        <td class="text-center"><?php echo number_format($margin, 1); ?>%</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Detailed Transactions -->
    <div class="card">
        <div class="card-header bg-white">
            <h6><i class="fas fa-list"></i> Sales Transactions</h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead class="bg-dark text-white">
                        <tr>
                            <th>Date</th>
                            <th>Invoice</th>
                            <th>Customer</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Discount</th>
                            <th>Net</th>
                            <th>Profit</th>
                            <th>Margin</th>
                            <th>Payment</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $stmt = $pdo->prepare("
                            SELECT s.*, 
                                   (SELECT COUNT(DISTINCT product_id) FROM sale_items WHERE sale_id = s.id) as item_count,
                                   (
                                       (SELECT COALESCE(SUM(profit), 0) FROM sale_items WHERE sale_id = s.id)
                                       -
                                       (SELECT COALESCE(SUM(((si.selling_price - (si.selling_price * si.discount_percent / 100)) - si.purchase_price) * sri.quantity), 0)
                                        FROM sales_return_items sri
                                        JOIN sale_items si ON sri.sale_item_id = si.id
                                        WHERE si.sale_id = s.id)
                                   ) as profit
                            FROM sales s 
                            WHERE DATE(s.sale_date) BETWEEN ? AND ?
    AND $direct_sale_filter
                            ORDER BY s.sale_date DESC
                        ");
                        $stmt->execute([$start_date, $end_date]);
                        $sales_list = $stmt->fetchAll();
                        
                        foreach($sales_list as $sale):
                            $margin = $sale['net_amount'] > 0 ? ($sale['profit'] / $sale['net_amount']) * 100 : 0;
                        ?>
                        <tr>
                            <td><?php echo date('d-m-Y', strtotime($sale['sale_date'])); ?></td>
                            <td><strong><?php echo $sale['invoice_no']; ?></strong></td>
                            <td><?php echo htmlspecialchars($sale['customer_name'] ?? 'Walk-in'); ?></td>
                            <td class="text-center"><?php echo $sale['item_count']; ?></td>
                            <td class="text-end">₨ <?php echo number_format($sale['total_amount'], 2); ?></td>
                            <td class="text-end">₨ <?php echo number_format($sale['discount'], 2); ?></td>
                            <td class="text-end">₨ <?php echo number_format($sale['net_amount'], 2); ?></td>
                            <td class="text-end <?php echo $sale['profit'] >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                                ₨ <?php echo number_format($sale['profit'], 2); ?>
                            </td>
                            <td class="text-center">
                                <span class="badge <?php echo $margin >= 0 ? 'bg-success' : 'bg-danger'; ?>">
                                    <?php echo number_format($margin, 1); ?>%
                                </span>
                            </td>
                            <td><?php echo ucfirst($sale['payment_method']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if(count($sales_list) == 0): ?>
                        <tr><td colspan="10" class="text-center">No sales recorded</td></tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot class="bg-light">
                        <tr>
                            <th colspan="4" class="text-end">TOTALS:</th>
                            <th class="text-end">₨ <?php echo number_format($gross_sales, 2); ?></th>
                            <th class="text-end">₨ <?php echo number_format($total_discount, 2); ?></th>
                            <th class="text-end">₨ <?php echo number_format($net_sales, 2); ?></th>
                            <th class="text-end">₨ <?php echo number_format($gross_profit, 2); ?></th>
                            <th class="text-center"><?php echo number_format($profit_margin, 1); ?>%</th>
                            <th></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<?php if(($report_type == 'weekly' || $report_type == 'monthly') && count($chart_labels) > 0): ?>
<script>
const ctx = document.getElementById('performanceChart').getContext('2d');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: <?php echo json_encode($chart_labels); ?>,
        datasets: [
            {
                label: 'Sales (₨)',
                data: <?php echo json_encode($chart_sales); ?>,
                borderColor: '#b62c0e',
                backgroundColor: 'rgba(182, 44, 14, 0.1)',
                tension: 0.4,
                fill: true
            },
            {
                label: 'Profit (₨)',
                data: <?php echo json_encode($chart_profit); ?>,
                borderColor: '#28a745',
                backgroundColor: 'rgba(40, 167, 69, 0.1)',
                tension: 0.4,
                fill: true
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            tooltip: {
                callbacks: {
                    label: function(context) {
                        return context.dataset.label + ': ₨ ' + context.raw.toLocaleString();
                    }
                }
            }
        }
    }
});
</script>
<?php endif; ?>

<style media="print">
    .sidebar, .top-bar, .filter-box, .btn, .chart-container {
        display: none !important;
    }
    .col-md-2, .col-md-10 {
        width: 100% !important;
    }
    .report-header {
        background: #b62c0e !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
