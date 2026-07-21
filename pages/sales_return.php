<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

// Process return
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['process_return'])) {
    try {
        $sale_id = $_POST['sale_id'];
        $return_items = json_decode($_POST['return_items'], true);
        $reason = $_POST['reason'];

        $pdo->beginTransaction();
        
        // Get sale details
        $stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ?");
        $stmt->execute([$sale_id]);
        $sale = $stmt->fetch();
        
        if(!$sale) {
            throw new Exception("Sale not found");
        }
        
        $total_return = 0;
        
        // Insert return record
        $stmt = $pdo->prepare("INSERT INTO sales_returns (original_sale_id, original_invoice_no, customer_name, customer_phone, total_return_amount, reason) 
                               VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$sale_id, $sale['invoice_no'], $sale['customer_name'], $sale['customer_phone'], 0, $reason]);
        $return_id = $pdo->lastInsertId();
        
        foreach($return_items as $item) {
            // Get sale item details
            $stmt = $pdo->prepare("SELECT si.*, p.product_name,
                                          (SELECT COALESCE(SUM(sri.quantity), 0)
                                           FROM sales_return_items sri
                                           WHERE sri.sale_item_id = si.id) as already_returned
                                   FROM sale_items si
                                   JOIN products p ON si.product_id = p.id
                                   WHERE si.id = ?");
            $stmt->execute([$item['sale_item_id']]);
            $sale_item = $stmt->fetch();
            
            if(!$sale_item) {
                throw new Exception("Sale item not found");
            }

            $return_quantity = (int)($item['quantity'] ?? 0);
            $returnable_quantity = (int)$sale_item['quantity'] - (int)$sale_item['already_returned'];

            if($return_quantity <= 0 || $return_quantity > $returnable_quantity) {
                throw new Exception("Invalid return quantity for " . $sale_item['product_name']);
            }

            $return_unit_price = $sale_item['selling_price'] - ($sale_item['selling_price'] * $sale_item['discount_percent'] / 100);
            $return_amount = $return_unit_price * $return_quantity;
            $total_return += $return_amount;
            
            // Insert return item
            $stmt = $pdo->prepare("INSERT INTO sales_return_items (return_id, sale_item_id, product_id, batch_id, quantity, return_price, total_return, reason) 
                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$return_id, $item['sale_item_id'], $sale_item['product_id'], $sale_item['batch_id'], 
                           $return_quantity, $return_unit_price, $return_amount, $item['return_reason']]);
            
            // Restore stock
            $stmt = $pdo->prepare("UPDATE stock_batches SET remaining_quantity = remaining_quantity + ? WHERE id = ?");
            $stmt->execute([$return_quantity, $sale_item['batch_id']]);
        }
        
        // Update total return amount
        $stmt = $pdo->prepare("UPDATE sales_returns SET total_return_amount = ? WHERE id = ?");
        $stmt->execute([$total_return, $return_id]);

        $pdo->commit();
        
        $success = "Sales return processed successfully! Total Return: ₨ " . number_format($total_return, 2);
        
    } catch(Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = "Error: " . $e->getMessage();
    }
}

// Get sales for return selection
$sales = $pdo->query("
    SELECT s.*, 
           (SELECT COUNT(DISTINCT product_id) FROM sale_items WHERE sale_id = s.id) as item_count
    FROM sales s 
    ORDER BY s.sale_date DESC 
    LIMIT 50
")->fetchAll();

// Get return history
$returns = $pdo->query("
    SELECT sr.*, s.invoice_no as original_invoice
    FROM sales_returns sr
    JOIN sales s ON sr.original_sale_id = s.id
    ORDER BY sr.return_date DESC
    LIMIT 20
")->fetchAll();

$total_returns = array_sum(array_column($returns, 'total_return_amount'));
?>

<style>
.return-item {
    background: #fff3cd;
    padding: 10px;
    margin-bottom: 10px;
    border-radius: 5px;
    border-left: 3px solid #ffc107;
}
.sale-item-card {
    background: #f8f9fa;
    padding: 10px;
    margin-bottom: 10px;
    border-radius: 5px;
    border-left: 3px solid #28a745;
}
.summary-card {
    background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
    color: white;
    border-radius: 10px;
    padding: 15px;
    margin-bottom: 20px;
}
.loading {
    display: none;
    position: fixed;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    background: rgba(0,0,0,0.8);
    color: white;
    padding: 20px;
    border-radius: 10px;
    z-index: 9999;
}
</style>

<div class="container-fluid">
    <h2><i class="fas fa-undo-alt"></i> Sales Return Management</h2>
    
    <!-- Summary -->
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="summary-card" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
                <small>Total Returns (All Time)</small>
                <h3>₨ <?php echo number_format($total_returns, 2); ?></h3>
                <small><?php echo count($returns); ?> returns processed</small>
            </div>
        </div>
        <div class="col-md-6">
            <div class="summary-card" style="background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);">
                <small>This Month Returns</small>
                <h3>₨ <?php 
                    $month_returns = $pdo->query("SELECT SUM(total_return_amount) as total FROM sales_returns WHERE MONTH(return_date) = MONTH(CURRENT_DATE())")->fetch()['total'] ?? 0;
                    echo number_format($month_returns, 2);
                ?></h3>
            </div>
        </div>
    </div>
    
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link active" data-bs-toggle="tab" href="#newReturn">New Return</a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-bs-toggle="tab" href="#returnHistory">Return History (<?php echo count($returns); ?>)</a>
        </li>
    </ul>
    
    <div class="tab-content">
        <!-- New Return Tab -->
        <div class="tab-pane fade show active" id="newReturn">
            <?php if(isset($success)): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            <?php if(isset($error)): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <div class="row">
                <div class="col-md-5">
                    <div class="card">
                        <div class="card-header bg-warning text-white">
                            <h5><i class="fas fa-search"></i> Select Sale Invoice</h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label>Select Invoice to Return</label>
                                <select id="sale_select" class="form-control">
                                    <option value="">-- Select Sale Invoice --</option>
                                    <?php foreach($sales as $sale): ?>
                                        <option value="<?php echo $sale['id']; ?>"
                                                data-customer="<?php echo htmlspecialchars($sale['customer_name'] ?? 'Walk-in'); ?>"
                                                data-phone="<?php echo $sale['customer_phone']; ?>"
                                                data-date="<?php echo $sale['sale_date']; ?>"
                                                data-invoice="<?php echo $sale['invoice_no']; ?>">
                                            <?php echo $sale['invoice_no']; ?> - 
                                            <?php echo htmlspecialchars($sale['customer_name'] ?? 'Walk-in'); ?> - 
                                            <?php echo date('d-m-Y', strtotime($sale['sale_date'])); ?> - 
                                            ₨ <?php echo number_format($sale['net_amount'], 2); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div id="sale_info" class="alert alert-info" style="display: none;"></div>
                            <div id="sale_items_display" style="max-height: 400px; overflow-y: auto;"></div>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-7">
                    <div class="card">
                        <div class="card-header bg-warning text-white">
                            <h5><i class="fas fa-undo-alt"></i> Items to Return</h5>
                        </div>
                        <div class="card-body">
                            <div id="return_cart" style="max-height: 350px; overflow-y: auto;"></div>
                            <div class="mb-3 mt-3">
                                <label>Return Reason (Overall)</label>
                                <textarea id="return_reason" class="form-control" rows="2" placeholder="Enter main reason for return (e.g., Defective, Customer not satisfied, Wrong item, etc.)"></textarea>
                            </div>
                            <div id="return_summary" class="alert alert-info" style="display: none;"></div>
                            <button type="button" class="btn btn-warning w-100" onclick="processReturn()">
                                <i class="fas fa-check-circle"></i> Process Return
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Return History Tab -->
        <div class="tab-pane fade" id="returnHistory">
            <div class="card">
                <div class="card-header bg-warning text-white">
                    <h5><i class="fas fa-history"></i> Return History</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover">
                            <thead class="bg-dark text-white">
                                <tr>
                                    <th>Return Date</th>
                                    <th>Original Invoice</th>
                                    <th>Customer</th>
                                    <th>Phone</th>
                                    <th>Return Amount</th>
                                    <th>Reason</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($returns as $return): ?>
                                <tr>
                                    <td><?php echo date('d-m-Y h:i A', strtotime($return['return_date'])); ?></td>
                                    <td><?php echo $return['original_invoice']; ?></td>
                                    <td><?php echo htmlspecialchars($return['customer_name'] ?? 'Walk-in'); ?></td>
                                    <td><?php echo $return['customer_phone'] ?? '-'; ?></td>
                                    <td class="text-end text-danger">₨ <?php echo number_format($return['total_return_amount'], 2); ?></td>
                                    <td><?php echo htmlspecialchars(substr($return['reason'] ?? '', 0, 50)); ?></td>
                                    <td><span class="badge bg-success">Approved</span></td>
                                    <td>
                                        <button class="btn btn-sm btn-info" onclick="viewReturnDetails(<?php echo $return['id']; ?>)">
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if(count($returns) == 0): ?>
                                    <tr>
                                        <td colspan="8" class="text-center">No returns found</td>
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

<div class="loading" id="loading">
    <i class="fas fa-spinner fa-spin"></i> Processing return...
</div>

<!-- Return Details Modal -->
<div class="modal fade" id="returnDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning text-white">
                <h5 class="modal-title">Return Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="returnDetailsContent">
                Loading...
            </div>
        </div>
    </div>
</div>

<script>
let returnItems = [];
let currentSaleItems = [];

document.getElementById('sale_select').addEventListener('change', function() {
    let saleId = this.value;
    let selected = this.options[this.selectedIndex];
    
    if(saleId) {
        // Show sale info
        document.getElementById('sale_info').style.display = 'block';
        document.getElementById('sale_info').innerHTML = `
            <strong>Invoice:</strong> ${selected.getAttribute('data-invoice')}<br>
            <strong>Customer:</strong> ${selected.getAttribute('data-customer')}<br>
            <strong>Phone:</strong> ${selected.getAttribute('data-phone') || 'N/A'}<br>
            <strong>Sale Date:</strong> ${new Date(selected.getAttribute('data-date')).toLocaleString()}
        `;
        
        // Clear previous return items
        returnItems = [];
        updateReturnCart();
        
        // Fetch sale items
        document.getElementById('sale_items_display').innerHTML = '<div class="text-center py-3"><i class="fas fa-spinner fa-spin"></i> Loading items...</div>';
        
        fetch('get_sale_items.php?sale_id=' + saleId)
            .then(response => {
                if(!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.json();
            })
            .then(data => {
                if(data.error) {
                    document.getElementById('sale_items_display').innerHTML = '<div class="alert alert-danger">' + data.error + '</div>';
                    return;
                }
                
                if(data.length === 0) {
                    document.getElementById('sale_items_display').innerHTML = '<div class="alert alert-warning">No items found in this sale</div>';
                    return;
                }
                
                currentSaleItems = data;
                let html = '<h6 class="mt-3">Select items to return:</h6>';
                data.forEach(item => {
                    let maxReturn = item.quantity;
                    let purchasePrice = item.purchase_price || 0;
                    let profitPerUnit = item.selling_price - purchasePrice;
                    
                    html += `
                        <div class="sale-item-card">
                            <div class="row">
                                <div class="col-7">
                                    <strong>${item.product_name}</strong><br>
                                    <small>Selling Price: ₨ ${parseFloat(item.selling_price).toLocaleString()}</small><br>
                                    <small class="text-muted">Purchase Price: ₨ ${parseFloat(purchasePrice).toLocaleString()}</small><br>
                                    <small>Returnable Quantity: ${item.quantity}</small><br>
                                    <small class="${profitPerUnit >= 0 ? 'text-success' : 'text-danger'}">Profit per unit: ₨ ${profitPerUnit.toLocaleString()}</small>
                                </div>
                                <div class="col-5">
                                    <input type="number" class="form-control return-qty mb-2" 
                                           data-id="${item.id}" 
                                           data-max="${maxReturn}"
                                           placeholder="Return quantity (max ${maxReturn})"
                                           style="font-size: 13px;">
                                    <input type="text" class="form-control return-reason" 
                                           data-id="${item.id}" 
                                           placeholder="Reason for this item"
                                           style="font-size: 13px;">
                                </div>
                            </div>
                        </div>
                    `;
                });
                document.getElementById('sale_items_display').innerHTML = html;
                
                // Add event listeners
                document.querySelectorAll('.return-qty').forEach(input => {
                    input.addEventListener('change', function() {
                        let id = parseInt(this.getAttribute('data-id'));
                        let qty = parseInt(this.value) || 0;
                        let max = parseInt(this.getAttribute('data-max'));
                        let reason = document.querySelector(`.return-reason[data-id="${id}"]`).value;
                        let item = currentSaleItems.find(i => i.id == id);
                        
                        if(qty > 0 && qty <= max) {
                            let existing = returnItems.find(i => i.sale_item_id == id);
                            if(existing) {
                                existing.quantity = qty;
                                existing.return_reason = reason;
                            } else {
                                returnItems.push({
                                    sale_item_id: id,
                                    product_name: item.product_name,
                                    quantity: qty,
                                    selling_price: item.selling_price,
                                    purchase_price: item.purchase_price,
                                    return_reason: reason
                                });
                            }
                        } else if(qty === 0 || qty > max) {
                            if(qty > max) {
                                alert('Maximum return quantity is ' + max);
                                this.value = '';
                            }
                            returnItems = returnItems.filter(i => i.sale_item_id != id);
                        }
                        updateReturnCart();
                    });
                });
                
                document.querySelectorAll('.return-reason').forEach(input => {
                    input.addEventListener('change', function() {
                        let id = parseInt(this.getAttribute('data-id'));
                        let reason = this.value;
                        let existing = returnItems.find(i => i.sale_item_id == id);
                        if(existing) {
                            existing.return_reason = reason;
                        }
                        updateReturnCart();
                    });
                });
            })
            .catch(error => {
                console.error('Error:', error);
                document.getElementById('sale_items_display').innerHTML = '<div class="alert alert-danger">Error loading items: ' + error.message + '</div>';
            });
    } else {
        document.getElementById('sale_info').style.display = 'none';
        document.getElementById('sale_items_display').innerHTML = '';
        returnItems = [];
        updateReturnCart();
    }
});

function updateReturnCart() {
    let html = '<h6>Items to Return:</h6>';
    let total = 0;
    
    if(returnItems.length === 0) {
        html = '<div class="text-center text-muted py-4">No items selected for return</div>';
        document.getElementById('return_summary').style.display = 'none';
    } else {
        returnItems.forEach((item, index) => {
            let itemTotal = item.selling_price * item.quantity;
            total += itemTotal;
            let profitLoss = (item.selling_price - item.purchase_price) * item.quantity;
            let profitClass = profitLoss >= 0 ? 'text-danger' : 'text-success';
            
            html += `
                <div class="return-item">
                    <div class="row">
                        <div class="col-8">
                            <strong>${item.product_name}</strong><br>
                            <small>Qty: ${item.quantity} × ₨ ${item.selling_price.toLocaleString()}</small><br>
                            <small>Reason: ${item.return_reason || 'Not specified'}</small><br>
                            <small class="${profitClass}">Profit impact: ₨ ${Math.abs(profitLoss).toLocaleString()} ${profitLoss >= 0 ? '(Loss)' : '(Profit Lost)'}</small>
                        </div>
                        <div class="col-4 text-end">
                            <strong>₨ ${itemTotal.toLocaleString()}</strong><br>
                            <button class="btn btn-sm btn-danger mt-2" onclick="removeReturnItem(${index})">
                                <i class="fas fa-trash"></i> Remove
                            </button>
                        </div>
                    </div>
                </div>
            `;
        });
        
        let profitImpact = returnItems.reduce((sum, item) => sum + ((item.selling_price - item.purchase_price) * item.quantity), 0);
        let impactClass = profitImpact >= 0 ? 'text-danger' : 'text-success';
        let impactText = profitImpact >= 0 ? 'Loss to Business' : 'Profit Forgiven';
        
        document.getElementById('return_summary').style.display = 'block';
        document.getElementById('return_summary').innerHTML = `
            <strong>Total Return Amount: ₨ ${total.toLocaleString()}</strong><br>
            <strong class="${impactClass}">${impactText}: ₨ ${Math.abs(profitImpact).toLocaleString()}</strong>
        `;
    }
    
    document.getElementById('return_cart').innerHTML = html;
}

function removeReturnItem(index) {
    returnItems.splice(index, 1);
    updateReturnCart();
    
    // Reset the input fields
    document.querySelectorAll('.return-qty').forEach(input => {
        let id = parseInt(input.getAttribute('data-id'));
        if(!returnItems.find(i => i.sale_item_id == id)) {
            input.value = '';
        }
    });
}

function processReturn() {
    if(returnItems.length === 0) {
        alert('No items selected for return. Please select items and enter quantity to return.');
        return;
    }
    
    let saleId = document.getElementById('sale_select').value;
    if(!saleId) {
        alert('Please select a sale invoice first');
        return;
    }
    
    let reason = document.getElementById('return_reason').value;
    if(!reason) {
        if(!confirm('No reason provided. Continue with return?')) {
            return;
        }
    }
    
    let totalReturn = returnItems.reduce((sum, item) => sum + (item.selling_price * item.quantity), 0);
    
    if(!confirm(`Confirm return?\n\nTotal Return Amount: ₨ ${totalReturn.toLocaleString()}\nItems: ${returnItems.length}\n\nThis action cannot be undone!`)) {
        return;
    }
    
    document.getElementById('loading').style.display = 'block';
    
    let formData = new FormData();
    formData.append('sale_id', saleId);
    formData.append('return_items', JSON.stringify(returnItems));
    formData.append('reason', reason);
    formData.append('process_return', '1');
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.text())
    .then(() => {
        document.getElementById('loading').style.display = 'none';
        alert('Return processed successfully!');
        location.reload();
    })
    .catch(error => {
        document.getElementById('loading').style.display = 'none';
        alert('Error: ' + error);
    });
}

function viewReturnDetails(returnId) {
    fetch('get_return_details.php?return_id=' + returnId)
        .then(response => response.json())
        .then(data => {
            if(data.error) {
                document.getElementById('returnDetailsContent').innerHTML = '<div class="alert alert-danger">' + data.error + '</div>';
            } else {
                let html = `
                    <table class="table table-bordered">
                        <tr><th>Return Date:</th><td>${new Date(data.return_date).toLocaleString()}</td></tr>
                        <tr><th>Original Invoice:</th><td>${data.original_invoice_no}</td></tr>
                        <tr><th>Customer:</th><td>${data.customer_name || 'Walk-in'}</td></tr>
                        <tr><th>Phone:</th><td>${data.customer_phone || '-'}</td></tr>
                        <tr><th>Total Return Amount:</th><td class="text-danger">₨ ${parseFloat(data.total_return_amount).toLocaleString()}</td></tr>
                        <tr><th>Reason:</th><td>${data.reason || '-'}</td></tr>
                    </table>
                    <h6>Returned Items:</h6>
                    <table class="table table-sm table-bordered">
                        <thead class="bg-dark text-white">
                            <tr><th>Product</th><th>Quantity</th><th>Price</th><th>Total</th><th>Reason</th></tr>
                        </thead>
                        <tbody>
                `;
                
                data.items.forEach(item => {
                    html += `<tr>
                        <td>${item.product_name}</td>
                        <td class="text-center">${item.quantity}</td>
                        <td class="text-end">₨ ${parseFloat(item.return_price).toLocaleString()}</td>
                        <td class="text-end">₨ ${parseFloat(item.total_return).toLocaleString()}</td>
                        <td>${item.reason || '-'}</td>
                    </tr>`;
                });
                
                html += `</tbody></table>`;
                document.getElementById('returnDetailsContent').innerHTML = html;
            }
            new bootstrap.Modal(document.getElementById('returnDetailsModal')).show();
        })
        .catch(error => {
            document.getElementById('returnDetailsContent').innerHTML = '<div class="alert alert-danger">Error loading details</div>';
        });
}
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
