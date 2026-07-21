<?php
// Redirect to dashboard
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$base_path = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$target = !empty($_SESSION['logged_in']) ? 'dashboard.php' : 'login.php';
header("Location: {$base_path}/pages/{$target}");
exit();
?>
