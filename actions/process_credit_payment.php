<?php
require_once dirname(__DIR__) . '/includes/config.php';

if(isset($_GET['credit_id']) && isset($_GET['amount'])) {
    $credit_id = $_GET['credit_id'];
    $amount = $_GET['amount'];
    
    try {
        $stmt = $pdo->prepare("INSERT INTO credit_payments (credit_sale_id, amount, payment_method, notes) 
                               VALUES (?, ?, 'cash', 'Quick payment')");
        $stmt->execute([$credit_id, $amount]);
        
        $stmt = $pdo->prepare("UPDATE credit_sales 
                               SET paid_amount = paid_amount + ?, 
                                   due_amount = due_amount - ?,
                                   payment_status = CASE 
                                       WHEN due_amount - ? <= 0 THEN 'paid'
                                       ELSE 'partial'
                                   END
                               WHERE id = ?");
        $stmt->execute([$amount, $amount, $amount, $credit_id]);
        
        header("Location: ../pages/credit_sales.php?success=Payment received");
        
    } catch(Exception $e) {
        header("Location: ../pages/credit_sales.php?error=" . $e->getMessage());
    }
}
?>