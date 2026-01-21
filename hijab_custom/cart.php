<?php
require 'config.php';

// Simple on-demand debug logger (visit cart.php?debug=1 to enable)
$__cart_dbg = null;
if (isset($_GET['debug']) && $_GET['debug'] === '1') {
    $__cart_dbg = function($msg) {
        $path = __DIR__ . DIRECTORY_SEPARATOR . 'cart_debug.log';
        $line = date('Y-m-d H:i:s') . " - " . $msg . PHP_EOL;
        @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
    };
    $__cart_dbg('script_start');
}

// Load products from database
$products = [];
$res = $conn->query("SELECT sku, name, image_path FROM products");
if ($res && $res->num_rows > 0) {
    while ($r = $res->fetch_assoc()) {
        $products[$r['sku']] = [
            'name' => $r['name'],
            'price' => floatval($r['price'] ?? 0),
            'image' => !empty($r['image_path']) ? $r['image_path'] : 'https://via.placeholder.com/100x100/1976d2/FFFFFF?text=' . urlencode($r['name'])
        ];
    }
}
if ($__cart_dbg) $__cart_dbg('products_loaded: ' . count($products));

// Load crystal names map
$crystal_map = [];
$resC = $conn->query("SELECT id, name FROM crystals ORDER BY display_order ASC");
if ($resC && $resC->num_rows > 0) {
    while ($r = $resC->fetch_assoc()) {
        $id = intval($r['id']);
        $name = $r['name'];
        $crystal_map['crystal_' . $id] = $name;
        $crystal_map['stone_' . $id] = $name;
    }
}
if ($__cart_dbg) $__cart_dbg('crystals_loaded: ' . count($crystal_map));

// Handle remove custom item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_custom'])) {
    $line_id = $_POST['line_id'] ?? '';
    if (!empty($line_id) && isset($_SESSION['cart_items'][$line_id])) {
        unset($_SESSION['cart_items'][$line_id]);
    }
    if (empty($_SESSION['cart_items'])) unset($_SESSION['cart_items']);
    header('Location: cart.php');
    exit;
}

// Calculate totals
$total_items = 0;
$total_amount = 0;

if (!empty($_SESSION['cart_items']) && is_array($_SESSION['cart_items'])) {
    foreach ($_SESSION['cart_items'] as $ci) {
        $total_items += intval($ci['quantity']);
        $total_amount += floatval($ci['subtotal']);
    }
}
if ($__cart_dbg) $__cart_dbg('totals_calculated: items=' . $total_items . ' amount=' . $total_amount);

// Apply preview discount
$discount_percent = defined('DISCOUNT_PERCENT') ? floatval(DISCOUNT_PERCENT) : 0.0;
$discount_amount = round(($total_amount * $discount_percent) / 100.0, 2);
$total_after_discount = round($total_amount - $discount_amount, 2);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title><?php echo defined('EVENT_NAME') ? EVENT_NAME : 'Crystal Tudung Shop'; ?> - Shopping Cart</title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
            min-height: 100vh;
            padding: 16px;
            -webkit-font-smoothing: antialiased;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        /* Header */
        .page-header {
            background: white;
            padding: 24px;
            border-radius: 16px;
            margin-bottom: 20px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }
        
        .page-title {
            font-size: 26px;
            font-weight: 700;
            color: #1976d2;
            margin-bottom: 8px;
            line-height: 1.2;
        }
        
        .page-subtitle {
            color: #666;
            font-size: 15px;
            line-height: 1.4;
        }
        
        /* Cart Items */
        .cart-section {
            margin-bottom: 20px;
        }
        
        .cart-item {
            background: white;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 16px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
        }
        
        .cart-item:active {
            transform: scale(0.98);
        }
        
        /* Mobile-First Layout */
        .item-image {
            width: 100%;
            margin-bottom: 16px;
            text-align: center;
        }
        
        .item-image img {
            width: 100%;
            max-width: 280px;
            height: auto;
            aspect-ratio: 1;
            object-fit: cover;
            border-radius: 12px;
            border: 2px solid #e0e0e0;
        }
        
        .item-details {
            margin-bottom: 16px;
        }
        
        .item-name {
            font-size: 20px;
            font-weight: 700;
            color: #1976d2;
            margin-bottom: 8px;
            line-height: 1.3;
        }
        
        .item-color {
            color: #666;
            margin-bottom: 8px;
            font-size: 15px;
        }
        
        .item-package {
            font-size: 15px;
            color: #333;
            margin-bottom: 12px;
            font-weight: 600;
            padding: 8px 12px;
            background: #f5f5f5;
            border-radius: 8px;
            display: inline-block;
        }
        
        .stone-badges {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 12px;
        }
        
        .stone-badge {
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            border: 1px solid #90caf9;
            padding: 8px 14px;
            border-radius: 20px;
            font-size: 13px;
            color: #0d47a1;
            font-weight: 600;
            white-space: nowrap;
        }
        
        .item-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-top: 16px;
            border-top: 2px solid #f5f5f5;
            gap: 12px;
        }
        
        .item-price {
            font-size: 24px;
            font-weight: 800;
            color: #1976d2;
        }
        
        .btn-remove {
            background: #f44336;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 14px;
            white-space: nowrap;
            min-height: 44px;
            touch-action: manipulation;
        }
        
        .btn-remove:active {
            transform: scale(0.95);
            background: #d32f2f;
        }
        
        /* Summary */
        .summary-section {
            background: white;
            padding: 24px;
            border-radius: 16px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }
        
        .summary-title {
            font-size: 20px;
            font-weight: 700;
            color: #333;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 2px solid #f0f0f0;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            font-size: 15px;
            color: #666;
        }
        
        .summary-row strong {
            color: #333;
            font-weight: 600;
        }
        
        .summary-discount {
            color: #f44336 !important;
            font-weight: 600;
        }
        
        .summary-total {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 0;
            margin-top: 12px;
            border-top: 2px solid #e0e0e0;
            font-size: 22px;
            font-weight: 800;
            color: #1976d2;
        }
        
        .summary-actions {
            display: flex;
            flex-direction: column-reverse;
            gap: 12px;
            margin-top: 20px;
        }
        
        .btn {
            width: 100%;
            padding: 16px;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
            transition: all 0.2s ease;
            display: block;
            min-height: 52px;
            touch-action: manipulation;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(25, 118, 210, 0.3);
        }
        
        .btn-primary:active {
            transform: scale(0.98);
            box-shadow: 0 2px 8px rgba(25, 118, 210, 0.3);
        }
        
        .btn-secondary {
            background: white;
            border: 2px solid #e0e0e0;
            color: #666;
        }
        
        .btn-secondary:active {
            background: #f5f5f5;
            border-color: #1976d2;
            color: #1976d2;
        }
        
        /* Empty Cart */
        .empty-cart {
            background: white;
            border-radius: 16px;
            padding: 60px 24px;
            text-align: center;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }
        
        .empty-icon {
            font-size: 64px;
            margin-bottom: 16px;
            opacity: 0.3;
        }
        
        .empty-cart h3 {
            font-size: 22px;
            color: #333;
            margin-bottom: 8px;
            font-weight: 700;
        }
        
        .empty-cart p {
            color: #666;
            margin-bottom: 24px;
            font-size: 15px;
        }
        
        /* Tablet & Desktop */
        @media (min-width: 768px) {
            body {
                padding: 24px;
            }
            
            .page-header {
                padding: 32px;
                margin-bottom: 24px;
            }
            
            .page-title {
                font-size: 32px;
            }
            
            .page-subtitle {
                font-size: 16px;
            }
            
            .cart-item {
                padding: 24px;
            }
            
            .item-content {
                display: flex;
                gap: 24px;
                align-items: flex-start;
            }
            
            .item-image {
                flex-shrink: 0;
                width: auto;
                margin-bottom: 0;
            }
            
            .item-image img {
                width: 160px;
                height: 160px;
            }
            
            .item-details {
                flex: 1;
                margin-bottom: 0;
            }
            
            .item-name {
                font-size: 22px;
            }
            
            .item-package {
                font-size: 16px;
            }
            
            .item-footer {
                flex-direction: column;
                align-items: flex-end;
                border-top: none;
                padding-top: 0;
            }
            
            .item-price {
                font-size: 26px;
                margin-bottom: 12px;
            }
            
            .btn-remove {
                min-width: 120px;
            }
            
            .summary-section {
                padding: 32px;
            }
            
            .summary-title {
                font-size: 24px;
                margin-bottom: 20px;
            }
            
            .summary-row {
                font-size: 16px;
                padding: 12px 0;
            }
            
            .summary-total {
                font-size: 26px;
                padding: 20px 0;
            }
            
            .summary-actions {
                flex-direction: row-reverse;
            }
            
            .btn {
                flex: 1;
            }
            
            .empty-cart {
                padding: 80px 40px;
            }
        }
        
        /* Large Desktop */
        @media (min-width: 1024px) {
            .cart-section {
                margin-bottom: 24px;
            }
            
            .item-content {
                display: grid;
                grid-template-columns: 180px 1fr auto;
                gap: 28px;
                align-items: start;
            }
            
            .item-image img {
                width: 180px;
                height: 180px;
            }
            
            .item-footer {
                min-width: 180px;
            }
            
            .summary-section {
                position: static;
            }
        }
        
        /* Small Mobile Optimization */
        @media (max-width: 375px) {
            body {
                padding: 12px;
            }
            
            .page-header {
                padding: 20px;
            }
            
            .page-title {
                font-size: 22px;
            }
            
            .cart-item {
                padding: 16px;
            }
            
            .item-name {
                font-size: 18px;
            }
            
            .item-package {
                font-size: 14px;
            }
            
            .stone-badge {
                font-size: 12px;
                padding: 6px 12px;
            }
            
            .item-price {
                font-size: 22px;
            }
            
            .summary-section {
                padding: 20px;
            }
            
            .summary-title {
                font-size: 18px;
            }
            
            .summary-row {
                font-size: 14px;
            }
            
            .summary-total {
                font-size: 20px;
            }
            
            .btn {
                padding: 14px;
                font-size: 15px;
                min-height: 48px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <h1 class="page-title">🛒 Shopping Cart</h1>
            <p class="page-subtitle">Review your customized scarf before checkout</p>
        </div>
        
        <?php if (!empty($_SESSION['cart_items']) && is_array($_SESSION['cart_items'])): ?>
            <!-- Cart Items Section -->
            <div class="cart-section">
                <?php foreach ($_SESSION['cart_items'] as $ci): ?>
                    <?php
                        // Count selected stone types
                        $variant_count = 0;
                        if (!empty($ci['stones'])) {
                            foreach ($ci['stones'] as $sv) {
                                if (intval($sv) > 0) $variant_count++;
                            }
                        }
                        
                        // Get image
                        $img = 'https://via.placeholder.com/280x280/1976d2/FFFFFF?text=Tudung';
                        if (!empty($ci['image'])) {
                            $img = $ci['image'];
                        } elseif (!empty($ci['sku']) && isset($products[$ci['sku']]['image'])) {
                            $img = $products[$ci['sku']]['image'];
                        }
                    ?>
                    <div class="cart-item">
                        <div class="item-content">
                            <div class="item-image">
                                <img src="<?php echo htmlspecialchars($img); ?>" 
                                     alt="<?php echo htmlspecialchars($ci['name']); ?>"
                                     onerror="this.src='https://via.placeholder.com/280x280/1976d2/FFFFFF?text=Tudung'">
                            </div>
                            
                            <div class="item-details">
                                <h3 class="item-name"><?php echo htmlspecialchars($ci['name']); ?></h3>
                                <?php if (!empty($ci['color'])): ?>
                                    <p class="item-color">Color: <?php echo htmlspecialchars($ci['color']); ?></p>
                                <?php endif; ?>
                                <div class="item-package">
                                    📦 <?php echo intval($ci['package_qty']); ?> Crystals
                                    <?php if ($variant_count > 0): ?>
                                        • <?php echo $variant_count; ?> Types
                                    <?php endif; ?>
                                </div>
                                
                                <?php if (!empty($ci['stones'])): ?>
                                    <div class="stone-badges">
                                        <?php foreach ($ci['stones'] as $k => $v): ?>
                                            <?php if (intval($v) > 0): ?>
                                                <?php
                                                    // Resolve friendly crystal name
                                                    $label = $crystal_map[$k] ?? null;
                                                    if (!$label) {
                                                        if (preg_match('/(?:stone|crystal)_(\d+)/', $k, $m)) {
                                                            $alt = 'crystal_' . intval($m[1]);
                                                            $label = $crystal_map[$alt] ?? null;
                                                        }
                                                    }
                                                    if (!$label) {
                                                        $label = ucwords(str_replace(['_', 'stone', 'crystal'], [' ', 'Stone', 'Crystal'], $k));
                                                    }
                                                ?>
                                                <span class="stone-badge">
                                                    💎 <?php echo htmlspecialchars($label); ?>: <?php echo intval($v); ?>
                                                </span>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="item-footer">
                                <div class="item-price">
                                    RM <?php echo number_format($ci['subtotal'], 2); ?>
                                </div>
                                <form method="POST">
                                    <input type="hidden" name="remove_custom" value="1">
                                    <input type="hidden" name="line_id" value="<?php echo htmlspecialchars($ci['id']); ?>">
                                    <button type="submit" class="btn-remove" onclick="return confirm('Remove this item from cart?')">
                                        🗑️ Remove
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Summary Section -->
            <div class="summary-section">
                <h2 class="summary-title">📋 Order Summary</h2>
                
                <div class="summary-row">
                    <span>Total Items:</span>
                    <strong><?php echo $total_items; ?></strong>
                </div>

                <div class="summary-row">
                    <span>Subtotal:</span>
                    <span>RM <?php echo number_format($total_amount, 2); ?></span>
                </div>
                <?php if ($discount_percent > 0): ?>
                <div class="summary-row">
                    <span>Discount (<?php echo number_format($discount_percent,0); ?>%):</span>
                    <span class="summary-discount">-RM <?php echo number_format($discount_amount, 2); ?></span>
                </div>
                <div class="summary-total">
                    <span>Total Payable:</span>
                    <span>RM <?php echo number_format($total_after_discount, 2); ?></span>
                </div>
                <?php else: ?>
                <div class="summary-total">
                    <span>Total Amount:</span>
                    <span>RM <?php echo number_format($total_amount, 2); ?></span>
                </div>
                <?php endif; ?>
                
                <div class="summary-actions">
                    <a href="checkout.php" class="btn btn-primary">🛍️ Proceed to Checkout</a>
                    <a href="index.php" class="btn btn-secondary">← Continue Shopping</a>
                </div>
            </div>
            
        <?php else: ?>
            <!-- Empty Cart -->
            <div class="empty-cart">
                <div class="empty-icon">🛒</div>
                <h3>Your cart is empty</h3>
                <p>Customize your scarf and add it to cart</p>
                <a href="index.php" class="btn btn-primary" style="max-width: 320px; margin: 0 auto;">
                    ✨ Start Customizing
                </a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>