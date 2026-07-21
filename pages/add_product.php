<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $product_name = trim($_POST['product_name']);
    $brand = trim($_POST['brand']);
    $model = trim($_POST['model']);
    $category = $_POST['category'];
    $description = $_POST['description'];
    
    // Check if product already exists
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE product_name = ? AND brand = ? AND model = ?");
    $stmt->execute([$product_name, $brand, $model]);
    $exists = $stmt->fetchColumn();
    
    if($exists > 0) {
        $error = "Product with same brand and model already exists!";
    } else {
        $stmt = $pdo->prepare("INSERT INTO products (product_name, brand, model, category, description) VALUES (?, ?, ?, ?, ?)");
        if ($stmt->execute([$product_name, $brand, $model, $category, $description])) {
            $success = "Product added successfully!";
            $product_name = $brand = $model = $category = $description = '';
        } else {
            $error = "Error adding product!";
        }
    }
}
?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header bg-white">
                    <h5><i class="fas fa-plus-circle"></i> Add New Product</h5>
                </div>
                <div class="card-body">
                    <?php if(isset($success)): ?>
                        <div class="alert alert-success"><?php echo $success; ?></div>
                    <?php endif; ?>
                    <?php if(isset($error)): ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                    <?php endif; ?>
                    
                    <form method="POST">
                        <div class="mb-3">
                            <label>Product Name *</label>
                            <input type="text" name="product_name" class="form-control" required 
                                   placeholder="e.g., LED TV, Refrigerator, AC" value="<?php echo $product_name ?? ''; ?>">
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label>Brand </label>
                                <input type="text" name="brand" class="form-control" 
                                       placeholder="e.g., Samsung, Haier, LG" value="<?php echo $brand ?? ''; ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>Model *</label>
                                <input type="text" name="model" class="form-control" required 
                                       placeholder="e.g., UA43TU7000, HRF-578TSG" value="<?php echo $model ?? ''; ?>">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label>Category</label>
                            <select name="category" class="form-control">
                                <option value="">Select Category</option>
                                <option value="LED TV" <?php echo (isset($category) && $category == 'LED TV') ? 'selected' : ''; ?>>📺 LED TV</option>
                                <option value="Refrigerator" <?php echo (isset($category) && $category == 'Refrigerator') ? 'selected' : ''; ?>>❄️ Refrigerator</option>
                                <option value="AC" <?php echo (isset($category) && $category == 'AC') ? 'selected' : ''; ?>>🌬️ Air Conditioner</option>
                                <option value="Washing Machine" <?php echo (isset($category) && $category == 'Washing Machine') ? 'selected' : ''; ?>>🧺 Washing Machine</option>
                                <option value="Mobile" <?php echo (isset($category) && $category == 'Mobile') ? 'selected' : ''; ?>>📱 Mobile Phone</option>
                                <option value="Audio" <?php echo (isset($category) && $category == 'Audio') ? 'selected' : ''; ?>>🔊 Audio System</option>
                                <option value="Other" <?php echo (isset($category) && $category == 'Other') ? 'selected' : ''; ?>>📦 Other</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label>Description (Optional)</label>
                            <textarea name="description" class="form-control" rows="3" 
                                      placeholder="Product specifications, features etc."><?php echo $description ?? ''; ?></textarea>
                        </div>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle"></i> After adding product, you can:
                            <ul class="mb-0 mt-2">
                                <li>Purchase stock with different rates</li>
                                <li>Sell products with manual price adjustment</li>
                                <li>Track profit/loss for each batch</li>
                            </ul>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Add Product
                        </button>
                        <a href="products.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Back to Products
                        </a>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>