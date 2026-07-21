<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

// Get filter parameters
$filter_date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$filter_date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$filter_customer = isset($_GET['customer']) ? $_GET['customer'] : '';
$filter_payment = isset($_GET['payment']) ? $_GET['payment'] : '';

// Build query with filters
$query = "
    SELECT s.*, 
           (SELECT COUNT(DISTINCT product_id) FROM sale_items WHERE sale_id = s.id) as item_count,
           (
               (SELECT COALESCE(SUM(profit), 0) FROM sale_items WHERE sale_id = s.id)
               -
               (SELECT COALESCE(SUM(((si.selling_price - (si.selling_price * si.discount_percent / 100)) - si.purchase_price) * sri.quantity), 0)
                FROM sales_return_items sri
                JOIN sale_items si ON sri.sale_item_id = si.id
                WHERE si.sale_id = s.id)
           ) as profit,
           (SELECT COALESCE(SUM(total_return_amount), 0) FROM sales_returns WHERE original_sale_id = s.id) as return_amount
    FROM sales s 
    WHERE 1=1
";

$params = [];

if(!empty($filter_date_from)) {
    $query .= " AND DATE(s.sale_date) >= ?";
    $params[] = $filter_date_from;
}

if(!empty($filter_date_to)) {
    $query .= " AND DATE(s.sale_date) <= ?";
    $params[] = $filter_date_to;
}

if(!empty($filter_customer)) {
    $query .= " AND s.customer_name LIKE ?";
    $params[] = "%$filter_customer%";
}

if(!empty($filter_payment)) {
    $query .= " AND s.payment_method = ?";
    $params[] = $filter_payment;
}

$query .= " ORDER BY s.sale_date DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$sales = $stmt->fetchAll();

// Calculate totals
$total_sales = 0;
$total_discount = 0;
$total_net = 0;
$total_profit = 0;
$total_returns = 0;

foreach($sales as $sale) {
    $total_sales += $sale['total_amount'];
    $total_discount += $sale['discount'];
    $total_net += $sale['net_amount'];
    $total_profit += $sale['profit'];
    $total_returns += $sale['return_amount'];
}

// Net Sales after returns
$net_sales_after_returns = $total_net - $total_returns;
$profit_margin = $net_sales_after_returns > 0 ? ($total_profit / $net_sales_after_returns) * 100 : 0;
?>

<style>
.summary-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 20px;
}
.summary-card h3 {
    margin: 0;
    font-size: 24px;
}
.summary-card small {
    opacity: 0.8;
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
.profit-positive {
    color: #28a745;
    font-weight: bold;
}
.profit-negative {
    color: #dc3545;
    font-weight: bold;
}
.return-badge {
    background-color: #ffc107;
    color: #333;
    padding: 2px 8px;
    border-radius: 20px;
    font-size: 11px;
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
</style>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-receipt"></i> Sales History</h2>
        <div>
            <button onclick="window.print()" class="btn btn-secondary">
                <i class="fas fa-print"></i> Print Report
            </button>
            <a href="sales.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> New Sale
            </a>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="summary-card" style="background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);">
                <small>Total Sales (Gross)</small>
                <h3>₨ <?php echo number_format($total_sales, 2); ?></h3>
                <small><?php echo count($sales); ?> transactions</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="summary-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
                <small>Total Discount</small>
                <h3>₨ <?php echo number_format($total_discount, 2); ?></h3>
                <small>Avg: <?php echo count($sales) > 0 ? number_format($total_discount / count($sales), 2) : 0; ?></small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="summary-card" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);">
                <small>Net Sales</small>
                <h3>₨ <?php echo number_format($total_net, 2); ?></h3>
                <small>After discount</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="summary-card" style="background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);">
                <small>Total Returns</small>
                <h3 class="text-warning">₨ <?php echo number_format($total_returns, 2); ?></h3>
                <small>Returned items value</small>
            </div>
        </div>
    </div>

    <!-- Second Row - Net Profit -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="summary-card" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                <small>Net Sales (After Returns)</small>
                <h3>₨ <?php echo number_format($net_sales_after_returns, 2); ?></h3>
                <small><?php echo count($sales); ?> transactions</small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="summary-card" style="background: linear-gradient(135deg, #28a745 0%, #20c997 100%);">
                <small>Total Profit</small>
                <h3>₨ <?php echo number_format($total_profit, 2); ?></h3>
                <small>From all sales</small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="summary-card" style="background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);">
                <small>Profit Margin</small>
                <h3><?php echo number_format($profit_margin, 2); ?>%</h3>
                <small>Net Profit / Net Sales</small>
            </div>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="filter-box">
        <form method="GET" class="row g-3">
            <div class="col-md-2">
                <label>Date From</label>
                <input type="date" name="date_from" class="form-control" value="<?php echo $filter_date_from; ?>">
            </div>
            <div class="col-md-2">
                <label>Date To</label>
                <input type="date" name="date_to" class="form-control" value="<?php echo $filter_date_to; ?>">
            </div>
            <div class="col-md-3">
                <label>Customer Name</label>
                <input type="text" name="customer" class="form-control" placeholder="Search customer..." value="<?php echo htmlspecialchars($filter_customer); ?>">
            </div>
            <div class="col-md-2">
                <label>Payment Method</label>
                <select name="payment" class="form-control">
                    <option value="">All</option>
                    <option value="cash" <?php echo $filter_payment == 'cash' ? 'selected' : ''; ?>>Cash</option>
                    <option value="bank" <?php echo $filter_payment == 'bank' ? 'selected' : ''; ?>>Bank</option>
                    <option value="easypaisa" <?php echo $filter_payment == 'easypaisa' ? 'selected' : ''; ?>>EasyPaisa</option>
                    <option value="jazzcash" <?php echo $filter_payment == 'jazzcash' ? 'selected' : ''; ?>>JazzCash</option>
                    <option value="credit" <?php echo $filter_payment == 'credit' ? 'selected' : ''; ?>>Credit</option>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fas fa-filter"></i> Apply Filters
                </button>
                <a href="sales_history.php" class="btn btn-secondary w-100 ms-2">
                    <i class="fas fa-undo"></i> Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Sales Records Table -->
    <div class="card">
        <div class="card-header bg-white">
            <h5>Sales Records (<?php echo count($sales); ?> transactions)</h5>
        </div>
        <div class="card-body">
            <?php if(count($sales) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Date & Time</th>
                                <th>Invoice #</th>
                                <th>Customer</th>
                                <th>Phone</th>
                                <th>Items</th>
                                <th>Total Amount</th>
                                <th>Discount</th>
                                <th>Net Amount</th>
                                <th>Returns</th>
                                <th>Net After Returns</th>
                                <th>Profit</th>
                                <th>Margin</th>
                                <th>Payment</th>
                                <th>Print</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $counter = 1;
                            foreach($sales as $sale):
                                $net_after_returns = $sale['net_amount'] - $sale['return_amount'];
                                $margin = $net_after_returns > 0 ? ($sale['profit'] / $net_after_returns) * 100 : 0;
                                $has_return = $sale['return_amount'] > 0;
                            ?>
                            <tr <?php echo $has_return ? 'style="background-color: #fff3cd;"' : ''; ?>>
                                <td><?php echo $counter++; ?></td>
                                <td><?php echo date('d-m-Y h:i A', strtotime($sale['sale_date'])); ?></td>
                                <td><strong><?php echo $sale['invoice_no']; ?></strong></td>
                                <td><?php echo htmlspecialchars($sale['customer_name'] ?? 'Walk-in Customer'); ?></td>
                                <td><?php echo $sale['customer_phone'] ?? '-'; ?></td>
                                <td class="text-center"><?php echo $sale['item_count']; ?></td>
                                <td class="text-end">₨ <?php echo number_format($sale['total_amount'], 2); ?></td>
                                <td class="text-end">₨ <?php echo number_format($sale['discount'], 2); ?></td>
                                <td class="text-end">₨ <?php echo number_format($sale['net_amount'], 2); ?></td>
                                <td class="text-end text-warning">
                                    <?php if($sale['return_amount'] > 0): ?>
                                        <span class="return-badge">- ₨ <?php echo number_format($sale['return_amount'], 2); ?></span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <strong>₨ <?php echo number_format($net_after_returns, 2); ?></strong>
                                    <?php if($has_return): ?>
                                        <br><small class="text-muted">After return</small>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end <?php echo $sale['profit'] >= 0 ? 'profit-positive' : 'profit-negative'; ?>">
                                    ₨ <?php echo number_format($sale['profit'], 2); ?>
                                    <?php if($has_return): ?>
                                        <br><small class="text-muted">(Adjusted)</small>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?php echo $margin >= 0 ? 'bg-success' : 'bg-danger'; ?>">
                                        <?php echo number_format($margin, 1); ?>%
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-info">
                                        <?php echo ucfirst($sale['payment_method']); ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <a href="print_invoice.php?invoice=<?php echo $sale['invoice_no']; ?>" 
                                       target="_blank" class="btn btn-print btn-sm" title="Print Invoice">
                                        <i class="fas fa-print"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="bg-light">
                            <tr>
                                <th colspan="6" class="text-end">TOTALS:</th>
                                <th class="text-end">₨ <?php echo number_format($total_sales, 2); ?></th>
                                <th class="text-end">₨ <?php echo number_format($total_discount, 2); ?></th>
                                <th class="text-end">₨ <?php echo number_format($total_net, 2); ?></th>
                                <th class="text-end text-warning">₨ <?php echo number_format($total_returns, 2); ?></th>
                                <th class="text-end">₨ <?php echo number_format($net_sales_after_returns, 2); ?></th>
                                <th class="text-end">₨ <?php echo number_format($total_profit, 2); ?></th>
                                <th class="text-center"><?php echo number_format($profit_margin, 1); ?>%</th>
                                <th colspan="2"></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                
                <!-- Payment Method Breakdown -->
                <div class="row mt-4">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header bg-white">
                                <h6>Payment Method Breakdown</h6>
                            </div>
                            <div class="card-body">
                                <table class="table table-sm">
                                    <thead>
                                        <tr><th>Payment Method</th><th class="text-end">Transactions</th><th class="text-end">Total Amount</th><th class="text-end">Percentage</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $payment_summary = [];
                                        foreach($sales as $sale) {
                                            $method = $sale['payment_method'];
                                            if(!isset($payment_summary[$method])) {
                                                $payment_summary[$method] = ['count' => 0, 'amount' => 0];
                                            }
                                            $payment_summary[$method]['count']++;
                                            $payment_summary[$method]['amount'] += $sale['net_amount'];
                                        }
                                        foreach($payment_summary as $method => $data):
                                            $percentage = $total_net > 0 ? ($data['amount'] / $total_net) * 100 : 0;
                                        ?>
                                        <tr>
                                            <td><?php echo ucfirst($method); ?></td>
                                            <td class="text-end"><?php echo $data['count']; ?></td>
                                            <td class="text-end">₨ <?php echo number_format($data['amount'], 2); ?></td>
                                            <td class="text-end"><?php echo number_format($percentage, 1); ?>%</td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header bg-white">
                                <h6>Top Customers</h6>
                            </div>
                            <div class="card-body">
                                <table class="table table-sm">
                                    <thead>
                                        <tr><th>Customer</th><th class="text-end">Purchases</th><th class="text-end">Total Spent</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $customer_summary = [];
                                        foreach($sales as $sale) {
                                            $customer = $sale['customer_name'] ?? 'Walk-in Customer';
                                            if(!isset($customer_summary[$customer])) {
                                                $customer_summary[$customer] = ['count' => 0, 'amount' => 0];
                                            }
                                            $customer_summary[$customer]['count']++;
                                            $customer_summary[$customer]['amount'] += $sale['net_amount'];
                                        }
                                        arsort($customer_summary);
                                        $top_customers = array_slice($customer_summary, 0, 5);
                                        foreach($top_customers as $customer => $data):
                                        ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars(substr($customer, 0, 25)); ?></td>
                                            <td class="text-end"><?php echo $data['count']; ?> times</td>
                                            <td class="text-end">₨ <?php echo number_format($data['amount'], 2); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                
            <?php else: ?>
                <div class="alert alert-info text-center">
                    <i class="fas fa-info-circle fa-2x"></i>
                    <h5 class="mt-2">No sales records found!</h5>
                    <p>Click "New Sale" to make your first sale.</p>
                    <a href="sales.php" class="btn btn-primary">New Sale</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<style media="print">
    .sidebar, .top-bar, .filter-box, .btn, .summary-card, .btn-print {
        display: none !important;
    }
    .col-md-2, .col-md-10 {
        width: 100% !important;
    }
    .main-content {
        padding: 0 !important;
    }
    .card {
        box-shadow: none !important;
        border: 1px solid #ddd !important;
    }
    .table th {
        background-color: #b62c0e !important;
        color: white !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .return-badge {
        background-color: #ffc107 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
