<?php
require_once dirname(__DIR__) . '/includes/config.php';

// Password protection
$reset_key = 'ismail123';

if(isset($_POST['confirm']) && $_POST['confirm'] == 'yes') {
    if(isset($_POST['password']) && $_POST['password'] == $reset_key) {
        try {
            // Disable foreign key checks
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
            
            // Truncate all tables
            $pdo->exec("TRUNCATE TABLE sale_items");
            $pdo->exec("TRUNCATE TABLE sales");
            $pdo->exec("TRUNCATE TABLE stock_batches");
            $pdo->exec("TRUNCATE TABLE products");
            $pdo->exec("TRUNCATE TABLE expenses");
            
            // Enable foreign key checks
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
            
            // Insert sample products
            $pdo->exec("INSERT INTO `products` (`product_name`, `category`) VALUES
                ('LED 32\" Inch', 'LED TV'),
                ('LED 43\" Inch', 'LED TV'),
                ('LED 50\" Inch', 'LED TV'),
                ('Refrigerator 18 Cu Ft', 'Refrigerator'),
                ('Washing Machine', 'Washing Machine')");
            
            $success = "✅ System reset successfully! All data has been cleared.";
            
        } catch(Exception $e) {
            $error = "Error: " . $e->getMessage();
        }
    } else {
        $error = "❌ Invalid password!";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset System - Ismail Electronics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Calibri', 'Times New Roman', sans-serif;
        }
        .reset-card {
            max-width: 550px;
            width: 100%;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
        }
        .btn-danger-custom {
            background-color: #b62c0e;
            border-color: #b62c0e;
        }
        .btn-danger-custom:hover {
            background-color: #8c220b;
            border-color: #8c220b;
        }
        .warning-box {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 15px;
            border-radius: 8px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card reset-card">
            <div class="card-header bg-danger text-white text-center">
                <h3><i class="fas fa-exclamation-triangle"></i> Reset System</h3>
                <p class="mb-0">Warning: This action cannot be undone!</p>
            </div>
            <div class="card-body">
                <?php if(isset($success)): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                    </div>
                    <div class="text-center mt-3">
                        <a href="dashboard.php" class="btn btn-primary">Go to Dashboard</a>
                    </div>
                <?php elseif(isset($error)): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-times-circle"></i> <?php echo $error; ?>
                    </div>
                <?php endif; ?>
                
                <div class="warning-box mb-4">
                    <strong><i class="fas fa-info-circle"></i> This will delete:</strong>
                    <ul class="mt-2 mb-0">
                        <li>All Products</li>
                        <li>All Stock Batches</li>
                        <li>All Sales Records</li>
                        <li>All Sale Items</li>
                        <li>All Expenses</li>
                    </ul>
                </div>
                
                <div class="alert alert-info">
                    <strong><i class="fas fa-lightbulb"></i> Note:</strong> Sample products will be added after reset.
                </div>
                
                <form method="POST">
                    <div class="mb-3">
                        <label>Enter Password to Confirm:</label>
                        <input type="password" name="password" class="form-control" required placeholder="Enter reset password">
                        <small class="text-muted">Default password: ismail123</small>
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="confirm" name="confirm" value="yes" required>
                        <label class="form-check-label" for="confirm">
                            I understand that this action will permanently delete all data
                        </label>
                    </div>
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-danger btn-danger-custom">
                            <i class="fas fa-trash-alt"></i> Reset Everything
                        </button>
                        <a href="dashboard.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>
