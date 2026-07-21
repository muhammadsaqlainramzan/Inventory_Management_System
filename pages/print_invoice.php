<?php
require_once dirname(__DIR__) . '/includes/config.php';

$invoice_no = isset($_GET['invoice']) ? $_GET['invoice'] : '';

if(empty($invoice_no)) {
    die('No invoice found');
}

// Get sale details
$stmt = $pdo->prepare("SELECT * FROM sales WHERE invoice_no = ?");
$stmt->execute([$invoice_no]);
$sale = $stmt->fetch();

if(!$sale) {
    die('Invoice not found');
}

// Get sale items
$stmt = $pdo->prepare("
    SELECT si.*, p.product_name 
    FROM sale_items si
    JOIN products p ON si.product_id = p.id
    WHERE si.sale_id = ?
");
$stmt->execute([$sale['id']]);
$items = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice - <?php echo $invoice_no; ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Courier New', 'Calibri', monospace;
            background: #e0e0e0;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px;
        }
        .invoice {
            width: 300px;
            background: white;
            padding: 15px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            font-size: 12px;
            line-height: 1.4;
        }
        .header {
            text-align: center;
            border-bottom: 1px dashed #333;
            padding-bottom: 10px;
            margin-bottom: 10px;
        }
        .logo {
            text-align: center;
            margin-bottom: 5px;
        }
        .logo img {
            max-width: 60px;
            height: auto;
        }
        .store-name {
            font-size: 16px;
            font-weight: bold;
            letter-spacing: 1px;
        }
        .store-address {
            font-size: 9px;
            color: #555;
        }
        .store-contact {
            font-size: 10px;
            font-weight: bold;
        }
        .invoice-title {
            text-align: center;
            font-weight: bold;
            font-size: 14px;
            margin: 10px 0;
            text-decoration: underline;
        }
        .customer-info {
            border: 1px solid #ddd;
            padding: 8px;
            margin: 10px 0;
            font-size: 10px;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0;
        }
        .items-table th {
            border-top: 1px dashed #333;
            border-bottom: 1px dashed #333;
            padding: 5px 0;
            text-align: left;
            font-size: 10px;
        }
        .items-table td {
            padding: 4px 0;
            font-size: 10px;
        }
        .items-table .text-end {
            text-align: right;
        }
        .items-table .text-center {
            text-align: center;
        }
        .total-section {
            margin: 10px 0;
            border-top: 1px dashed #333;
            border-bottom: 1px dashed #333;
            padding: 8px 0;
        }
        .total-row {
            display: flex;
            justify-content: space-between;
            margin: 3px 0;
        }
        .grand-total {
            font-weight: bold;
            font-size: 14px;
            margin-top: 5px;
            padding-top: 5px;
            border-top: 1px solid #333;
        }
        .payment-info {
            margin: 10px 0;
            padding: 8px;
            background: #f9f9f9;
            font-size: 10px;
        }
        .footer {
            text-align: center;
            font-size: 9px;
            margin-top: 15px;
            padding-top: 10px;
            border-top: 1px dashed #333;
        }
        .thank-you {
            text-align: center;
            font-weight: bold;
            margin: 10px 0;
            font-size: 11px;
        }
        .developer {
            text-align: center;
            font-size: 8px;
            color: #888;
            margin-top: 10px;
            padding-top: 5px;
            border-top: 1px dotted #ccc;
        }
        .print-btn {
            display: block;
            width: 200px;
            margin: 20px auto;
            padding: 10px;
            background: #b62c0e;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            text-align: center;
        }
        @media print {
            body {
                background: white;
                padding: 0;
                margin: 0;
            }
            .print-btn {
                display: none;
            }
            .invoice {
                box-shadow: none;
                padding: 0;
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div>
        <div class="invoice">
            <!-- Header with Logo and Store Info -->
            <div class="header">
                <div class="logo">
                    <img src="../assets/uploads/ismail-electronic-logo-1.png" alt="Logo" onerror="this.style.display='none'">
                </div>
                <div class="store-name">ISMAIL ELECTRONICS</div>
                <div class="store-address">Main Faisalabad Road, Opposite Marzouq Bakery, Dijkot</div>
                <div class="store-contact">📞 <?php echo $phone; ?> | WhatsApp: <?php echo $whatsapp; ?></div>
            </div>
            
            <!-- Invoice Title -->
            <div class="invoice-title">
                SALES INVOICE
            </div>
            
            <!-- Invoice Details -->
            <div style="margin: 5px 0;">
                <div style="display: flex; justify-content: space-between;">
                    <span>Invoice #: <?php echo $sale['invoice_no']; ?></span>
                    <span>Date: <?php echo date('d-m-Y h:i A', strtotime($sale['sale_date'])); ?></span>
                </div>
            </div>
            
            <!-- Customer Info -->
            <div class="customer-info">
                <div><strong>Customer:</strong> <?php echo htmlspecialchars($sale['customer_name'] ?? 'Walk-in Customer'); ?></div>
                <div><strong>Phone:</strong> <?php echo $sale['customer_phone'] ?? '-'; ?></div>
            </div>
            
            <!-- Items Table -->
            <table class="items-table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th class="text-center">Qty</th>
                        <th class="text-end">Price</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    foreach($items as $item):
                        $item_total = $item['selling_price'] * $item['quantity'];
                        $item_discount = $item_total * $item['discount_percent'] / 100;
                        $net_total = $item_total - $item_discount;
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                        <td class="text-center"><?php echo $item['quantity']; ?></td>
                        <td class="text-end">₨ <?php echo number_format($item['selling_price'], 0); ?></td>
                        <td class="text-end">₨ <?php echo number_format($net_total, 0); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <!-- Total Section -->
            <div class="total-section">
                <div class="total-row">
                    <span>Sub Total:</span>
                    <span>₨ <?php echo number_format($sale['total_amount'], 0); ?></span>
                </div>
                <?php if($sale['discount'] > 0): ?>
                <div class="total-row">
                    <span>Discount:</span>
                    <span>₨ <?php echo number_format($sale['discount'], 0); ?></span>
                </div>
                <?php endif; ?>
                <div class="total-row grand-total">
                    <span>TOTAL AMOUNT TO PAID:</span>
                    <span>₨ <?php echo number_format($sale['net_amount'], 0); ?></span>
                </div>
            </div>
            
            <!-- Payment Info -->
            <div class="payment-info">
                <div class="total-row">
                    <span>REMAINING AMOUNT:</span>
                    <span>₨ 0</span>
                </div>
                <div class="total-row">
                    <span>CASH MODE:</span>
                    <span><?php echo strtoupper($sale['payment_method']); ?></span>
                </div>
            </div>
            
            <!-- Thank You Note -->
            <div class="thank-you">
                Thank you for shopping from<br>
                Ismail Electronics, Dijkot
            </div>
            
            <!-- Footer / Contact -->
            <div class="footer">
                If any issue, contact us on: 📞 <?php echo $phone; ?>
            </div>
            
            <!-- Developer Credit -->
            <div class="developer">
                Developed by M-Tech Expert Solutions<br>
                For any software need contact: +92-323-1807263
            </div>
        </div>
        
        <button class="print-btn" onclick="window.print()">
            🖨️ Print Invoice
        </button>
    </div>
    
    <script>
        // Auto trigger print dialog (optional - uncomment if needed)
        // window.print();
    </script>
</body>
</html>
