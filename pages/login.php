<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$base_path = preg_replace('#/pages$#', '', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/'));
if ($base_path === '/' || $base_path === '.') {
    $base_path = '';
}

if (!empty($_SESSION['logged_in'])) {
    header('Location: dashboard.php');
    exit();
}

if (isset($_POST['login'])) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === 'admin' && $password === 'ismail123') {
        session_regenerate_id(true);
        $_SESSION['logged_in'] = true;
        $_SESSION['username'] = $username;
        header('Location: dashboard.php');
        exit();
    }

    $error = "Invalid username or password.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Ismail Electronics</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            min-height: 100vh;
            margin: 0;
            background: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Calibri', 'Times New Roman', sans-serif;
            color: #1f2937;
        }
        .login-card {
            width: min(420px, calc(100% - 32px));
            background: #fff;
            border: 1px solid #edf2f7;
            border-radius: 8px;
            box-shadow: 0 8px 30px rgba(15, 23, 42, 0.08);
            padding: 28px;
        }
        .login-logo {
            width: 150px;
            height: 92px;
            object-fit: contain;
            display: block;
            margin: 0 auto 12px;
        }
        .login-title {
            text-align: center;
            margin-bottom: 24px;
        }
        .login-title h1 {
            color: rgba(182, 44, 14, 1);
            font-size: 22px;
            font-weight: 700;
            margin: 0;
        }
        .login-title p {
            color: #6b7280;
            margin: 4px 0 0;
        }
        .btn-login {
            background: rgba(182, 44, 14, 1);
            border-color: rgba(182, 44, 14, 1);
            color: #fff;
        }
        .btn-login:hover {
            background: #8c220b;
            border-color: #8c220b;
            color: #fff;
        }
        .form-control:focus {
            border-color: rgba(182, 44, 14, 1);
            box-shadow: 0 0 0 0.2rem rgba(182, 44, 14, 0.18);
        }
    </style>
</head>
<body>
    <main class="login-card">
        <img class="login-logo" src="<?php echo $base_path; ?>/assets/uploads/ismail-electronic-logo-1.png" alt="Ismail Electronics Logo">
        <div class="login-title">
            <h1>Ismail Electronics</h1>
            <p>Inventory System</p>
        </div>

        <?php if(isset($_GET['logged_out'])): ?>
            <div class="alert alert-success">You have been logged out successfully.</div>
        <?php endif; ?>

        <?php if(isset($error)): ?>
            <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <div class="mb-3">
                <label class="form-label">Username</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                    <input type="text" name="username" class="form-control" required autofocus>
                </div>
            </div>
            <div class="mb-4">
                <label class="form-label">Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                    <input type="password" name="password" class="form-control" required>
                </div>
            </div>
            <button type="submit" name="login" class="btn btn-login w-100">
                <i class="fas fa-sign-in-alt"></i> Login
            </button>
        </form>
    </main>
</body>
</html>
