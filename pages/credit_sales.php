<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

// Handle payment submission (Convert Credit to Cash)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_payment'])) {
    $sale_id = $_POST['sale_id'];
    $invoice_no = $_POST['invoice_no'];
    $amount = $_POST['amount'];
    $payment_method = $_POST['payment_method'];
    
    try {
        $pdo->beginTransaction();
        
        // Get the current sale details
        $stmt = $pdo->prepare("SELECT s.*, cs.id as credit_sale_id, cs.due_amount, cs.total_profit as credit_profit
                               FROM sales s 
                               JOIN credit_sales cs ON s.id = cs.sale_id 
                               WHERE s.id = ?");
        $stmt->execute([$sale_id]);
        $sale = $stmt->fetch();
        
        if(!$sale) {
            throw new Exception("Sale not found");
        }
        
        $new_due = $sale['due_amount'] - $amount;
        
        // Insert payment record in credit_payments
        $stmt = $pdo->prepare("INSERT INTO credit_payments (credit_sale_id, amount, payment_method, payment_date, notes)
                               VALUES (?, ?, ?, NOW(), ?)");
        $stmt->execute([$sale['credit_sale_id'], $amount, $payment_method, 'Payment received for invoice ' . $invoice_no]);
        
        // Update due amount in credit_sales
        $stmt = $pdo->prepare("UPDATE credit_sales
                               SET paid_amount = paid_amount + ?,
                                   due_amount = ?,
                                   status = CASE WHEN ? <= 0 THEN 'paid' ELSE 'partial' END,
                                   payment_status = CASE WHEN ? <= 0 THEN 'paid' ELSE 'partial' END
                               WHERE sale_id = ?");
        $stmt->execute([$amount, $new_due, $new_due, $new_due, $sale_id]);
        
        // If full payment received, convert to cash sale
        if($new_due <= 0) {
            // Update sales table - change from credit to cash
            $stmt = $pdo->prepare("UPDATE sales SET payment_method = ? WHERE id = ?");
            $stmt->execute([$payment_method, $sale_id]);
            
            // Also update credit_sales to mark as fully paid
            $stmt = $pdo->prepare("UPDATE credit_sales SET due_amount = 0, status = 'paid', payment_status = 'paid' WHERE sale_id = ?");
            $stmt->execute([$sale_id]);
            
            $message = "✅ Credit sale fully paid and converted to CASH SALE!";
            $message_type = "success";
        } else {
            // Partial payment - still credit but with updated due
            $message = "💰 Payment of ₨ " . number_format($amount, 2) . " received. Remaining due: ₨ " . number_format($new_due, 2);
            $message_type = "info";
        }
        
        $pdo->commit();
        
        // Set session message
        $_SESSION['payment_message'] = $message;
        $_SESSION['payment_message_type'] = $message_type;
        
    } catch(Exception $e) {
        $pdo->rollBack();
        $_SESSION['payment_message'] = "Error: " . $e->getMessage();
        $_SESSION['payment_message_type'] = "danger";
    }
    
    // Redirect to refresh the page
    header("Location: credit_sales.php");
    exit();
}

// Handle bulk payment conversion
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_convert'])) {
    $sale_ids = $_POST['sale_ids'] ?? [];
    $payment_method = $_POST['bulk_payment_method'];
    
    if(count($sale_ids) > 0) {
        try {
            $pdo->beginTransaction();
            $total_amount = 0;
            
            foreach($sale_ids as $sale_id) {
                // Get sale details
                $stmt = $pdo->prepare("SELECT s.*, cs.id as credit_sale_id, cs.due_amount
                                       FROM sales s 
                                       JOIN credit_sales cs ON s.id = cs.sale_id 
                                       WHERE s.id = ?");
                $stmt->execute([$sale_id]);
                $sale = $stmt->fetch();
                
                if($sale && $sale['due_amount'] > 0) {
                    $amount = $sale['due_amount'];
                    $total_amount += $amount;
                    
                    // Insert payment record
                    $stmt = $pdo->prepare("INSERT INTO credit_payments (credit_sale_id, amount, payment_method, payment_date, notes)
                                           VALUES (?, ?, ?, NOW(), ?)");
                    $stmt->execute([$sale['credit_sale_id'], $amount, $payment_method, 'Bulk payment for invoice ' . $sale['invoice_no']]);
                    
                    // Update credit_sales
                    $stmt = $pdo->prepare("UPDATE credit_sales SET paid_amount = paid_amount + ?, due_amount = 0, status = 'paid', payment_status = 'paid' WHERE sale_id = ?");
                    $stmt->execute([$amount, $sale_id]);
                    
                    // Convert to cash sale
                    $stmt = $pdo->prepare("UPDATE sales SET payment_method = ? WHERE id = ?");
                    $stmt->execute([$payment_method, $sale_id]);
                }
            }
            
            $pdo->commit();
            $_SESSION['payment_message'] = "✅ " . count($sale_ids) . " credit sales converted to cash! Total amount: ₨ " . number_format($total_amount, 2);
            $_SESSION['payment_message_type'] = "success";
        } catch(Exception $e) {
            $pdo->rollBack();
            $_SESSION['payment_message'] = "Error: " . $e->getMessage();
            $_SESSION['payment_message_type'] = "danger";
        }
        
        header("Location: credit_sales.php");
        exit();
    }
}

// Display messages
if(isset($_SESSION['payment_message'])) {
    echo '<div class="alert alert-' . $_SESSION['payment_message_type'] . ' alert-dismissible fade show m-3" role="alert">
            ' . $_SESSION['payment_message'] . '
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
          </div>';
    unset($_SESSION['payment_message']);
    unset($_SESSION['payment_message_type']);
}

// Get filter parameters
$month_filter = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
$search = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'all';

// Build query for credit sales (including partial payments)
$query = "
    SELECT s.*, 
           cs.due_amount,
           COALESCE(NULLIF(cs.total_profit, 0), (SELECT COALESCE(SUM(profit), 0) FROM sale_items WHERE sale_id = s.id)) as credit_profit,
           cs.status as credit_status,
           (SELECT COALESCE(SUM(profit), 0) FROM sale_items WHERE sale_id = s.id) as total_profit,
           (SELECT COALESCE(SUM(amount), 0) FROM credit_payments WHERE credit_sale_id = cs.id) as amount_paid
    FROM sales s 
    JOIN credit_sales cs ON s.id = cs.sale_id
    WHERE 1=1
";

if($month_filter != 'all') {
    $query .= " AND DATE_FORMAT(s.sale_date, '%Y-%m') = '" . $month_filter . "'";
}
if($search) {
    $query .= " AND (s.invoice_no LIKE '%$search%' OR s.customer_name LIKE '%$search%')";
}
if($status_filter == 'pending') {
    $query .= " AND cs.due_amount > 0";
} elseif($status_filter == 'partial') {
    $query .= " AND cs.due_amount > 0 AND cs.due_amount < s.net_amount";
} elseif($status_filter == 'paid') {
    $query .= " AND cs.due_amount = 0";
}

$query .= " ORDER BY s.sale_date DESC";
$credit_sales = $pdo->query($query)->fetchAll();

// Calculate totals
$total_credit_amount = 0;
$total_paid = 0;
$total_due = 0;
$total_credit_profit = 0;
$total_collected_profit = 0;

foreach($credit_sales as $sale) {
    $total_credit_amount += $sale['net_amount'];
    $total_paid += ($sale['amount_paid'] ?? 0);
    $total_due += $sale['due_amount'];
    $total_credit_profit += ($sale['credit_profit'] ?? 0);
    $profit_ratio = $sale['net_amount'] > 0 ? (($sale['credit_profit'] ?? 0) / $sale['net_amount']) : 0;
    $total_collected_profit += min(($sale['credit_profit'] ?? 0), ($sale['amount_paid'] ?? 0) * $profit_ratio);
}
$remaining_profit = $total_credit_profit - $total_collected_profit;
?>

<style>
.credit-card {
    background: white;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 20px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    transition: transform 0.2s;
}
.credit-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 4px 10px rgba(0,0,0,0.15);
}
.payment-modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.5);
    z-index: 9999;
}
.payment-modal-content {
    background: white;
    width: 90%;
    max-width: 450px;
    margin: 50px auto;
    padding: 25px;
    border-radius: 10px;
    animation: slideDown 0.3s ease;
}
@keyframes slideDown {
    from {
        transform: translateY(-50px);
        opacity: 0;
    }
    to {
        transform: translateY(0);
        opacity: 1;
    }
}
.select-checkbox {
    width: 20px;
    height: 20px;
    cursor: pointer;
}
.bulk-actions {
    display: none;
    background: #f8f9fa;
    padding: 10px;
    border-radius: 5px;
    margin-bottom: 15px;
}
</style>

<div class="container-fluid">
    <h4 class="mb-3"><i class="fas fa-hand-holding-usd"></i> Credit Sales Management</h4>
    
    <!-- Summary Cards -->
    <div class="row">
        <div class="col-md-3">
            <div class="credit-card text-center">
                <i class="fas fa-shopping-cart fa-2x text-warning"></i>
                <h5 class="mt-2">Total Credit Sales</h5>
                <h3 class="text-warning">₨ <?php echo number_format($total_credit_amount, 2); ?></h3>
                <small><?php echo count($credit_sales); ?> invoices</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="credit-card text-center">
                <i class="fas fa-money-bill-wave fa-2x text-success"></i>
                <h5 class="mt-2">Payments Received</h5>
                <h3 class="text-success">₨ <?php echo number_format($total_paid, 2); ?></h3>
                <small>Converted to cash</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="credit-card text-center">
                <i class="fas fa-clock fa-2x text-danger"></i>
                <h5 class="mt-2">Pending Due</h5>
                <h3 class="text-danger">₨ <?php echo number_format($total_due, 2); ?></h3>
                <small>Awaiting payment</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="credit-card text-center">
                <i class="fas fa-chart-line fa-2x text-info"></i>
                <h5 class="mt-2">Credit Profit</h5>
                <h3 class="text-info">₨ <?php echo number_format($total_credit_profit, 2); ?></h3>
                <small>Collected: ₨ <?php echo number_format($total_collected_profit, 2); ?></small>
                <br><small>Pending: ₨ <?php echo number_format($remaining_profit, 2); ?></small>
            </div>
        </div>
    </div>
    
    <!-- Filters -->
    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Select Month</label>
                    <input type="month" name="month" class="form-control" value="<?php echo $month_filter; ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-control">
                        <option value="all" <?php echo $status_filter == 'all' ? 'selected' : ''; ?>>All Credit Sales</option>
                        <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending (Full Due)</option>
                        <option value="partial" <?php echo $status_filter == 'partial' ? 'selected' : ''; ?>>Partial Payment</option>
                        <option value="paid" <?php echo $status_filter == 'paid' ? 'selected' : ''; ?>>Fully Paid</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Search</label>
                    <input type="text" name="search" class="form-control" placeholder="Invoice or Customer" value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label><br>
                    <button type="submit" class="btn btn-primary">Filter</button>
                    <a href="credit_sales.php" class="btn btn-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Bulk Actions -->
    <div id="bulkActions" class="bulk-actions">
        <div class="row align-items-center">
            <div class="col-md-6">
                <strong><span id="selectedCount">0</span> credit sales selected</strong>
            </div>
            <div class="col-md-6 text-end">
                <select id="bulkPaymentMethod" class="form-control d-inline-block w-auto">
                    <option value="cash">Cash</option>
                    <option value="bank">Bank Transfer</option>
                    <option value="jazzcash">JazzCash</option>
                    <option value="easypaisa">EasyPaisa</option>
                </select>
                <button onclick="bulkConvertToCash()" class="btn btn-success">
                    <i class="fas fa-exchange-alt"></i> Convert to Cash Sale
                </button>
                <button onclick="clearSelection()" class="btn btn-secondary">Clear</button>
            </div>
        </div>
    </div>
    
    <!-- Credit Sales Table -->
    <div class="card">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h5><i class="fas fa-list"></i> Credit Sales List</h5>
            <div>
                <input type="checkbox" id="selectAll" onchange="toggleSelectAll()"> 
                <label for="selectAll" class="mb-0">Select All</label>
            </div>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover">
                    <thead class="bg-dark text-white">
                        <tr>
                            <th width="30">Select</th>
                            <th>Invoice #</th>
                            <th>Date</th>
                            <th>Customer</th>
                            <th>Total Amount</th>
                            <th>Profit</th>
                            <th>Paid</th>
                            <th>Due</th>
                            <th>Status</th>
                            <th width="150">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(count($credit_sales) > 0): ?>
                            <?php foreach($credit_sales as $sale): 
                                $paid = $sale['amount_paid'] ?? 0;
                                $due = $sale['due_amount'];
                                $status = $due == 0 ? 'Fully Paid' : ($due < $sale['net_amount'] ? 'Partial' : 'Pending');
                                $status_class = $due == 0 ? 'success' : ($due < $sale['net_amount'] ? 'warning' : 'danger');
                                $progress_percent = $sale['net_amount'] > 0 ? ($paid / $sale['net_amount']) * 100 : 0;
                            ?>
                            <tr id="row_<?php echo $sale['id']; ?>">
                                <td class="text-center">
                                    <?php if($due > 0): ?>
                                        <input type="checkbox" class="sale-checkbox" value="<?php echo $sale['id']; ?>" onchange="updateSelectedCount()">
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $sale['invoice_no']; ?></td>
                                <td><?php echo date('d-m-Y', strtotime($sale['sale_date'])); ?></td>
                                <td><?php echo htmlspecialchars($sale['customer_name'] ?? 'Walk-in Customer'); ?></td>
                                <td>₨ <?php echo number_format($sale['net_amount'], 2); ?></td>
                                <td><span class="text-info">₨ <?php echo number_format($sale['credit_profit'] ?? 0, 2); ?></span></td>
                                <td><span class="text-success">₨ <?php echo number_format($paid, 2); ?></span></td>
                                <td><span class="text-danger">₨ <?php echo number_format($due, 2); ?></span></td>
                                <td>
                                    <span class="badge bg-<?php echo $status_class; ?>"><?php echo $status; ?></span>
                                    <?php if($due > 0 && $due < $sale['net_amount']): ?>
                                        <div class="progress mt-1" style="height: 5px;">
                                            <div class="progress-bar bg-success" style="width: <?php echo $progress_percent; ?>%"></div>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if($due > 0): ?>
                                        <button class="btn btn-sm btn-primary mb-1 w-100" onclick="openPaymentModal(<?php echo $sale['id']; ?>, '<?php echo $sale['invoice_no']; ?>', <?php echo $due; ?>)">
                                            <i class="fas fa-money-bill"></i> Receive Payment
                                        </button>
                                        <?php if($due <= $sale['net_amount']): ?>
                                            <button class="btn btn-sm btn-success w-100" onclick="fullPayment(<?php echo $sale['id']; ?>, '<?php echo $sale['invoice_no']; ?>', <?php echo $due; ?>)">
                                                <i class="fas fa-check-circle"></i> Full Payment & Convert
                                            </button>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="badge bg-success p-2">
                                            <i class="fas fa-check"></i> Converted to Cash
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10" class="text-center py-4">
                                    <i class="fas fa-inbox fa-3x text-muted"></i>
                                    <p class="mt-2">No credit sales found</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Payment Modal -->
<div id="paymentModal" class="payment-modal">
    <div class="payment-modal-content">
        <h4 class="mb-3"><i class="fas fa-money-bill-wave"></i> Receive Payment</h4>
        <form method="POST" id="paymentForm">
            <input type="hidden" name="sale_id" id="sale_id">
            <input type="hidden" name="invoice_no" id="invoice_no">
            
            <div class="mb-3">
                <label class="form-label">Invoice Number</label>
                <input type="text" id="display_invoice" class="form-control" readonly>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Due Amount</label>
                <input type="text" id="display_due" class="form-control" readonly>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Amount to Receive *</label>
                <input type="number" name="amount" id="amount" class="form-control" step="0.01" required>
                <small id="max_amount" class="text-muted"></small>
            </div>
            
            <div class="mb-3">
                <label class="form-label">Payment Method *</label>
                <select name="payment_method" id="payment_method" class="form-control" required>
                    <option value="">Select Payment Method</option>
                    <option value="cash">💵 Cash</option>
                    <option value="bank">🏦 Bank Transfer</option>
                    <option value="jazzcash">📱 JazzCash</option>
                    <option value="easypaisa">📱 EasyPaisa</option>
                </select>
            </div>
            
            <div class="alert alert-info">
                <small>💡 Note: After full payment, this sale will be automatically converted to CASH SALE.</small>
            </div>
            
            <button type="submit" name="add_payment" class="btn btn-success w-100">
                <i class="fas fa-exchange-alt"></i> Receive & Convert to Cash
            </button>
            <button type="button" class="btn btn-secondary w-100 mt-2" onclick="closePaymentModal()">Cancel</button>
        </form>
    </div>
</div>

<!-- Bulk Convert Form -->
<form id="bulkConvertForm" method="POST" style="display: none;">
    <input type="hidden" name="bulk_convert" value="1">
    <input type="hidden" name="sale_ids" id="bulk_sale_ids">
    <input type="hidden" name="bulk_payment_method" id="bulk_payment_method">
</form>

<script>
let currentDue = 0;

function openPaymentModal(saleId, invoiceNo, dueAmount) {
    currentDue = dueAmount;
    document.getElementById('sale_id').value = saleId;
    document.getElementById('invoice_no').value = invoiceNo;
    document.getElementById('display_invoice').value = invoiceNo;
    document.getElementById('display_due').value = '₨ ' + dueAmount.toFixed(2);
    document.getElementById('amount').value = dueAmount;
    document.getElementById('amount').max = dueAmount;
    document.getElementById('max_amount').innerHTML = 'Maximum amount: ₨ ' + dueAmount.toFixed(2);
    document.getElementById('paymentModal').style.display = 'block';
}

function fullPayment(saleId, invoiceNo, dueAmount) {
    if(confirm('Are you sure you want to receive full payment of ₨ ' + dueAmount.toFixed(2) + ' and convert this to CASH SALE?')) {
        document.getElementById('sale_id').value = saleId;
        document.getElementById('invoice_no').value = invoiceNo;
        document.getElementById('amount').value = dueAmount;
        document.getElementById('payment_method').value = 'cash';
        document.getElementById('paymentForm').submit();
    }
}

function closePaymentModal() {
    document.getElementById('paymentModal').style.display = 'none';
}

function toggleSelectAll() {
    const checkboxes = document.querySelectorAll('.sale-checkbox');
    const selectAll = document.getElementById('selectAll');
    checkboxes.forEach(cb => {
        cb.checked = selectAll.checked;
    });
    updateSelectedCount();
}

function updateSelectedCount() {
    const checkboxes = document.querySelectorAll('.sale-checkbox:checked');
    const count = checkboxes.length;
    document.getElementById('selectedCount').innerText = count;
    document.getElementById('bulkActions').style.display = count > 0 ? 'block' : 'none';
}

function clearSelection() {
    const checkboxes = document.querySelectorAll('.sale-checkbox');
    checkboxes.forEach(cb => cb.checked = false);
    document.getElementById('selectAll').checked = false;
    updateSelectedCount();
}

function bulkConvertToCash() {
    const checkboxes = document.querySelectorAll('.sale-checkbox:checked');
    if(checkboxes.length === 0) {
        alert('Please select at least one credit sale');
        return;
    }
    
    const paymentMethod = document.getElementById('bulkPaymentMethod').value;
    if(!paymentMethod) {
        alert('Please select a payment method');
        return;
    }
    
    const saleIds = Array.from(checkboxes).map(cb => cb.value);
    const totalDue = saleIds.reduce((sum, id) => {
        const row = document.getElementById('row_' + id);
        if(row) {
            const dueCell = row.querySelector('td:nth-child(8)');
            if(dueCell) {
                const dueText = dueCell.innerText.replace('₨', '').replace(',', '').trim();
                const due = parseFloat(dueText);
                return sum + (isNaN(due) ? 0 : due);
            }
        }
        return sum;
    }, 0);
    
    if(confirm(`Are you sure you want to convert ${saleIds.length} credit sale(s) to CASH?\nTotal amount to receive: ₨ ${totalDue.toFixed(2)}\nPayment Method: ${paymentMethod.toUpperCase()}`)) {
        document.getElementById('bulk_sale_ids').value = JSON.stringify(saleIds);
        document.getElementById('bulk_payment_method').value = paymentMethod;
        document.getElementById('bulkConvertForm').submit();
    }
}

// Close modal when clicking outside
window.onclick = function(event) {
    if (event.target == document.getElementById('paymentModal')) {
        closePaymentModal();
    }
}

// Validate amount on input
document.getElementById('amount')?.addEventListener('input', function() {
    let value = parseFloat(this.value);
    if(value > currentDue) {
        this.value = currentDue;
        alert('Amount cannot exceed due amount!');
    }
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
