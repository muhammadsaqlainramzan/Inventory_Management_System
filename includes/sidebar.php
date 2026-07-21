<?php
$current_page = basename($_SERVER['PHP_SELF']);
if (!isset($base_url)) {
    $base_url = '';
}

$is_active = function(array $pages) use ($current_page) {
    return in_array($current_page, $pages, true);
};
?>
<style>
.sidebar {
    background: #ffffff;
    min-height: 100vh;
    height: 100vh;
    padding: 0;
    color: #1f2937;
    position: sticky;
    top: 0;
    left: 0;
    z-index: 100;
    border-right: 1px solid #e5e7eb;
    overflow-y: auto;
    overflow-x: hidden;
    scroll-behavior: smooth;
    scrollbar-width: thin;
    scrollbar-color: rgba(182, 44, 14, 0.75) #f3f4f6;
}
.sidebar::-webkit-scrollbar {
    width: 7px;
}
.sidebar::-webkit-scrollbar-track {
    background: #f3f4f6;
}
.sidebar::-webkit-scrollbar-thumb {
    background: rgba(182, 44, 14, 0.75);
    border-radius: 999px;
}
.sidebar::-webkit-scrollbar-thumb:hover {
    background: rgba(182, 44, 14, 1);
}
.sidebar-brand {
    display: block;
    padding: 16px 14px 18px;
    text-align: center;
    border-bottom: 1px solid #edf2f7;
}
.brand-logo {
    width: 100%;
    max-width: 150px;
    height: 92px;
    object-fit: contain;
    display: block;
    margin: 0 auto 10px;
}
.brand-text strong {
    display: block;
    font-size: 15px;
    line-height: 1.2;
    color: rgba(182, 44, 14, 1);
}
.brand-text span {
    color: #6b7280;
    display: block;
    font-size: 12px;
    margin-top: 2px;
}
.sidebar-nav {
    padding: 12px 10px 24px;
}
.sidebar-link,
.sidebar-heading {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #1f2937;
    text-decoration: none;
    border-radius: 6px;
}
.sidebar-link {
    padding: 8px 10px;
    font-size: 14px;
    transition: background 0.2s, color 0.2s;
}
.sidebar-link:hover,
.sidebar-link.active {
    background: #fef0ec;
    color: #b62c0e;
}
.sidebar-heading {
    padding: 12px 10px 5px;
    font-weight: 700;
    font-size: 14px;
    color: rgba(182, 44, 14, 1);
}
.sidebar-heading.active {
    color: rgba(182, 44, 14, 1);
}
.sidebar-child {
    margin-left: 24px;
    padding: 6px 10px;
    color: #4b5563;
}
.sidebar-child .bullet {
    color: #9ca3af;
    font-size: 16px;
    line-height: 1;
}
.menu-icon {
    width: 22px;
    display: inline-flex;
    justify-content: center;
    color: inherit;
}
.menu-group {
    margin-top: 2px;
}
.main-content {
    background: #f8fafc;
    min-height: 100vh;
    padding: 20px;
}
.top-bar {
    background: #fff;
    padding: 12px 20px;
    border-radius: 8px;
    margin-bottom: 20px;
    border: 1px solid #edf2f7;
}
.top-bar h2 {
    margin: 0;
    font-size: 22px;
    color: #1f2937;
}
.user-info {
    text-align: right;
}
.user-info small {
    color: #6b7280;
    display: block;
}
.user-info strong {
    color: #b62c0e;
}
</style>

<div class="col-md-2 p-0">
    <div class="sidebar">
        <div class="sidebar-brand">
            <img class="brand-logo" src="<?php echo $base_url; ?>/assets/uploads/ismail-electronic-logo-1.png" alt="Ismail Electronics Logo">
            <div class="brand-text">
                <strong>Ismail Electronics</strong>
                <span>Inventory System</span>
            </div>
        </div>

        <nav class="sidebar-nav">
            <a class="sidebar-link <?php echo $is_active(['dashboard.php']) ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/pages/dashboard.php">
                <span class="menu-icon"><i class="fas fa-home"></i></span>
                <span>Dashboard</span>
            </a>

            <div class="menu-group">
                <div class="sidebar-heading <?php echo $is_active(['products.php', 'add_product.php']) ? 'active' : ''; ?>">
                    <span class="menu-icon"><i class="fas fa-box"></i></span>
                    <span>Products</span>
                </div>
                <a class="sidebar-link sidebar-child <?php echo $is_active(['products.php']) ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/pages/products.php">
                    <span class="bullet">&bull;</span>
                    <span>All Products</span>
                </a>
                <a class="sidebar-link sidebar-child <?php echo $is_active(['add_product.php']) ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/pages/add_product.php">
                    <span class="bullet">&bull;</span>
                    <span>Add Product</span>
                </a>
            </div>

            <div class="menu-group">
                <div class="sidebar-heading <?php echo $is_active(['purchase.php', 'purchase_history.php']) ? 'active' : ''; ?>">
                    <span class="menu-icon"><i class="fas fa-download"></i></span>
                    <span>Purchases</span>
                </div>
                <a class="sidebar-link sidebar-child <?php echo $is_active(['purchase.php']) ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/pages/purchase.php">
                    <span class="bullet">&bull;</span>
                    <span>New Purchase</span>
                </a>
                <a class="sidebar-link sidebar-child <?php echo $is_active(['purchase_history.php']) ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/pages/purchase_history.php">
                    <span class="bullet">&bull;</span>
                    <span>Purchase History</span>
                </a>
            </div>

            <div class="menu-group">
                <div class="sidebar-heading <?php echo $is_active(['sales.php', 'sales_history.php', 'credit_sales.php', 'sales_return.php']) ? 'active' : ''; ?>">
                    <span class="menu-icon"><i class="fas fa-shopping-cart"></i></span>
                    <span>Sales</span>
                </div>
                <a class="sidebar-link sidebar-child <?php echo $is_active(['sales.php']) ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/pages/sales.php">
                    <span class="bullet">&bull;</span>
                    <span>New Sale</span>
                </a>
                <a class="sidebar-link sidebar-child <?php echo $is_active(['sales_history.php']) ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/pages/sales_history.php">
                    <span class="bullet">&bull;</span>
                    <span>Sales History</span>
                </a>
                <a class="sidebar-link sidebar-child <?php echo $is_active(['credit_sales.php']) ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/pages/credit_sales.php">
                    <span class="bullet">&bull;</span>
                    <span>Credit Sales</span>
                </a>
                <a class="sidebar-link sidebar-child <?php echo $is_active(['sales_return.php']) ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/pages/sales_return.php">
                    <span class="bullet">&bull;</span>
                    <span>Sales Return</span>
                </a>
            </div>

            <div class="menu-group">
                <div class="sidebar-heading <?php echo $is_active(['reports.php', 'expenses.php']) ? 'active' : ''; ?>">
                    <span class="menu-icon"><i class="fas fa-chart-bar"></i></span>
                    <span>Reports</span>
                </div>
                <a class="sidebar-link sidebar-child <?php echo $is_active(['reports.php']) ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/pages/reports.php">
                    <span class="bullet">&bull;</span>
                    <span>Daily Reports</span>
                </a>
                <a class="sidebar-link sidebar-child <?php echo $is_active(['expenses.php']) ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/pages/expenses.php">
                    <span class="bullet">&bull;</span>
                    <span>Expense Report</span>
                </a>
            </div>

            <a class="sidebar-link <?php echo $is_active(['settings.php']) ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/pages/settings.php">
                <span class="menu-icon"><i class="fas fa-cog"></i></span>
                <span>Settings</span>
            </a>
        </nav>
    </div>
</div>
<div class="col-md-10 p-0">
    <div class="main-content">
        <div class="top-bar d-flex justify-content-between align-items-center">
            <h2>
                <?php
                $page_titles = [
                    'dashboard.php' => 'Dashboard',
                    'products.php' => 'All Products',
                    'add_product.php' => 'Add Product',
                    'stock.php' => 'Stock Management',
                    'purchase.php' => 'New Purchase',
                    'purchase_history.php' => 'Purchase History',
                    'sales.php' => 'New Sale',
                    'sales_history.php' => 'Sales History',
                    'credit_sales.php' => 'Credit Sales',
                    'sales_return.php' => 'Sales Return',
                    'expenses.php' => 'Expense Report',
                    'reports.php' => 'Daily Reports',
                    'settings.php' => 'Settings'
                ];
                echo $page_titles[$current_page] ?? 'Dashboard';
                ?>
            </h2>
            <div class="user-info">
                <small>Welcome back,</small>
                <strong><?php echo $owner_name; ?></strong>
                <small><i class="fas fa-phone"></i> <?php echo $phone; ?></small>
            </div>
        </div>
