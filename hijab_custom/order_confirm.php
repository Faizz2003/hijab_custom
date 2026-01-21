<?php
require 'config.php';

$order_no = $_GET['order_no'] ?? '';

if (empty($order_no)) {
    header('Location: index.php');
    exit;
}

// Get order details
$stmt = $conn->prepare("SELECT * FROM orders WHERE order_no = ?");
$stmt->bind_param("s", $order_no);
$stmt->execute();
$result = $stmt->get_result();
$order = $result->fetch_assoc();

if (!$order) {
    die("Order not found");
}
// Load products map (sku -> data) so we can show product images on confirmation
$products = [];
$rP = $conn->query("SELECT sku, name, image_path FROM products");
if ($rP && $rP->num_rows > 0) {
    while ($pr = $rP->fetch_assoc()) {
        $products[$pr['sku']] = [
            'name' => $pr['name'],
            'image' => !empty($pr['image_path']) ? $pr['image_path'] : null
        ];
    }
}
// Load crystal names map so we can show friendly crystal names instead of keys
$crystal_map = [];
$rC = $conn->query("SELECT id, name FROM crystals ORDER BY display_order ASC");
if ($rC && $rC->num_rows > 0) {
    while ($cr = $rC->fetch_assoc()) {
        $crystal_map['crystal_' . intval($cr['id'])] = $cr['name'];
        $crystal_map['stone_' . intval($cr['id'])] = $cr['name'];
    }
}

// Load order items and their stones so we can render thumbnails and crystal breakdown
$order_items = [];
$stmtItems = $conn->prepare("SELECT id, sku, price, quantity, subtotal FROM order_items WHERE order_id = ?");
if ($stmtItems) {
    $stmtItems->bind_param('i', $order['id']);
    $stmtItems->execute();
    $resItems = $stmtItems->get_result();
    while ($it = $resItems->fetch_assoc()) {
        $it_id = intval($it['id']);
        $it['stones'] = [];
        $stmtS = $conn->prepare("SELECT stone_type, qty FROM order_item_stones WHERE order_item_id = ?");
        if ($stmtS) {
            $stmtS->bind_param('i', $it_id);
            $stmtS->execute();
            $rS = $stmtS->get_result();
            while ($sr = $rS->fetch_assoc()) {
                $it['stones'][] = $sr;
            }
            $stmtS->close();
        }
        $order_items[] = $it;
    }
    $stmtItems->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmation - <?php echo $order_no; ?></title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/style.css">
    <style>
        * { 
            margin: 0; 
            padding: 0; 
            box-sizing: border-box; 
        }
        
        body { 
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: linear-gradient(135deg, #fce4ec 0%, #f8bbd0 100%); 
            min-height: 100vh; 
            padding: 16px;
        }
        
        .container { 
            max-width: 900px; 
            margin: 0 auto; 
        }
        
        .confirmation-card {
            background: white;
            padding: 24px;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        }
        
        .success-icon {
            width: 64px;
            height: 64px;
            background: linear-gradient(135deg, #2ecc71 0%, #27ae60 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
            color: white;
            font-size: 32px;
        }
        
        .confirmation-card h1 {
            font-size: 24px;
            color: #333;
            margin-bottom: 8px;
            text-align: center;
            font-weight: 700;
        }
        
        .confirmation-card > p {
            color: #666;
            margin-bottom: 24px;
            text-align: center;
            font-size: 15px;
        }
        
        /* QR Main Card - Centered */
        .qr-main-card {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 24px;
            gap: 20px;
        }
        
        /* Order Number Display - No Background */
        .order-number-display {
            width: 100%;
        }
        
        .order-number-display label {
            display: block;
            font-size: 12px;
            color: #666;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 8px;
        }
        
        .order-number {
            font-size: 32px;
            font-weight: 800;
            color: #6b1414;
            letter-spacing: 2px;
            word-break: break-all;
        }
        
        /* QR Code Wrapper */
        .qr-wrapper {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
        }
        
        #qrcode {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 180px;
        }
        
        .qr-note {
            font-size: 13px;
            color: #666;
            font-weight: 600;
        }
        
        /* Order Details Section */
        .section-title {
            font-size: 18px;
            font-weight: 700;
            color: #333;
            margin: 24px 0 16px;
            padding-bottom: 8px;
            border-bottom: 2px solid #f0f0f0;
        }
        
        .info-grid {
            display: grid;
            gap: 12px;
            margin-bottom: 20px;
        }
        
        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 8px;
            gap: 12px;
        }
        
        .info-row .label {
            font-size: 13px;
            color: #666;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            flex-shrink: 0;
        }
        
        .info-row .value {
            font-size: 14px;
            color: #333;
            font-weight: 500;
            text-align: right;
            word-break: break-word;
        }
        
        /* Items List */
        .items-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-bottom: 20px;
        }
        
        .item-card {
            display: flex;
            gap: 12px;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 10px;
            border: 1px solid #e9ecef;
        }
        
        .item-image {
            width: 80px;
            height: 80px;
            flex-shrink: 0;
            border-radius: 8px;
            object-fit: cover;
            border: 1px solid #dee2e6;
        }
        
        .item-details {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        
        .item-name {
            font-weight: 700;
            color: #333;
            font-size: 15px;
            line-height: 1.3;
            word-break: break-word;
        }
        
        .item-meta {
            font-size: 13px;
            color: #666;
        }
        
        .stones-container {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 6px;
        }
        
        .stone-badge {
            display: inline-block;
            padding: 4px 10px;
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            color: #495057;
        }
        
        .item-price {
            text-align: right;
            flex-shrink: 0;
        }
        
        .item-subtotal {
            font-weight: 800;
            color: #e74c3c;
            font-size: 16px;
            white-space: nowrap;
        }
        
        /* Payment Summary */
        .payment-summary {
            background: #f8f9fa;
            padding: 16px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            font-size: 14px;
        }
        
        .summary-row:not(:last-child) {
            border-bottom: 1px solid #e9ecef;
        }
        
        .summary-row.total {
            font-size: 18px;
            font-weight: 800;
            color: #e74c3c;
            padding-top: 12px;
            margin-top: 4px;
            border-top: 2px solid #dee2e6;
        }
        
        .summary-row.discount {
            color: #e74c3c;
        }
        
        .status-badge {
            display: inline-block;
            padding: 8px 16px;
            background: #fff3cd;
            color: #856404;
            border-radius: 20px;
            font-weight: 700;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        /* Instructions Box */
        .instructions {
            background: linear-gradient(135deg, #fff9e6 0%, #fff3cd 100%);
            padding: 16px;
            border-radius: 12px;
            margin: 20px 0;
            border: 2px solid #ffc107;
        }
        
        .instructions h3 {
            color: #856404;
            margin-bottom: 12px;
            font-size: 16px;
            font-weight: 700;
        }
        
        .instructions ol {
            padding-left: 20px;
            color: #856404;
        }
        
        .instructions li {
            margin-bottom: 8px;
            line-height: 1.5;
            font-size: 14px;
        }
        
        /* Buttons */
        .buttons {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-top: 20px;
        }
        
        .btn {
            padding: 14px 24px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            font-size: 15px;
            font-weight: 700;
            text-decoration: none;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.3s ease;
            width: 100%;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #6b1414 0%, #4a0e0e 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(107, 20, 20, 0.3);
        }
        
        .btn-primary:active {
            transform: scale(0.98);
        }
        
        .btn-secondary {
            background: white;
            color: #333;
            border: 2px solid #dee2e6;
        }
        
        .btn-secondary:active {
            background: #f8f9fa;
        }
        
        /* Desktop Styles */
        @media (min-width: 768px) {
            body {
                padding: 32px 24px;
            }
            
            .confirmation-card {
                padding: 40px;
            }
            
            .confirmation-card h1 {
                font-size: 28px;
            }
            
            .order-number {
                font-size: 36px;
            }
            
            .qr-main-card {
                margin-bottom: 32px;
            }
            
            .info-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .info-row.full-width {
                grid-column: 1 / -1;
            }
            
            .item-image {
                width: 100px;
                height: 100px;
            }
            
            .buttons {
                flex-direction: row;
                justify-content: center;
            }
            
            .btn {
                width: auto;
                min-width: 200px;
            }
        }
        
        @media (min-width: 1024px) {
            .item-card {
                padding: 16px;
            }
            
            .item-image {
                width: 110px;
                height: 110px;
            }
        }
        
        /* Print Styles - make a compact, exact receipt for printing */
        @media print {
            body { background: white !important; padding: 0 !important; }
            /* hide all chrome except the card */
            header, nav, .buttons, .instructions, .qr-note, .qr-wrapper { display: none !important; }
            .container { padding: 0 !important; }
            .confirmation-card { box-shadow: none; border-radius: 0; margin: 0 auto; width: 80mm; padding: 8px !important; }
            .success-icon { display: none !important; }
            .order-number { font-size: 22px !important; }
            .item-image { width: 60px !important; height: 60px !important; }
            .stones-container, .stone-badge { font-size: 11px !important; }
            .payment-summary, .info-row { background: transparent !important; border: none !important; }
            .item-card { border: none !important; background: transparent !important; padding: 6px 0 !important; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="confirmation-card">
            <div class="success-icon">
                <i class="fas fa-check"></i>
            </div>
            
            <h1>Order Submitted Successfully!</h1>
            <p>Your order has been received and is being processed</p>
            
            <div class="top-section">
                <div class="qr-main-card">
                    <div class="order-number-display">
                        <label>Order Number</label>
                        <div class="order-number"><?php echo $order['order_no']; ?></div>
                    </div>
                    <div class="qr-wrapper">
                        <div id="qrcode"></div>
                        <p class="qr-note">Show this to staff at counter</p>
                    </div>
                </div>
            </div>

            <div class="section-title">Customer Information</div>
            <div class="info-grid">
                <div class="info-row">
                    <span class="label">Date</span>
                    <span class="value"><?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?></span>
                </div>

                <div class="info-row">
                    <span class="label">Status</span>
                    <span class="value"><span class="status-badge"><?php echo $order['status']; ?></span></span>
                </div>

                <div class="info-row">
                    <span class="label">Name</span>
                    <span class="value"><?php echo htmlspecialchars($order['name']); ?></span>
                </div>

                <div class="info-row">
                    <span class="label">Phone</span>
                    <span class="value"><?php echo htmlspecialchars($order['phone']); ?></span>
                </div>

                <div class="info-row full-width">
                    <span class="label">Email</span>
                    <span class="value"><?php echo htmlspecialchars($order['email']); ?></span>
                </div>

                <?php if (!empty($order['member_id'])): ?>
                <div class="info-row full-width">
                    <span class="label">Member ID</span>
                    <span class="value"><?php echo htmlspecialchars($order['member_id']); ?></span>
                </div>
                <?php endif; ?>
            </div>

            <div class="section-title">Order Items</div>
            <div class="items-list">
                <?php if (!empty($order_items)): ?>
                    <?php foreach ($order_items as $it): 
                        $img = $products[$it['sku']]['image'] ?? null;
                        $pname = $products[$it['sku']]['name'] ?? '';
                    ?>
                        <div class="item-card">
                            <img src="<?php echo htmlspecialchars($img ?? 'https://via.placeholder.com/110x110/6b1414/FFFFFF?text=No+Image'); ?>" 
                                 alt="<?php echo htmlspecialchars($pname); ?>" 
                                 class="item-image">
                            
                            <div class="item-details">
                                <div class="item-name"><?php echo htmlspecialchars($pname); ?></div>
                                <div class="item-meta">Quantity: <?php echo intval($it['quantity']); ?></div>
                                
                                <?php if (!empty($it['stones'])): ?>
                                    <div class="stones-container">
                                        <?php foreach ($it['stones'] as $s): 
                                                $stype = $s['stone_type'];
                                                $sqty = intval($s['qty']);
                                                $label = $crystal_map[$stype] ?? null;
                                                if (!$label) {
                                                    if (preg_match('/(?:stone|crystal)_(\d+)/', $stype, $m)) {
                                                        $alt = 'crystal_' . intval($m[1]);
                                                        $label = $crystal_map[$alt] ?? $stype;
                                                    } else {
                                                        $label = $stype;
                                                    }
                                                }
                                            ?>
                                                <span class="stone-badge"><?php echo htmlspecialchars($label); ?>: <?php echo $sqty; ?></span>
                                            <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="item-price">
                                <div class="item-subtotal">RM<?php echo number_format(floatval($it['subtotal']), 2); ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="section-title">Payment Summary</div>
            <div class="payment-summary">
                <div class="summary-row">
                    <span>Subtotal</span>
                    <span>RM<?php echo number_format($order['subtotal_amount'] ?? $order['total_amount'], 2); ?></span>
                </div>
                
                <?php if (!empty($order['discount_amount']) && floatval($order['discount_amount']) > 0): ?>
                <div class="summary-row discount">
                    <span>Discount (<?php echo number_format(floatval($order['discount_percent'] ?? 0), 0); ?>%)</span>
                    <span>-RM<?php echo number_format($order['discount_amount'], 2); ?></span>
                </div>
                <?php endif; ?>
                
                <div class="summary-row total">
                    <span>Total Payable</span>
                    <span>RM<?php echo number_format($order['total_amount'], 2); ?></span>
                </div>
            </div>
            
            <div class="instructions">
                <h3><i class="fas fa-info-circle"></i> Next Steps</h3>
                <ol>
                    <li><strong>Save this page</strong> or take a screenshot</li>
                    <li>Go to the payment counter</li>
                    <li>Show the <strong>QR code</strong> to our staff</li>
                    <li>Make payment using <strong>QR DuitNow</strong> or cashless methods</li>
                    <li>Collect your item after payment confirmation</li>
                </ol>
            </div>
            
            <div class="buttons">
                <button onclick="window.print()" class="btn btn-primary">
                    <i class="fas fa-print"></i> Print This Page
                </button>
                <a href="index.php" class="btn btn-secondary">
                    <i class="fas fa-home"></i> Back to Home
                </a>
            </div>
        </div>
    </div>
    
    <script>
        // Generate QR code
        window.addEventListener('load', function() {
            var orderNo = "<?php echo $order['order_no']; ?>";
            var qEl = document.getElementById("qrcode");
            if (!qEl) return;
            
            qEl.innerHTML = '';
            
            // Responsive QR size
            var isMobile = window.innerWidth < 768;
            var size = isMobile ? 160 : 180;
            
            new QRCode(qEl, {
                text: orderNo,
                width: size,
                height: size,
                colorDark: "#000000",
                colorLight: "#ffffff",
                correctLevel: QRCode.CorrectLevel.H
            });
        });
        
        // Auto-scroll to top
        window.scrollTo(0, 0);
    </script>
</body>
</html>