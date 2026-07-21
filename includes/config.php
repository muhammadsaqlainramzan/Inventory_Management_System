<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = 'localhost';
$port = 3306;
$dbname = 'ismail_electronics';
$username = 'root';
$password = '';

// Company Settings
$company_name = "Ismail Electronics";
$company_address = "Main Faisalabad Road, Opposite Marzouq Bakery, Dijkot";
$owner_name = "Abdullah Naseer";
$phone = "03197838214";
$whatsapp = "03197838214";
$script_dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
$base_url = preg_replace('#/(pages|actions)$#', '', rtrim($script_dir, '/'));
if ($base_url === '/' || $base_url === '.') {
    $base_url = '';
}
$currency = "₨";

$current_script = basename($_SERVER['SCRIPT_NAME'] ?? '');
$is_public_page = in_array($current_script, ['login.php', 'logout.php'], true);

if (!$is_public_page && empty($_SESSION['logged_in'])) {
    $script_name = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if (strpos($script_name, '/actions/') !== false) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Please log in first.']);
        exit();
    }

    header('Location: ' . $base_url . '/pages/login.php');
    exit();
}

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// =============================================
// ACCOUNTING FUNCTIONS
// =============================================

// Get account balance by type
function getAccountBalance($pdo, $account_type) {
    $stmt = $pdo->prepare("SELECT balance FROM account_balances WHERE account_type = ?");
    $stmt->execute([$account_type]);
    $result = $stmt->fetch();
    return $result ? floatval($result['balance']) : 0;
}

// Get all account balances
function getAllAccountBalances($pdo) {
    $stmt = $pdo->query("SELECT * FROM account_balances");
    $balances = [];
    foreach($stmt->fetchAll() as $row) {
        $balances[$row['account_type']] = floatval($row['balance']);
    }
    return $balances;
}

// Update account balance
function updateAccountBalance($pdo, $account_type, $amount, $operation = 'add') {
    // operation: 'add' or 'subtract'
    $sign = ($operation == 'add') ? 1 : -1;
    $stmt = $pdo->prepare("UPDATE account_balances SET balance = balance + ? WHERE account_type = ?");
    $stmt->execute([$amount * $sign, $account_type]);
    
    // Get new balance
    return getAccountBalance($pdo, $account_type);
}

// Add ledger entry
function addLedgerEntry($pdo, $transaction_type, $reference_id, $reference_table, $account_type, $amount, $notes = '') {
    // Get current balance before transaction
    $current_balance = getAccountBalance($pdo, $account_type);
    
    // Calculate balance after
    if (in_array($transaction_type, ['sale', 'payment_received', 'capital_added'])) {
        $balance_after = $current_balance + $amount;
    } else {
        $balance_after = $current_balance - $amount;
    }
    
    $stmt = $pdo->prepare("INSERT INTO account_ledger 
        (transaction_type, reference_id, reference_table, account_type, amount, balance_after, notes) 
        VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$transaction_type, $reference_id, $reference_table, $account_type, $amount, $balance_after, $notes]);
    
    return $balance_after;
}

// =============================================
// PRODUCT FUNCTIONS
// =============================================

// Get product variants
function getProductVariants($pdo, $product_id = null) {
    $sql = "SELECT pv.*, p.product_name, c.name as category_name
            FROM product_variants pv
            JOIN products p ON pv.product_id = p.id
            LEFT JOIN categories c ON p.category = c.name
            WHERE pv.is_active = 1";
    
    if ($product_id) {
        $sql .= " AND pv.product_id = ?";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$product_id]);
    } else {
        $stmt = $pdo->prepare($sql);
        $stmt->execute();
    }
    
    return $stmt->fetchAll();
}

// Get available batches for FIFO
function getAvailableBatches($pdo, $variant_id) {
    $stmt = $pdo->prepare("
        SELECT sb.*, pv.brand, pv.model_number, p.product_name
        FROM stock_batches sb
        JOIN product_variants pv ON sb.variant_id = pv.id
        JOIN products p ON pv.product_id = p.id
        WHERE sb.variant_id = ? AND sb.remaining_quantity > 0
        ORDER BY sb.purchase_date ASC, sb.created_at ASC
    ");
    $stmt->execute([$variant_id]);
    return $stmt->fetchAll();
}

// =============================================
// CUSTOMER FUNCTIONS
// =============================================

// Get customer balance
function getCustomerBalance($pdo, $customer_id) {
    $stmt = $pdo->prepare("SELECT current_balance FROM customers WHERE id = ?");
    $stmt->execute([$customer_id]);
    $result = $stmt->fetch();
    return $result ? floatval($result['current_balance']) : 0;
}

// Update customer balance
function updateCustomerBalance($pdo, $customer_id, $amount, $operation = 'add') {
    // operation: 'add' (customer pays) or 'subtract' (customer takes credit)
    $sign = ($operation == 'add') ? 1 : -1;
    $stmt = $pdo->prepare("UPDATE customers SET current_balance = current_balance + ? WHERE id = ?");
    $stmt->execute([$amount * $sign, $customer_id]);
    
    return getCustomerBalance($pdo, $customer_id);
}

// =============================================
// SESSION CART FUNCTIONS
// =============================================

// Initialize cart if not exists
if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

function getCartTotal() {
    $total = 0;
    foreach ($_SESSION['cart'] as $item) {
        $total += $item['selling_price'] * $item['quantity'];
    }
    return $total;
}

function getCartCount() {
    $count = 0;
    foreach ($_SESSION['cart'] as $item) {
        $count += $item['quantity'];
    }
    return $count;
}

function clearCart() {
    $_SESSION['cart'] = [];
}

// =============================================
// HELPER FUNCTIONS
// =============================================

function formatMoney($amount) {
    return '₨ ' . number_format($amount, 2);
}

function generateInvoiceNo() {
    return 'INV-' . date('Ymd') . '-' . rand(1000, 9999);
}
?>
