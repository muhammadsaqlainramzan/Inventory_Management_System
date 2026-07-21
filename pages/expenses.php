<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_expense'])) {
    $expense_category = $_POST['expense_category'];
    $description = $_POST['description'];
    $amount = $_POST['amount'];
    $expense_date = $_POST['expense_date'];
    $payment_method = $_POST['payment_method'];
    
    $sql = "INSERT INTO expenses (expense_category, description, amount, expense_date, payment_method) 
            VALUES (?, ?, ?, ?, ?)";
    $stmt = $pdo->prepare($sql);
    
    if ($stmt->execute([$expense_category, $description, $amount, $expense_date, $payment_method])) {
        $success = "Expense added successfully!";
    } else {
        $error = "Error adding expense!";
    }
}

// Delete expense
if(isset($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM expenses WHERE id = ?");
    if($stmt->execute([$_GET['delete']])) {
        $success = "Expense deleted successfully!";
    }
}

// Get filter
$filter_month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$filter_category = isset($_GET['category']) ? $_GET['category'] : '';

// Build query
$query = "SELECT * FROM expenses WHERE DATE_FORMAT(expense_date, '%Y-%m') = ?";
$params = [$filter_month];

if(!empty($filter_category)) {
    $query .= " AND expense_category = ?";
    $params[] = $filter_category;
}

$query .= " ORDER BY expense_date DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$expenses = $stmt->fetchAll();

// Calculate totals
$total_expenses = array_sum(array_column($expenses, 'amount'));

// Get monthly comparison
$last_month = date('Y-m', strtotime($filter_month . '-01 -1 month'));
$stmt = $pdo->prepare("SELECT SUM(amount) as total FROM expenses WHERE DATE_FORMAT(expense_date, '%Y-%m') = ?");
$stmt->execute([$last_month]);
$last_month_expenses = $stmt->fetch()['total'] ?? 0;

// Get category wise totals
$stmt = $pdo->prepare("SELECT expense_category, SUM(amount) as total, COUNT(*) as count 
                       FROM expenses 
                       WHERE DATE_FORMAT(expense_date, '%Y-%m') = ? 
                       GROUP BY expense_category 
                       ORDER BY total DESC");
$stmt->execute([$filter_month]);
$category_totals = $stmt->fetchAll();

// Get unique categories for filter
$categories = $pdo->query("SELECT DISTINCT expense_category FROM expenses ORDER BY expense_category")->fetchAll();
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
.category-badge {
    background: #b62c0e;
    color: white;
    padding: 5px 10px;
    border-radius: 5px;
    font-size: 12px;
}
</style>

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-money-bill-wave"></i> Expense Management</h2>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
            <i class="fas fa-plus"></i> Add Expense
        </button>
    </div>
    
    <!-- Summary Cards -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="summary-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
                <small>This Month Expenses</small>
                <h3>₨ <?php echo number_format($total_expenses, 2); ?></h3>
                <small><?php echo date('F Y', strtotime($filter_month)); ?></small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="summary-card" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);">
                <small>Last Month Expenses</small>
                <h3>₨ <?php echo number_format($last_month_expenses, 2); ?></h3>
                <?php 
                $change = $last_month_expenses > 0 ? (($total_expenses - $last_month_expenses) / $last_month_expenses) * 100 : 0;
                $change_class = $change > 0 ? 'text-warning' : 'text-success';
                ?>
                <small class="<?php echo $change_class; ?>">
                    <?php echo $change > 0 ? '+' : ''; ?><?php echo number_format($change, 1); ?>% vs last month
                </small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="summary-card" style="background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);">
                <small>Total Transactions</small>
                <h3><?php echo count($expenses); ?></h3>
                <small>expenses recorded</small>
            </div>
        </div>
    </div>
    
    <!-- Filter Section -->
    <div class="filter-box">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <label>Select Month</label>
                <input type="month" name="month" class="form-control" value="<?php echo $filter_month; ?>">
            </div>
            <div class="col-md-3">
                <label>Filter by Category</label>
                <select name="category" class="form-control">
                    <option value="">All Categories</option>
                    <?php foreach($categories as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat['expense_category']); ?>" <?php echo $filter_category == $cat['expense_category'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cat['expense_category']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6 d-flex align-items-end">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i> Apply Filters
                </button>
                <a href="expenses.php" class="btn btn-secondary ms-2">
                    <i class="fas fa-undo"></i> Reset
                </a>
            </div>
        </form>
    </div>
    
    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header bg-white">
                    <h5>Expenses - <?php echo date('F Y', strtotime($filter_month)); ?></h5>
                </div>
                <div class="card-body">
                    <?php if(count($expenses) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover">
                                <thead class="bg-dark text-white">
                                    <tr>
                                        <th>Date</th>
                                        <th>Category</th>
                                        <th>Description</th>
                                        <th>Amount</th>
                                        <th>Payment</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach($expenses as $expense): ?>
                                    <tr>
                                        <td><?php echo date('d-m-Y', strtotime($expense['expense_date'])); ?></td>
                                        <td>
                                            <span class="category-badge"><?php echo $expense['expense_category']; ?></span>
                                        </td>
                                        <td><?php echo htmlspecialchars(substr($expense['description'] ?? '', 0, 50)); ?></td>
                                        <td class="text-end text-danger">₨ <?php echo number_format($expense['amount'], 2); ?></td>
                                        <td><?php echo ucfirst($expense['payment_method']); ?></td>
                                        <td>
                                            <a href="?delete=<?php echo $expense['id']; ?>&month=<?php echo $filter_month; ?>" 
                                               class="btn btn-sm btn-danger" 
                                               onclick="return confirm('Delete this expense?')">
                                                <i class="fas fa-trash"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot class="bg-light">
                                    <tr>
                                        <th colspan="3">Total</th>
                                        <th class="text-end text-danger">₨ <?php echo number_format($total_expenses, 2); ?></th>
                                        <th colspan="2"></th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info text-center">
                            <i class="fas fa-info-circle"></i> No expenses recorded for this period.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <div class="col-md-4">
            <!-- Category Breakdown -->
            <div class="card mb-3">
                <div class="card-header bg-white">
                    <h6>Expense by Category</h6>
                </div>
                <div class="card-body">
                    <?php if(count($category_totals) > 0): ?>
                        <?php foreach($category_totals as $cat): ?>
                            <div class="mb-2">
                                <div class="d-flex justify-content-between">
                                    <span><?php echo $cat['expense_category']; ?></span>
                                    <span class="text-danger">₨ <?php echo number_format($cat['total'], 2); ?></span>
                                </div>
                                <div class="progress" style="height: 5px;">
                                    <div class="progress-bar bg-danger" style="width: <?php echo ($cat['total'] / $total_expenses) * 100; ?>%"></div>
                                </div>
                                <small class="text-muted"><?php echo $cat['count']; ?> transactions</small>
                            </div>
                        <?php endforeach; ?>
                        <hr>
                        <div class="d-flex justify-content-between">
                            <strong>Total</strong>
                            <strong class="text-danger">₨ <?php echo number_format($total_expenses, 2); ?></strong>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center">No data available</p>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Expense Tips -->
            <div class="card">
                <div class="card-header bg-white">
                    <h6><i class="fas fa-lightbulb"></i> Expense Tips</h6>
                </div>
                <div class="card-body">
                    <ul class="list-unstyled">
                        <li class="mb-2">
                            <i class="fas fa-chart-line text-success"></i>
                            <small>Track expenses regularly to maintain profit margins</small>
                        </li>
                        <li class="mb-2">
                            <i class="fas fa-percent text-info"></i>
                            <small>Ideal expense ratio should be below 30% of sales</small>
                        </li>
                        <li>
                            <i class="fas fa-file-invoice text-warning"></i>
                            <small>Keep receipts for all business expenses</small>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Expense Modal -->
<div class="modal fade" id="addExpenseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header" style="background: #b62c0e; color: white;">
                <h5 class="modal-title"><i class="fas fa-plus-circle"></i> Add New Expense</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <?php if(isset($success)): ?>
                        <div class="alert alert-success"><?php echo $success; ?></div>
                    <?php endif; ?>
                    
                    <div class="mb-3">
                        <label>Expense Category</label>
                        <select name="expense_category" class="form-control" required>
                            <option value="">Select Category</option>
                            <option value="Rent">🏠 Rent</option>
                            <option value="Electricity Bill">⚡ Electricity Bill</option>
                            <option value="Staff Salary">👥 Staff Salary</option>
                            <option value="Transport">🚚 Transport</option>
                            <option value="Maintenance">🔧 Maintenance</option>
                            <option value="Marketing">📢 Marketing</option>
                            <option value="Tax">📄 Tax</option>
                            <option value="Other">📝 Other</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label>Description</label>
                        <textarea name="description" class="form-control" rows="2" placeholder="Enter details..."></textarea>
                    </div>
                    <div class="mb-3">
                        <label>Amount (₨)</label>
                        <input type="number" step="0.01" name="amount" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label>Expense Date</label>
                        <input type="date" name="expense_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="mb-3">
                        <label>Payment Method</label>
                        <select name="payment_method" class="form-control">
                            <option value="cash">Cash</option>
                            <option value="bank">Bank Transfer</option>
                            <option value="easypaisa">EasyPaisa</option>
                            <option value="jazzcash">JazzCash</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_expense" class="btn btn-primary">Add Expense</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>