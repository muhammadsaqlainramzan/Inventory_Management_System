<?php
require_once dirname(__DIR__) . '/includes/config.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    header('Content-Type: application/json');

    try {
        $customer_name = trim($_POST['customer_name'] ?? '');
        $customer_phone = trim($_POST['customer_phone'] ?? '');
        $payment_method = $_POST['payment_method'] ?? 'cash';
        $items = json_decode($_POST['items'] ?? '[]', true);
        $allowed_payment_methods = ['cash', 'bank', 'easypaisa', 'jazzcash', 'credit'];

        if ($customer_name === '') {
            throw new Exception('Please enter customer name.');
        }

        if (!is_array($items) || count($items) === 0) {
            throw new Exception('Cart is empty.');
        }

        if (!in_array($payment_method, $allowed_payment_methods, true)) {
            throw new Exception('Invalid payment method.');
        }

        $normalized_items = [];
        $total_amount = 0;
        $total_discount = 0;

        foreach ($items as $item) {
            $product_id = (int)($item['product_id'] ?? 0);
            $quantity = (int)($item['quantity'] ?? 0);
            $selling_price = (float)($item['selling_price'] ?? 0);
            $discount = (float)($item['discount'] ?? 0);

            if ($product_id <= 0 || $quantity <= 0 || $selling_price <= 0) {
                throw new Exception('Please check product, quantity, and selling price.');
            }

            if ($discount < 0 || $discount > 100) {
                throw new Exception('Discount must be between 0 and 100 percent.');
            }

            $line_amount = $selling_price * $quantity;
            $line_discount = $line_amount * $discount / 100;

            $total_amount += $line_amount;
            $total_discount += $line_discount;

            $normalized_items[] = [
                'product_id' => $product_id,
                'quantity' => $quantity,
                'selling_price' => $selling_price,
                'discount' => $discount
            ];
        }

        $net_amount = $total_amount - $total_discount;

        $pdo->beginTransaction();

        $invoice_no = 'INV-' . date('Ymd') . '-' . rand(1000, 9999);
        $sql = "INSERT INTO sales (invoice_no, customer_name, customer_phone, total_amount, discount, net_amount, payment_method)
                VALUES (?, ?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$invoice_no, $customer_name, $customer_phone, $total_amount, $total_discount, $net_amount, $payment_method]);
        $sale_id = $pdo->lastInsertId();
        $sale_profit_total = 0;

        $insert_item = $pdo->prepare("
            INSERT INTO sale_items
                (sale_id, product_id, batch_id, quantity, purchase_price, selling_price, discount_percent, total_price, profit)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $update_batch = $pdo->prepare("
            UPDATE stock_batches
            SET remaining_quantity = remaining_quantity - ?
            WHERE id = ? AND remaining_quantity >= ?
        ");

        foreach ($normalized_items as $item) {
            $remaining_to_sell = $item['quantity'];
            $stmt = $pdo->prepare("
                SELECT id, invoice_rate, remaining_quantity
                FROM stock_batches
                WHERE product_id = ? AND remaining_quantity > 0
                ORDER BY purchase_date ASC, created_at ASC, id ASC
                FOR UPDATE
            ");
            $stmt->execute([$item['product_id']]);
            $batches = $stmt->fetchAll();

            $available_quantity = 0;
            foreach ($batches as $batch) {
                $available_quantity += (int)$batch['remaining_quantity'];
            }

            if ($available_quantity < $item['quantity']) {
                throw new Exception("Only {$available_quantity} unit(s) are available for the selected product.");
            }

            foreach ($batches as $batch) {
                if ($remaining_to_sell <= 0) {
                    break;
                }

                $batch_remaining = (int)$batch['remaining_quantity'];
                $sell_quantity = min($remaining_to_sell, $batch_remaining);
                $purchase_price = (float)$batch['invoice_rate'];
                $effective_selling_price = $item['selling_price'] - ($item['selling_price'] * $item['discount'] / 100);
                $total_price = $effective_selling_price * $sell_quantity;
                $profit = ($effective_selling_price - $purchase_price) * $sell_quantity;
                $sale_profit_total += $profit;

                $insert_item->execute([
                    $sale_id,
                    $item['product_id'],
                    $batch['id'],
                    $sell_quantity,
                    $purchase_price,
                    $item['selling_price'],
                    $item['discount'],
                    $total_price,
                    $profit
                ]);

                $update_batch->execute([$sell_quantity, $batch['id'], $sell_quantity]);
                if ($update_batch->rowCount() === 0) {
                    throw new Exception('Stock changed while completing the sale. Please try again.');
                }

                $remaining_to_sell -= $sell_quantity;
            }
        }

        if ($payment_method === 'credit') {
            $stmt = $pdo->prepare("
                INSERT INTO credit_sales
                    (sale_id, customer_name, customer_phone, total_amount, paid_amount, due_amount, status, total_profit, payment_status, original_profit, collected_profit)
                VALUES (?, ?, ?, ?, 0, ?, 'pending', ?, 'pending', ?, 0)
            ");
            $stmt->execute([
                $sale_id,
                $customer_name,
                $customer_phone,
                $net_amount,
                $net_amount,
                $sale_profit_total,
                $sale_profit_total
            ]);
        }

        $pdo->commit();
        echo json_encode([
            'success' => true,
            'message' => 'Sale completed successfully! Invoice #: ' . $invoice_no,
            'invoice_no' => $invoice_no
        ]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

// Get all products so the sale form can show the full catalog.
$products = $pdo->query("SELECT p.id, p.product_name,
                         COALESCE(SUM(sb.remaining_quantity), 0) AS available_stock
                         FROM products p
                         LEFT JOIN stock_batches sb ON p.id = sb.product_id AND sb.remaining_quantity > 0
                         GROUP BY p.id, p.product_name
                         ORDER BY p.product_name")->fetchAll();

$products_json = json_encode(array_map(function($product) {
    return [
        'id' => $product['id'],
        'name' => $product['product_name'],
        'stock' => (int)$product['available_stock']
    ];
}, $products), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>

<style>
.cart-item {
    background: #f8f9fa;
    padding: 10px;
    margin-bottom: 10px;
    border-radius: 5px;
}

#product_dropdown {
    border: 1px solid #dee2e6;
    background-color: white;
    border-radius: 0.375rem;
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
    min-width: 100%;
}

#product_dropdown.show {
    display: block !important;
}

.product-option {
    display: block;
    padding: 0.75rem 1rem;
    color: #212529;
    text-decoration: none;
    border-bottom: 1px solid #f0f0f0;
    transition: background-color 0.15s ease-in-out;
    cursor: pointer;
}

.product-option:last-child {
    border-bottom: none;
}

.product-option:hover,
.product-option.active {
    background-color: #e7f3ff;
    color: #0c63e4;
}

.product-option small {
    font-weight: 500;
}

.product-option:focus {
    outline: none;
}
</style>

<div class="container-fluid">
    <h2>New Sale</h2>

    <div class="row">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Customer & Product Details</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label>Customer Name</label>
                        <input type="text" id="customer_name" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label>Customer Phone</label>
                        <input type="text" id="customer_phone" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label for="product_search">Select Product</label>
                        <label for="product_search" class="form-text mb-1">Start typing a product name to search.</label>
                        <div class="position-relative">
                            <div class="input-group mb-2">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                                <input type="text" id="product_search" class="form-control filter-input" placeholder="Type product name to search" aria-label="Search products" autocomplete="off" autofocus>
                            </div>
                            <div id="product_dropdown" class="dropdown-menu" style="display: none; position: absolute; top: 100%; left: 0; right: 0; max-height: 300px; overflow-y: auto; z-index: 1000;">
                                <!-- Search results will be populated here -->
                            </div>
                        </div>
                        <input type="hidden" id="selected_product_id" value="">
                        <div id="product_info" class="small text-muted mb-2">Start typing a product name to search.</div>
                    </div>
                    <div class="mb-3">
                        <label>Quantity</label>
                        <input type="number" id="quantity" class="form-control" min="1" value="1">
                    </div>
                    <div class="mb-3">
                        <label>Selling Price (Manual Adjustable)</label>
                        <input type="number" id="selling_price" class="form-control" step="0.01">
                    </div>
                    <div class="mb-3">
                        <label>Discount (%)</label>
                        <input type="number" id="discount" class="form-control" step="0.01" value="0">
                    </div>
                    <button type="button" class="btn btn-primary" onclick="addToCart()">Add Selected Products to Cart</button>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Shopping Cart</h5>
                </div>
                <div class="card-body">
                    <div id="cart_items"></div>
                    <hr>
                    <table class="table table-bordered">
                        <tr>
                            <td>Total Amount:</td>
                            <td class="text-end">&#8360; <span id="total_amount">0</span></td>
                        </tr>
                        <tr>
                            <td>Total Discount:</td>
                            <td class="text-end">&#8360; <span id="total_discount">0</span></td>
                        </tr>
                        <tr class="table-success">
                            <td><strong>Net Amount:</strong></td>
                            <td class="text-end"><strong>&#8360; <span id="net_amount">0</span></strong></td>
                        </tr>
                    </table>
                    <div class="mb-3">
                        <label>Payment Method</label>
                        <select id="payment_method" class="form-control">
                            <option value="cash">Cash</option>
                            <option value="bank">Bank</option>
                            <option value="easypaisa">EasyPaisa</option>
                            <option value="jazzcash">JazzCash</option>
                            <option value="credit">Credit</option>
                        </select>
                    </div>
                    <button type="button" class="btn btn-success btn-lg w-100" onclick="completeSale()">Complete Sale</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let cart = [];
const productsData = <?php echo $products_json; ?>;
const productByName = {};
productsData.forEach(p => {
    productByName[p.name] = p;
});

function updateSelectedProduct() {
    const name = document.getElementById('product_search').value.trim();
    const selectedProductId = document.getElementById('selected_product_id');
    const productInfo = document.getElementById('product_info');
    const product = productByName[name] || null;

    if (product) {
        selectedProductId.value = product.id;
        productInfo.textContent = product.stock > 0 ? 'Available stock: ' + product.stock : 'Product is currently out of stock.';
        productInfo.className = 'small mb-2 ' + (product.stock > 0 ? 'text-success' : 'text-danger');
    } else if (name === '') {
        selectedProductId.value = '';
        productInfo.textContent = 'Start typing a product name to search.';
        productInfo.className = 'small text-muted mb-2';
    } else {
        selectedProductId.value = '';
        productInfo.textContent = 'Please select a product from the list.';
        productInfo.className = 'small text-danger mb-2';
    }
}

function addToCart() {
    const selectedProductId = document.getElementById('selected_product_id').value;
    const productName = document.getElementById('product_search').value.trim();
    const sellingPrice = parseFloat(document.getElementById('selling_price').value);
    const discount = parseFloat(document.getElementById('discount').value) || 0;
    const quantity = parseInt(document.getElementById('quantity').value, 10);

    if (!selectedProductId) {
        alert('Please choose a product from the search list.');
        return;
    }

    if (!sellingPrice || sellingPrice <= 0) {
        alert('Please enter a valid selling price.');
        return;
    }

    if (!quantity || quantity <= 0) {
        alert('Please enter a valid quantity.');
        return;
    }

    if (discount < 0 || discount > 100) {
        alert('Discount must be between 0 and 100 percent');
        return;
    }

    const product = productByName[productName];
    if (!product) {
        alert('Please select a valid product from the list.');
        return;
    }

    if (quantity > product.stock) {
        alert('Only ' + product.stock + ' unit(s) are available for this product.');
        return;
    }

    const alreadyInCart = cart
        .filter(item => item.product_id == selectedProductId)
        .reduce((sum, item) => sum + parseInt(item.quantity, 10), 0);

    if ((alreadyInCart + quantity) > product.stock) {
        alert('Only ' + product.stock + ' unit(s) are available for this product.');
        return;
    }

    cart.push({
        product_id: selectedProductId,
        product_name: product.name,
        batch_info: 'FIFO Auto',
        selling_price: sellingPrice,
        discount: discount,
        quantity: quantity
    });

    updateCartDisplay();

    document.getElementById('product_search').value = '';
    document.getElementById('selected_product_id').value = '';
    document.getElementById('product_info').textContent = 'Start typing a product name to search.';
    document.getElementById('product_info').className = 'small text-muted mb-2';
    document.getElementById('selling_price').value = '';
    document.getElementById('discount').value = 0;
    document.getElementById('quantity').value = 1;
}

function updateCartDisplay() {
    let html = '';
    let totalAmount = 0;
    let totalDiscount = 0;

    cart.forEach((item, index) => {
        let itemTotal = item.selling_price * item.quantity;
        let itemDiscount = itemTotal * item.discount / 100;
        totalAmount += itemTotal;
        totalDiscount += itemDiscount;

        html += `
            <div class="cart-item">
                <strong>${item.product_name}</strong><br>
                Price: &#8360; ${item.selling_price} | Qty: ${item.quantity} | Discount: ${item.discount}%<br>
                <small>${item.batch_info}</small><br>
                Total: &#8360; ${(itemTotal - itemDiscount).toFixed(2)}
                <button class="btn btn-sm btn-danger float-end" onclick="removeFromCart(${index})">Remove</button>
            </div>
        `;
    });

    document.getElementById('cart_items').innerHTML = html;
    document.getElementById('total_amount').innerText = totalAmount.toFixed(2);
    document.getElementById('total_discount').innerText = totalDiscount.toFixed(2);
    document.getElementById('net_amount').innerText = (totalAmount - totalDiscount).toFixed(2);
}

function removeFromCart(index) {
    cart.splice(index, 1);
    updateCartDisplay();
}

function completeSale() {
    if(cart.length === 0) {
        alert('Cart is empty!');
        return;
    }

    let customerName = document.getElementById('customer_name').value;
    let customerPhone = document.getElementById('customer_phone').value;
    let paymentMethod = document.getElementById('payment_method').value;

    if(!customerName) {
        alert('Please enter customer name');
        return;
    }

    let formData = new FormData();
    formData.append('customer_name', customerName);
    formData.append('customer_phone', customerPhone);
    formData.append('payment_method', paymentMethod);
    formData.append('items', JSON.stringify(cart));

    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if(data.success) {
            alert(data.message);
            location.reload();
        } else {
            alert(data.error || 'Sale could not be completed.');
        }
    })
    .catch(error => {
        alert('Error completing sale: ' + error.message);
    });
}

let currentHighlightedIndex = -1;

function filterAndShowProducts() {
    const searchInput = document.getElementById('product_search').value.trim().toLowerCase();
    const dropdown = document.getElementById('product_dropdown');
    const productInfo = document.getElementById('product_info');

    if (searchInput === '') {
        dropdown.style.display = 'none';
        productInfo.textContent = 'Start typing a product name to search.';
        productInfo.className = 'small text-muted mb-2';
        document.getElementById('selected_product_id').value = '';
        return;
    }

    // Filter products based on search input
    const filteredProducts = productsData.filter(product =>
        product.name.toLowerCase().includes(searchInput)
    );

    if (filteredProducts.length === 0) {
        dropdown.style.display = 'none';
        productInfo.textContent = 'No products found.';
        productInfo.className = 'small text-danger mb-2';
        document.getElementById('selected_product_id').value = '';
        return;
    }

    // Build dropdown HTML
    let dropdownHTML = '';
    filteredProducts.forEach((product, index) => {
        const isOutOfStock = product.stock <= 0;
        dropdownHTML += `
            <a href="#" class="dropdown-item product-option" data-index="${index}" data-id="${product.id}" data-name="${product.name}" data-stock="${product.stock}">
                <div class="d-flex justify-content-between align-items-center">
                    <span>${product.name}</span>
                    <small class="${isOutOfStock ? 'text-danger' : 'text-success'}">
                        Stock: ${product.stock}
                    </small>
                </div>
            </a>
        `;
    });

    dropdown.innerHTML = dropdownHTML;
    dropdown.style.display = 'block';
    currentHighlightedIndex = -1;

    // Add click handlers to dropdown items
    document.querySelectorAll('.product-option').forEach(option => {
        option.addEventListener('click', function(e) {
            e.preventDefault();
            selectProductFromDropdown(this);
        });
    });
}

function selectProductFromDropdown(element) {
    const productId = element.getAttribute('data-id');
    const productName = element.getAttribute('data-name');
    const productStock = parseInt(element.getAttribute('data-stock'));

    document.getElementById('product_search').value = productName;
    document.getElementById('selected_product_id').value = productId;
    document.getElementById('product_dropdown').style.display = 'none';

    const productInfo = document.getElementById('product_info');
    if (productStock > 0) {
        productInfo.textContent = 'Available stock: ' + productStock;
        productInfo.className = 'small mb-2 text-success';
    } else {
        productInfo.textContent = 'Product is currently out of stock.';
        productInfo.className = 'small mb-2 text-danger';
    }

    currentHighlightedIndex = -1;
}

function highlightOption(index) {
    const options = document.querySelectorAll('.product-option');
    options.forEach((option, i) => {
        if (i === index) {
            option.classList.add('active');
            option.scrollIntoView({ block: 'nearest' });
        } else {
            option.classList.remove('active');
        }
    });
}

document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('product_search');
    
    if (searchInput) {
        searchInput.focus();
        
        // Show dropdown on focus if there's text
        searchInput.addEventListener('focus', function() {
            if (this.value.trim() !== '') {
                filterAndShowProducts();
            }
        });
        
        // Filter and show products on input
        searchInput.addEventListener('input', filterAndShowProducts);
        
        // Handle keyboard navigation
        searchInput.addEventListener('keydown', function(e) {
            const dropdown = document.getElementById('product_dropdown');
            const options = document.querySelectorAll('.product-option');
            const optionCount = options.length;

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (dropdown.style.display !== 'none' && optionCount > 0) {
                    currentHighlightedIndex = Math.min(currentHighlightedIndex + 1, optionCount - 1);
                    highlightOption(currentHighlightedIndex);
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (dropdown.style.display !== 'none' && optionCount > 0) {
                    currentHighlightedIndex = Math.max(currentHighlightedIndex - 1, 0);
                    highlightOption(currentHighlightedIndex);
                }
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (currentHighlightedIndex >= 0 && options[currentHighlightedIndex]) {
                    selectProductFromDropdown(options[currentHighlightedIndex]);
                } else if (this.value.trim() !== '') {
                    // If no option highlighted but there's text, try to select first matching product
                    const searchText = this.value.trim().toLowerCase();
                    const firstMatch = productsData.find(p => p.name.toLowerCase() === searchText);
                    if (firstMatch) {
                        document.getElementById('selected_product_id').value = firstMatch.id;
                        const productInfo = document.getElementById('product_info');
                        if (firstMatch.stock > 0) {
                            productInfo.textContent = 'Available stock: ' + firstMatch.stock;
                            productInfo.className = 'small mb-2 text-success';
                        } else {
                            productInfo.textContent = 'Product is currently out of stock.';
                            productInfo.className = 'small mb-2 text-danger';
                        }
                        dropdown.style.display = 'none';
                    }
                }
            } else if (e.key === 'Escape') {
                dropdown.style.display = 'none';
                currentHighlightedIndex = -1;
            }
        });
        
        // Close dropdown when clicking outside
        document.addEventListener('click', function(e) {
            const dropdown = document.getElementById('product_dropdown');
            const search = document.getElementById('product_search');
            if (!e.target.closest('.input-group') && !e.target.closest('#product_dropdown')) {
                dropdown.style.display = 'none';
            }
        });
    }
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
