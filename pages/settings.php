<?php
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/header.php';
require_once dirname(__DIR__) . '/includes/sidebar.php';
?>

<div class="container-fluid">
    <div class="card">
        <div class="card-header bg-white">
            <h5 class="mb-0">Settings</h5>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <table class="table table-bordered mb-0">
                        <tbody>
                            <tr>
                                <th>Company Name</th>
                                <td><?php echo htmlspecialchars($company_name); ?></td>
                            </tr>
                            <tr>
                                <th>Owner</th>
                                <td><?php echo htmlspecialchars($owner_name); ?></td>
                            </tr>
                            <tr>
                                <th>Phone</th>
                                <td><?php echo htmlspecialchars($phone); ?></td>
                            </tr>
                            <tr>
                                <th>WhatsApp</th>
                                <td><?php echo htmlspecialchars($whatsapp); ?></td>
                            </tr>
                            <tr>
                                <th>Address</th>
                                <td><?php echo htmlspecialchars($company_address); ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="col-md-6">
                    <div class="border rounded p-3 h-100">
                        <h6 class="mb-2" style="color: rgba(182, 44, 14, 1);">Account</h6>
                        <p class="text-muted mb-3">
                            You are logged in as <strong><?php echo htmlspecialchars($_SESSION['username'] ?? 'admin'); ?></strong>.
                        </p>
                        <a href="logout.php" class="btn btn-danger" onclick="return confirm('Are you sure you want to logout?');">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
