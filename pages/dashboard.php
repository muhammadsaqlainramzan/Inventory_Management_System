<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

// ============ DASHBOARD CALCULATIONS ============
$today = date('Y-m-d');
$week_start = date('Y-m-d', strtotime('monday this week'));
$month_start = date('Y-m-01');
$month_end = date('Y-m-t');

$sale_profit_sql = "
    SELECT si.sale_id,
           SUM(
               ((si.selling_price - (si.selling_price * si.discount_percent / 100)) - si.purchase_price)
               * (si.quantity - COALESCE(r.returned_quantity, 0))
           ) as sale_profit
    FROM sale_items si
    LEFT JOIN (
        SELECT sale_item_id, SUM(quantity) as returned_quantity
        FROM sales_return_items
        GROUP BY sale_item_id
    ) r ON r.sale_item_id = si.id
    GROUP BY si.sale_id
";

// Direct sales are sales that were not opened as credit invoices.
$direct_sale_filter = "NOT EXISTS (SELECT 1 FROM credit_sales cs WHERE cs.sale_id = s.id)";

$stmt = $pdo->prepare("SELECT COALESCE(SUM(s.net_amount), 0) as total, COUNT(*) as count
                       FROM sales s
                       WHERE DATE(s.sale_date) = ?
                       AND $direct_sale_filter");
$stmt->execute([$today]);
$today_data = $stmt->fetch();
$today_sales = $today_data ? ($today_data['total'] ?? 0) : 0;
$today_count = $today_data ? ($today_data['count'] ?? 0) : 0;

$stmt = $pdo->prepare("SELECT COALESCE(SUM(s.net_amount), 0) as total, COUNT(*) as count
                       FROM sales s
                       WHERE DATE(s.sale_date) >= ?
                       AND $direct_sale_filter");
$stmt->execute([$week_start]);
$weekly_data = $stmt->fetch();
$weekly_sales = $weekly_data ? ($weekly_data['total'] ?? 0) : 0;
$weekly_count = $weekly_data ? ($weekly_data['count'] ?? 0) : 0;

$stmt = $pdo->prepare("SELECT COALESCE(SUM(s.net_amount), 0) as total, COUNT(*) as count
                       FROM sales s
                       WHERE DATE(s.sale_date) BETWEEN ? AND ?
                       AND $direct_sale_filter");
$stmt->execute([$month_start, $month_end]);
$monthly_data = $stmt->fetch();
$monthly_sales = $monthly_data ? ($monthly_data['total'] ?? 0) : 0;
$monthly_count = $monthly_data ? ($monthly_data['count'] ?? 0) : 0;

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(si.profit), 0) as total_profit
    FROM sale_items si
    JOIN sales s ON si.sale_id = s.id
    WHERE DATE(s.sale_date) BETWEEN ? AND ?
    AND $direct_sale_filter
");
$stmt->execute([$month_start, $month_end]);
$cash_profit = $stmt->fetch()['total_profit'] ?? 0;

// Credit sales and credit profit are based on the credit_sales table, not the current payment method.
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(s.net_amount), 0) as total, COUNT(*) as count,
           COALESCE(SUM(COALESCE(sp.sale_profit, 0)), 0) as total_profit
    FROM credit_sales cs
    JOIN sales s ON cs.sale_id = s.id
    LEFT JOIN ($sale_profit_sql) sp ON sp.sale_id = s.id
    WHERE DATE(s.sale_date) BETWEEN ? AND ?
");
$stmt->execute([$month_start, $month_end]);
$credit_data = $stmt->fetch();
$monthly_credit_sales = $credit_data ? ($credit_data['total'] ?? 0) : 0;
$monthly_credit_count = $credit_data ? ($credit_data['count'] ?? 0) : 0;
$total_credit_profit = $credit_data ? ($credit_data['total_profit'] ?? 0) : 0;

// Returns use the exact sale-item FIFO cost captured at sale time.
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(sri.total_return), 0) as total_returns,
           COALESCE(SUM(CASE WHEN cs_direct.id IS NULL THEN sri.total_return ELSE 0 END), 0) as direct_returns,
           COALESCE(SUM(((si.selling_price - (si.selling_price * si.discount_percent / 100)) - si.purchase_price) * sri.quantity), 0) as return_profit_loss
    FROM sales_return_items sri
    JOIN sales_returns sr ON sri.return_id = sr.id
    JOIN sale_items si ON sri.sale_item_id = si.id
    JOIN sales s ON si.sale_id = s.id
    LEFT JOIN credit_sales cs_direct ON cs_direct.sale_id = s.id
    WHERE DATE(sr.return_date) BETWEEN ? AND ?
");
$stmt->execute([$month_start, $month_end]);
$return_data = $stmt->fetch();
$monthly_returns = $return_data ? ($return_data['total_returns'] ?? 0) : 0;
$monthly_direct_returns = $return_data ? ($return_data['direct_returns'] ?? 0) : 0;
$return_profit_loss = $return_data ? ($return_data['return_profit_loss'] ?? 0) : 0;

$net_cash_sales = $monthly_sales - $monthly_direct_returns;
$net_total_sales = ($monthly_sales + $monthly_credit_sales) - $monthly_returns;

// Payments received are cash collection; realized profit is the profit portion of those payments.
$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(cp.amount), 0) as total_paid,
           COALESCE(SUM(
               CASE
                   WHEN s.net_amount > 0 THEN cp.amount * (COALESCE(sp.sale_profit, 0) / s.net_amount)
                   ELSE 0
               END
           ), 0) as realized_profit
    FROM credit_payments cp
    JOIN credit_sales cs ON cp.credit_sale_id = cs.id
    JOIN sales s ON cs.sale_id = s.id
    LEFT JOIN ($sale_profit_sql) sp ON sp.sale_id = s.id
    WHERE DATE(cp.payment_date) BETWEEN ? AND ?
");
$stmt->execute([$month_start, $month_end]);
$credit_payments = $stmt->fetch();
$monthly_credit_payments = $credit_payments ? ($credit_payments['total_paid'] ?? 0) : 0;
$monthly_credit_payment_profit = $credit_payments ? ($credit_payments['realized_profit'] ?? 0) : 0;

$stmt = $pdo->query("SELECT COALESCE(SUM(due_amount), 0) as total_due FROM credit_sales WHERE due_amount > 0");
$due_row = $stmt->fetch();
$total_due = $due_row ? ($due_row['total_due'] ?? 0) : 0;

$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) as total FROM expenses WHERE DATE(expense_date) BETWEEN ? AND ?");
$stmt->execute([$month_start, $month_end]);
$expenses_row = $stmt->fetch();
$monthly_expenses = $expenses_row ? ($expenses_row['total'] ?? 0) : 0;

$stmt = $pdo->prepare("
    SELECT COALESCE(SUM(
        CASE
            WHEN s.net_amount > 0 THEN cs.due_amount * (COALESCE(sp.sale_profit, 0) / s.net_amount)
            ELSE 0
        END
    ), 0) as pending_profit
    FROM credit_sales cs
    JOIN sales s ON cs.sale_id = s.id
    LEFT JOIN ($sale_profit_sql) sp ON sp.sale_id = s.id
    WHERE cs.due_amount > 0
");
$stmt->execute();
$remaining_credit_profit = $stmt->fetch()['pending_profit'] ?? 0;

$adjusted_cash_profit = $cash_profit - $return_profit_loss;
$total_collected = $adjusted_cash_profit + $monthly_credit_payment_profit;
$net_profit = $total_collected - $monthly_expenses;

// ============ PRODUCT MANAGEMENT DATA ============
// Fetch products for management table
$products_for_table = $pdo->query("
    SELECT p.*, 
           COALESCE(SUM(sb.remaining_quantity), 0) as total_stock,
           COUNT(DISTINCT sb.id) as batch_count,
           MIN(sb.invoice_rate) as min_price,
           MAX(sb.invoice_rate) as max_price,
           MIN(COALESCE(sb.retail_rate, sb.invoice_rate)) as min_retail_price,
           MAX(COALESCE(sb.retail_rate, sb.invoice_rate)) as max_retail_price
    FROM products p
    LEFT JOIN stock_batches sb ON p.id = sb.product_id
    GROUP BY p.id
    ORDER BY p.created_at DESC
    LIMIT 8
")->fetchAll();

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

// Calculate product summary metrics
$total_products_count = $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
$total_stock_units = $pdo->query("SELECT COALESCE(SUM(remaining_quantity), 0) FROM stock_batches")->fetchColumn();
$total_stock_value = $pdo->query("SELECT COALESCE(SUM(remaining_quantity * invoice_rate), 0) FROM stock_batches")->fetchColumn();

// Stock status counts
$all_products = $pdo->query("SELECT p.id, COALESCE(SUM(sb.remaining_quantity), 0) as stock FROM products p LEFT JOIN stock_batches sb ON p.id = sb.product_id GROUP BY p.id")->fetchAll();
$low_stock_count = 0;
$out_of_stock_count = 0;
foreach ($all_products as $prod) {
    if ($prod['stock'] == 0) $out_of_stock_count++;
    elseif ($prod['stock'] < 10) $low_stock_count++;
}

// Recent sales
$recent_sales = $pdo->query("
    SELECT s.*,
           (
               (SELECT COALESCE(SUM(profit), 0) FROM sale_items WHERE sale_id = s.id)
               -
               (SELECT COALESCE(SUM(((si.selling_price - (si.selling_price * si.discount_percent / 100)) - si.purchase_price) * sri.quantity), 0)
                FROM sales_return_items sri
                JOIN sale_items si ON sri.sale_item_id = si.id
                WHERE si.sale_id = s.id)
           ) as total_profit,
           EXISTS(SELECT 1 FROM credit_sales cs WHERE cs.sale_id = s.id) as is_credit_sale
    FROM sales s
    ORDER BY s.sale_date DESC 
    LIMIT 5
")->fetchAll();
?>

<style>
/* Dashboard Stats Cards */
.stat-card {
    background: white;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.08);
    transition: all 0.3s;
    position: relative;
    overflow: hidden;
}
.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 20px rgba(0,0,0,0.12);
}
.stat-card .icon {
    font-size: 45px;
    opacity: 0.2;
    position: absolute;
    right: 20px;
    bottom: 20px;
}
.stat-card h3 {
    margin: 0;
    font-size: 32px;
    font-weight: bold;
    color: #b62c0e;
}
.stat-card .label {
    color: #666;
    margin-top: 10px;
    font-size: 14px;
}
.profit-positive { color: #28a745; font-weight: bold; }
.profit-negative { color: #dc3545; }
.profit-analysis-table {
    font-size: 15px;
}
.profit-analysis-table th {
    font-size: 14px;
    letter-spacing: 0.2px;
}
.profit-analysis-table td {
    vertical-align: middle;
    padding: 12px 14px;
}
.profit-analysis-table td strong {
    font-weight: 700;
}
.monthly-analysis-card {
    height: 100%;
}
.monthly-analysis-card .card-body {
    display: flex;
    flex-direction: column;
}
.low-stock-list {
    flex: 1;
}
.low-stock-extra {
    display: none;
}
.low-stock-extra.show {
    display: block;
}
.btn-print {
    background: #17a2b8;
    color: white;
    padding: 4px 8px;
    border-radius: 5px;
    font-size: 12px;
}
.btn-print:hover {
    background: #138496;
    color: white;
}

/* Product Management Component Styles */
.product-summary-cards {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-bottom: 28px;
    margin-top: 20px;
}
.product-summary-card {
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
.product-summary-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 12px 24px rgba(0,0,0,0.08);
}
.product-summary-info h3 {
    font-size: 32px;
    font-weight: 700;
    margin: 0 0 6px 0;
    color: #1a1a2e;
}
.product-summary-info p {
    font-size: 13px;
    color: #718096;
    margin: 0;
}
.product-summary-icon {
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
.icon-alert { background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%); color: #dc2626; }

/* Products Table */
.products-table-container {
    background: white;
    border-radius: 16px;
    overflow-x: auto;
    border: 1px solid #edf2f7;
    margin-top: 20px;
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
    padding: 14px 16px;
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
.product-brand-model {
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
.quantity-high { color: #10b981; }
.quantity-medium { color: #f59e0b; }
.quantity-low { color: #ef4444; }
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
.status-in-stock { background: #e8fbe8; color: #2e7d32; }
.status-low-stock { background: #fff8e1; color: #f57c00; }
.status-out-stock { background: #ffe8e8; color: #c62828; }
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
.btn-view { background: #e8f4ff; color: #2196f3; }
.btn-view:hover { background: #d4e8ff; transform: scale(1.05); }
.btn-edit { background: #fff3e0; color: #ff9800; }
.btn-edit:hover { background: #ffe0b2; transform: scale(1.05); }
.btn-stock { background: #dcfce7; color: #16a34a; }
.btn-stock:hover { background: #bbf7d0; transform: scale(1.05); }
.view-all-link {
    text-align: right;
    padding: 12px 16px;
    border-top: 1px solid #edf2f7;
    background: white;
}
.view-all-link a {
    color: #b62c0e;
    text-decoration: none;
    font-weight: 500;
}
.view-all-link a:hover {
    text-decoration: underline;
}
.dashboard-section-title {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 28px 0 16px;
    color: #1f2937;
}
.dashboard-section-title:first-of-type {
    margin-top: 0;
}
.dashboard-section-title::after {
    content: "";
    flex: 1;
    height: 1px;
    background: linear-gradient(90deg, rgba(182, 44, 14, 0.55), rgba(182, 44, 14, 0.08), transparent);
}
.dashboard-section-title .section-icon {
    width: 38px;
    height: 38px;
    border-radius: 8px;
    background: rgba(182, 44, 14, 0.1);
    color: #b62c0e;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 17px;
    flex: 0 0 38px;
}
.dashboard-section-title h4 {
    margin: 0;
    font-size: 18px;
    font-weight: 700;
    color: #b62c0e;
}
.dashboard-section-title small {
    display: block;
    color: #6b7280;
    margin-top: 2px;
}
</style>

<div class="container-fluid">
    <div class="dashboard-section-title">
        <span class="section-icon"><i class="fas fa-cash-register"></i></span>
        <div>
            <h4>Sales Overview</h4>
            <small>Cash sales and pending customer credit</small>
        </div>
    </div>

    <!-- Stats Row - 4 Cards -->
    <div class="row">
        <div class="col-md-3">
            <div class="stat-card">
                <i class="fas fa-money-bill-wave icon"></i>
                <h3>₨ <?php echo number_format($today_sales); ?></h3>
                <div class="label">Today's Cash Sales</div>
                <div class="small-text"><?php echo $today_count; ?> transactions</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <i class="fas fa-calendar-week icon"></i>
                <h3>₨ <?php echo number_format($weekly_sales); ?></h3>
                <div class="label">Weekly Cash Sales</div>
                <div class="small-text"><?php echo $weekly_count; ?> transactions</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <i class="fas fa-calendar-alt icon"></i>
                <h3>₨ <?php echo number_format($monthly_sales); ?></h3>
                <div class="label">Monthly Cash Sales</div>
                <div class="small-text"><?php echo $monthly_count; ?> transactions</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <i class="fas fa-credit-card icon"></i>
                <h3>₨ <?php echo number_format($total_due); ?></h3>
                <div class="label">Total Credit Due</div>
                <div class="small-text">Pending from customers</div>
            </div>
        </div>
    </div>

    <div class="dashboard-section-title">
        <span class="section-icon"><i class="fas fa-chart-line"></i></span>
        <div>
            <h4>Profit & Returns</h4>
            <small>Returns, realized profit, margin, and credit invoice count</small>
        </div>
    </div>

    <!-- Returns & Summary Row -->
    <div class="row">
        <div class="col-md-3">
            <div class="stat-card" style="border-left: 4px solid #ffc107;">
                <i class="fas fa-undo-alt icon"></i>
                <h3 class="text-warning">₨ <?php echo number_format($monthly_returns); ?></h3>
                <div class="label">Sales Returns (This Month)</div>
                <div class="small-text">Refunded to customers</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <i class="fas fa-chart-line icon"></i>
                <h3 class="<?php echo $net_profit >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                    ₨ <?php echo number_format($net_profit); ?>
                </h3>
                <div class="label">Net Profit (Realized)</div>
                <div class="small-text">After returns & expenses</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <i class="fas fa-percent icon"></i>
                <h3><?php echo $net_total_sales > 0 ? number_format(($net_profit / $net_total_sales) * 100, 1) : 0; ?>%</h3>
                <div class="label">Profit Margin</div>
                <div class="small-text">On net sales</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <i class="fas fa-shopping-cart icon"></i>
                <h3><?php echo number_format($monthly_credit_count); ?></h3>
                <div class="label">Credit Invoices</div>
                <div class="small-text">This month</div>
            </div>
        </div>
    </div>

    <div class="dashboard-section-title">
        <span class="section-icon"><i class="fas fa-credit-card"></i></span>
        <div>
            <h4>Credit Summary</h4>
            <small>Monthly credit sales, received payments, and net sales</small>
        </div>
    </div>

    <!-- Credit Summary Row -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="alert alert-warning text-center">
                <strong>📋 Credit Sales (This Month)</strong><br>
                ₨ <?php echo number_format($monthly_credit_sales, 2); ?> 
                (<?php echo $monthly_credit_count; ?> invoices)
                <br><small>Profit: ₨ <?php echo number_format($total_credit_profit, 2); ?></small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="alert alert-success text-center">
                <strong>💰 Payments Received</strong><br>
                ₨ <?php echo number_format($monthly_credit_payments, 2); ?>
                <br><small>Profit portion: â‚¨ <?php echo number_format($monthly_credit_payment_profit, 2); ?></small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="alert alert-info text-center">
                <strong>📊 Net Sales (After Returns)</strong><br>
                ₨ <?php echo number_format($net_total_sales, 2); ?>
                <br><small>Cash: ₨ <?php echo number_format($net_cash_sales, 2); ?> | Credit: ₨ <?php echo number_format($monthly_credit_sales, 2); ?></small>
            </div>
        </div>
    </div>

    <div class="dashboard-section-title">
        <span class="section-icon"><i class="fas fa-chart-bar"></i></span>
        <div>
            <h4>Monthly Analysis</h4>
            <small>Profit analysis and low-stock alerts for <?php echo date('F Y'); ?></small>
        </div>
    </div>

    <!-- Monthly Performance -->
    <div class="row mt-3 align-items-stretch">
        <div class="col-md-6 mb-3">
            <div class="card monthly-analysis-card">
                <div class="card-header bg-white">
                    <h5><i class="fas fa-chart-bar"></i> Profit Analysis - <?php echo date('F Y'); ?></h5>
                </div>
                <div class="card-body">
                    <?php
                    // In the profit table, credit payments contribute only their profit portion.
                    $monthly_credit_payments = $monthly_credit_payment_profit;
                    ?>
                    <table class="table table-bordered profit-analysis-table">
                        <tr style="background-color: #b62c0e; color: white;">
                            <th>Description</th>
                            <th class="text-end">Amount (₨)</th>
                         </tr>
                        <tr style="background-color: #d4edda;">
                            <td><strong>💰 Cash Sales Profit</strong></td>
                            <td class="text-end text-success"><strong>₨ <?php echo number_format($cash_profit, 2); ?></strong></td>
                        </tr>
                        <tr style="background-color: #fff3cd;">
                            <td><strong>🔄 Sales Return Loss</strong></td>
                            <td class="text-end text-warning"><strong>- ₨ <?php echo number_format($return_profit_loss, 2); ?></strong></td>
                        </tr>
                        <tr style="background-color: #d1ecf1;">
                            <td><strong>💵 Credit Payments Received</strong></td>
                            <td class="text-end text-info"><strong>+ ₨ <?php echo number_format($monthly_credit_payments, 2); ?></strong></td>
                        </tr>
                        <tr style="background-color: #f8d7da;">
                            <td><strong>📉 Expenses</strong></td>
                            <td class="text-end text-danger"><strong>- ₨ <?php echo number_format($monthly_expenses, 2); ?></strong></td>
                        </tr>
                        <tr style="background-color: <?php echo $net_profit >= 0 ? '#d1e7dd' : '#f8d7da'; ?>;">
                            <td><strong>🎯 Net Profit</strong></td>
                            <td class="text-end"><strong class="<?php echo $net_profit >= 0 ? 'profit-positive' : 'profit-negative'; ?>">₨ <?php echo number_format($net_profit, 2); ?></strong></td>
                        </tr>
                        <tr>
                            <td><strong>⏳ Pending Profit</strong></td>
                            <td class="text-end"><span class="badge bg-warning">₨ <?php echo number_format($remaining_credit_profit, 2); ?></span></td>
                        </tr>
                    </table>
                    
                    <?php if($monthly_returns > 0): ?>
                    <div class="alert alert-warning mt-3">
                        <strong><i class="fas fa-undo-alt"></i> Returns Summary:</strong><br>
                        Total Returns Value: ₨ <?php echo number_format($monthly_returns, 2); ?><br>
                        Profit Lost due to Returns: ₨ <?php echo number_format($return_profit_loss, 2); ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="col-md-6 mb-3">
            <div class="card monthly-analysis-card">
                <div class="card-header bg-white">
                    <h5><i class="fas fa-exclamation-triangle"></i> Low Stock Alert</h5>
                </div>
                <div class="card-body">
                    <?php 
                    $low_stock_items = $pdo->query("
                        SELECT p.id, p.product_name, COALESCE(SUM(sb.remaining_quantity), 0) as total_stock 
                        FROM products p 
                        LEFT JOIN stock_batches sb ON p.id = sb.product_id 
                        GROUP BY p.id 
                        HAVING total_stock < 10
                        ORDER BY total_stock ASC 
                    ")->fetchAll();
                    $visible_low_stock_items = array_slice($low_stock_items, 0, 5);
                    $extra_low_stock_count = max(0, count($low_stock_items) - 5);
                    ?>
                    <?php if(count($low_stock_items) > 0): ?>
                        <div class="low-stock-list">
                            <?php foreach($low_stock_items as $index => $stock): ?>
                                <div class="alert <?php echo $stock['total_stock'] == 0 ? 'alert-danger' : 'alert-warning'; ?> mb-2 <?php echo $index >= 5 ? 'low-stock-extra' : ''; ?>">
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <div>
                                            <i class="fas fa-box"></i> <?php echo htmlspecialchars($stock['product_name']); ?>
                                        </div>
                                        <span class="badge <?php echo $stock['total_stock'] == 0 ? 'bg-danger' : 'bg-warning'; ?>">
                                            <?php echo $stock['total_stock']; ?> units left
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if($extra_low_stock_count > 0): ?>
                            <button type="button" id="toggleLowStock" class="btn btn-sm btn-outline-primary w-100 mb-2" onclick="toggleLowStockItems()">
                                View All Low Stock Products (<?php echo count($low_stock_items); ?>)
                            </button>
                        <?php endif; ?>
                        <a href="purchase.php" class="btn btn-sm btn-primary w-100 mt-auto">Purchase New Stock</a>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-check-circle text-success" style="font-size: 48px;"></i>
                            <p class="mt-3">All products have sufficient stock!</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ PRODUCT MANAGEMENT COMPONENT ============ -->
    
    <div class="dashboard-section-title">
        <span class="section-icon"><i class="fas fa-box"></i></span>
        <div>
            <h4>Product Management</h4>
            <small>Product count, stock value, and stock status</small>
        </div>
    </div>

    <div class="d-flex justify-content-end align-items-center mb-3">
        <a href="products.php" class="btn btn-sm btn-primary" style="background: #b62c0e; border: none;">
            <i class="fas fa-plus"></i> Manage All Products
        </a>
    </div>
    
    <!-- Summary Cards Row -->
    <div class="product-summary-cards">
        <div class="product-summary-card">
            <div class="product-summary-info">
                <h3><?php echo number_format($total_products_count); ?></h3>
                <p>Total Products</p>
            </div>
            <div class="product-summary-icon icon-products">
                <i class="fas fa-boxes"></i>
            </div>
        </div>
        <div class="product-summary-card">
            <div class="product-summary-info">
                <h3><?php echo number_format($total_stock_units); ?></h3>
                <p>Total Stock Units</p>
            </div>
            <div class="product-summary-icon icon-stock">
                <i class="fas fa-cubes"></i>
            </div>
        </div>
        <div class="product-summary-card">
            <div class="product-summary-info">
                <h3>₨ <?php echo number_format($total_stock_value); ?></h3>
                <p>Stock Value</p>
            </div>
            <div class="product-summary-icon icon-value">
                <i class="fas fa-rupee-sign"></i>
            </div>
        </div>
        <div class="product-summary-card">
            <div class="product-summary-info">
                <h3><?php echo number_format($low_stock_count + $out_of_stock_count); ?></h3>
                <p>Low/Out of Stock</p>
            </div>
            <div class="product-summary-icon icon-alert">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
        </div>
    </div>
    
    <!-- Products Table -->
    <div class="products-table-container">
        <table class="products-table">
            <thead>
                <tr>
                    <th>Product Name</th>
                    <th>Model Number</th>
                    <th>Brand</th>
                    <th>Category</th>
                    <th>Quantity</th>
                    <th>Purchase Price</th>
                    <th>Retail Price</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if(count($products_for_table) > 0): ?>
                    <?php foreach($products_for_table as $product): 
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
                    <tr>
                        <td class="product-name-cell">
                            <?php echo htmlspecialchars($product['product_name']); ?>
                            <?php if($product['description']): ?>
                                <div class="product-brand-model"><?php echo htmlspecialchars(substr($product['description'], 0, 40)); ?></div>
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
                                <div class="product-brand-model">in <?php echo $product['batch_count']; ?> batches</div>
                            <?php endif; ?>
                        </td>
                        <td class="price-cell"><?php echo formatProductPriceRange($product['min_price'], $product['max_price']); ?></td>
                        <td class="price-cell"><?php echo formatProductPriceRange($product['min_retail_price'], $product['max_retail_price']); ?></td>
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
                                <a href="stock.php?product=<?php echo $product['id']; ?>" class="action-btn btn-view" title="View Stock">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <button class="action-btn btn-edit" onclick="editProduct(<?php echo $product['id']; ?>, '<?php echo addslashes($product['product_name']); ?>', '<?php echo addslashes($product['brand'] ?? ''); ?>', '<?php echo addslashes($product['model'] ?? ''); ?>', '<?php echo addslashes($product['category'] ?? ''); ?>', '<?php echo addslashes($product['description'] ?? ''); ?>')" title="Edit">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <a href="purchase.php?product_id=<?php echo $product['id']; ?>" class="action-btn btn-stock" title="Add Stock">
                                    <i class="fas fa-plus"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" class="text-center py-4">No products found</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        
        <div class="view-all-link">
            <a href="products.php">
                View All Products <i class="fas fa-arrow-right"></i>
            </a>
        </div>
    </div>

    <div class="dashboard-section-title">
        <span class="section-icon"><i class="fas fa-clock"></i></span>
        <div>
            <h4>Recent Transactions</h4>
            <small>Latest sales activity and invoice shortcuts</small>
        </div>
    </div>

    <!-- Recent Transactions -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5><i class="fas fa-clock"></i> Recent Transactions</h5>
                    <a href="sales_history.php" class="btn btn-link">View All →</a>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead class="bg-dark text-white">
                                <tr>
                                    <th>Invoice #</th>
                                    <th>Date</th>
                                    <th>Customer</th>
                                    <th>Type</th>
                                    <th>Amount</th>
                                    <th>Profit</th>
                                    <th>Print</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if(count($recent_sales) > 0): ?>
                                    <?php foreach($recent_sales as $sale): 
                                        $type_badge = !empty($sale['is_credit_sale']) ? 'warning' : 'success';
                                        $type_text = !empty($sale['is_credit_sale']) ? 'Credit Sale' : 'Cash Sale';
                                    ?>
                                    <tr>
                                        <td><?php echo $sale['invoice_no']; ?></td>
                                        <td><?php echo date('d-m-Y h:i A', strtotime($sale['sale_date'])); ?></td>
                                        <td><?php echo htmlspecialchars($sale['customer_name'] ?? 'Walk-in Customer'); ?></td>
                                        <td><span class="badge bg-<?php echo $type_badge; ?>"><?php echo $type_text; ?></span></td>
                                        <td>₨ <?php echo number_format($sale['net_amount'], 2); ?></td>
                                        <td class="<?php echo ($sale['total_profit'] ?? 0) >= 0 ? 'profit-positive' : 'text-danger'; ?>">
                                            ₨ <?php echo number_format($sale['total_profit'] ?? 0, 2); ?>
                                        </td>
                                        <td class="text-center">
                                            <a href="print_invoice.php?invoice=<?php echo $sale['invoice_no']; ?>" 
                                               target="_blank" class="btn btn-print btn-sm" title="Print Invoice">
                                                <i class="fas fa-print"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-center">No transactions recorded yet</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                         </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Edit Product Modal -->
<div class="modal fade" id="editProductModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header" style="background: #b62c0e; color: white;">
                <h5 class="modal-title"><i class="fas fa-edit"></i> Edit Product</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="products.php">
                <div class="modal-body">
                    <input type="hidden" name="product_id" id="edit_product_id">
                    <div class="mb-3">
                        <label>Product Name</label>
                        <input type="text" name="product_name" id="edit_product_name" class="form-control" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label>Brand</label>
                                <input type="text" name="brand" id="edit_brand" class="form-control">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label>Model Number</label>
                                <input type="text" name="model" id="edit_model" class="form-control">
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label>Category</label>
                        <select name="category" id="edit_category" class="form-control">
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
                    <div class="mb-3">
                        <label>Description</label>
                        <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_product" class="btn btn-primary" style="background: #b62c0e; border: none;">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editProduct(id, name, brand, model, category, description) {
    document.getElementById('edit_product_id').value = id;
    document.getElementById('edit_product_name').value = name;
    document.getElementById('edit_brand').value = brand;
    document.getElementById('edit_model').value = model;
    document.getElementById('edit_category').value = category;
    document.getElementById('edit_description').value = description;
    new bootstrap.Modal(document.getElementById('editProductModal')).show();
}

function toggleLowStockItems() {
    let hiddenItems = document.querySelectorAll('.low-stock-extra');
    let button = document.getElementById('toggleLowStock');
    let isShowing = false;

    hiddenItems.forEach(item => {
        item.classList.toggle('show');
        if (item.classList.contains('show')) {
            isShowing = true;
        }
    });

    if (button) {
        button.textContent = isShowing ? 'View Less Low Stock Products' : 'View All Low Stock Products';
    }
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
