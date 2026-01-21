<?php
require 'config.php';

// Fetch crystals from database
$crystals = [];
$res = $conn->query("SELECT id, name, image_path, description FROM crystals ORDER BY display_order ASC");
if ($res && $res->num_rows > 0) {
    while ($row = $res->fetch_assoc()) {
        $crystals[] = $row;
    }
}

// Fetch products from database (tudung colors)
$products = [];
$resP = $conn->query("SELECT sku, name, image_path FROM products ORDER BY id ASC");
if ($resP && $resP->num_rows > 0) {
    while ($row = $resP->fetch_assoc()) {
        $products[] = [
            'sku' => $row['sku'],
            'name' => $row['name'],
            // legacy code expects 'image' key
            'image' => !empty($row['image_path']) ? $row['image_path'] : 'https://via.placeholder.com/300x300/1976d2/FFFFFF?text=' . urlencode($row['name']),
            'description' => $row['description'] ?? ''
        ];
    }
} else {
    // Default tudung colors fallback if no products in database
    $products = [
        ['sku'=>'TUDUNG_BLACK','name'=>'Black','image'=>'https://via.placeholder.com/300x300/000000/FFFFFF?text=Black','description'=>'Black Tudung'],
        ['sku'=>'TUDUNG_NAVY','name'=>'Navy','image'=>'https://via.placeholder.com/300x300/001f3f/FFFFFF?text=Navy','description'=>'Navy Tudung'],
        ['sku'=>'TUDUNG_MAROON','name'=>'Maroon','image'=>'https://via.placeholder.com/300x300/85144b/FFFFFF?text=Maroon','description'=>'Maroon Tudung'],
        ['sku'=>'TUDUNG_PINK','name'=>'Pink','image'=>'https://via.placeholder.com/300x300/FF69B4/FFFFFF?text=Pink','description'=>'Pink Tudung'],
        ['sku'=>'TUDUNG_PURPLE','name'=>'Purple','image'=>'https://via.placeholder.com/300x300/9b59b6/FFFFFF?text=Purple','description'=>'Purple Tudung'],
        ['sku'=>'TUDUNG_GREEN','name'=>'Green','image'=>'https://via.placeholder.com/300x300/27ae60/FFFFFF?text=Green','description'=>'Green Tudung'],
        ['sku'=>'TUDUNG_BEIGE','name'=>'Beige','image'=>'https://via.placeholder.com/300x300/F5F5DC/000000?text=Beige','description'=>'Beige Tudung'],
    ];
}

// Handle add to cart from customization
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_custom_cart'])) {
    $variant = intval($_POST['variant'] ?? 0);
    $tudung_sku = trim($_POST['tudung_sku'] ?? '');
    $tudung_name = trim($_POST['tudung_name'] ?? '');
    
    // Validate package
    if (!in_array($variant, [60, 120, 180])) {
        $_SESSION['flash_error'] = 'Invalid package selected.';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
    
    // Validate tudung selection
    if (empty($tudung_sku) || empty($tudung_name)) {
        $_SESSION['flash_error'] = 'Please select a scarf color.';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
    
    // Read crystal quantities and validate
    $crystal_data = [];
    $total_crystals = 0;
    $crystal_names = [];
    
    foreach ($crystals as $crystal) {
        $qty = intval($_POST['crystal_' . $crystal['id']] ?? 0);
        if ($qty < 0) $qty = 0;
        
        if ($qty > 0) {
            $crystal_data['crystal_' . $crystal['id']] = $qty;
            $crystal_names[$crystal['name']] = $qty;
        }
        $total_crystals += $qty;
    }
    
    // Validate total matches variant
    if ($total_crystals !== $variant) {
        $_SESSION['flash_error'] = 'Invalid crystal distribution. Total must equal ' . $variant . ' stones. You have ' . $total_crystals . ' stones.';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
    
    // Determine price based on variant
    $variant_prices = [60 => 90.00, 120 => 140.00, 180 => 200.00];
    $price = $variant_prices[$variant];
    
    // Create cart item with crystal breakdown
    $line_id = uniqid('item_', true);
    $item = [
        'id' => $line_id,
        'sku' => $tudung_sku,
        'name' => $tudung_name,
        'color' => $tudung_name,
        'package_qty' => $variant,
        'stones' => $crystal_data, // Store as crystal_ID => qty
        'stone_names' => $crystal_names, // Store as Crystal Name => qty for display
        'price' => floatval($price),
        'quantity' => 1,
        'subtotal' => floatval($price)
    ];
    
    if (!isset($_SESSION['cart_items']) || !is_array($_SESSION['cart_items'])) {
        $_SESSION['cart_items'] = [];
    }
    $_SESSION['cart_items'][$line_id] = $item;
    
    $_SESSION['flash_success'] = 'Custom scarf added to cart! (' . $variant . ' crystals - RM ' . number_format($price, 2) . ')';
    header('Location: cart.php');
    exit;
}

// Calculate cart total items
$totalCartItems = 0;
if (!empty($_SESSION['cart_items']) && is_array($_SESSION['cart_items'])) {
    foreach ($_SESSION['cart_items'] as $item) {
        $totalCartItems += intval($item['quantity']);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo defined('EVENT_NAME') ? EVENT_NAME : 'Crystal Tudung Shop'; ?> - Customize Your Scarf</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
            min-height: 100vh;
        }
        
        /* Header */
        .header {
            background: white;
            padding: 20px 0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .header-content {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .logo {
            font-size: 24px;
            font-weight: 700;
            color: #1976d2;
        }
        
        .nav {
            display: flex;
            gap: 30px;
            align-items: center;
        }
        
        .nav a {
            text-decoration: none;
            color: #666;
            font-weight: 500;
            transition: color 0.3s;
        }
        
        .nav a:hover {
            color: #1976d2;
        }
        
        .cart-icon {
            position: relative;
            cursor: pointer;
            padding: 10px;
            text-decoration: none;
            color: inherit;
        }
        
        .cart-badge {
            position: absolute;
            top: 0;
            right: 0;
            background: #f44336;
            color: white;
            border-radius: 50%;
            min-width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: bold;
            padding: 0 5px;
        }
        
        /* Container */
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 40px 20px;
        }
        
        /* Flash Messages */
        .flash-message {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 500;
            animation: slideDown 0.3s ease;
        }
        
        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .flash-success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #4caf50;
        }
        
        .flash-error {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid #f44336;
        }
        
        /* Step Indicator */
        .step-container {
            background: white;
            padding: 30px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }
        
        .step-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .step-number {
            background: #1976d2;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 18px;
            flex-shrink: 0;
        }
        
        .step-title {
            font-size: 22px;
            font-weight: 700;
            color: #333;
        }
        
        /* Package Dropdown */
        .package-select {
            width: 100%;
            padding: 15px;
            font-size: 16px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            background: white;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .package-select:hover {
            border-color: #1976d2;
        }
        
        .package-select:focus {
            outline: none;
            border-color: #1976d2;
            box-shadow: 0 0 0 3px rgba(25, 118, 210, 0.1);
        }
        
        /* Tudung Grid */
        .tudung-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px;
            margin-top: 20px;
        }
        
        .tudung-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            transition: all 0.3s;
            cursor: pointer;
            border: 3px solid transparent;
        }
        
        .tudung-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.15);
        }
        
        .tudung-card.selected {
            border-color: #1976d2;
            box-shadow: 0 5px 20px rgba(25, 118, 210, 0.3);
        }
        
        .tudung-image {
            width: 100%;
            height: 280px;
            object-fit: cover;
            background: #f5f5f5;
        }
        
        .tudung-info {
            padding: 20px;
        }
        
        .tudung-name {
            font-size: 18px;
            font-weight: 600;
            color: #333;
            margin-bottom: 8px;
        }
        
        .tudung-price {
            font-size: 24px;
            font-weight: 700;
            color: #1976d2;
        }
        
        /* Crystal Distribution Section */
        .crystal-section {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-top: 20px;
        }
        
        .crystal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e0e0e0;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .crystal-title {
            font-size: 18px;
            font-weight: 600;
            color: #333;
        }
        
        .crystal-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .crystal-item {
            text-align: center;
            padding: 10px;
            border-radius: 8px;
            transition: background 0.3s;
        }
        
        .crystal-item:hover {
            background: #f5f5f5;
        }
        
        .crystal-image {
            width: 80px;
            height: 80px;
            border-radius: 50%;
        }

        /* Mobile tweaks for dropdown and layout */
        @media (max-width: 600px) {
            .container {
                padding: 20px 12px;
            }

            .step-container {
                padding: 18px;
            }

            .package-select {
                padding: 16px;
                font-size: 18px;
                border-radius: 10px;
            }

            .tudung-grid {
                /* make a tight 4-column square grid on small devices as requested */
                grid-template-columns: repeat(4, 1fr);
                gap: 16px;
            }

            /* enforce 1:1 aspect ratio for product images */
            .tudung-image {
                width: 100%;
                aspect-ratio: 1 / 1;
                object-fit: cover;
                height: auto;
            }

            .crystal-grid {
                grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
            }
        }
            object-fit: cover;
            margin: 0 auto 10px;
            border: 3px solid #e0e0e0;
            display: block;
        }
        
        .crystal-name {
            font-size: 14px;
            color: #666;
            margin-bottom: 8px;
            font-weight: 500;
        }
        
        .crystal-input {
            width: 100%;
            padding: 10px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            text-align: center;
            font-size: 16px;
            font-weight: 600;
            transition: border-color 0.3s;
        }
        
        .crystal-input:focus {
            outline: none;
            border-color: #1976d2;
        }
        
        /* Progress Bar */
        .progress-container {
            margin: 20px 0;
            padding: 20px;
            background: #f5f5f5;
            border-radius: 10px;
        }
        
        .progress-label {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            font-weight: 600;
            color: #333;
        }
        
        .progress-bar {
            width: 100%;
            height: 30px;
            background: #e0e0e0;
            border-radius: 15px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
            transition: width 0.3s, background 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            font-size: 14px;
        }
        
        .progress-fill.complete {
            background: linear-gradient(135deg, #4caf50 0%, #388e3c 100%);
        }
        
        .progress-fill.over {
            background: linear-gradient(135deg, #f44336 0%, #d32f2f 100%);
        }
        
        /* Buttons */
        .btn {
            padding: 15px 40px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
            color: white;
        }
        
        .btn-primary:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(25, 118, 210, 0.3);
        }
        
        .btn-primary:disabled {
            background: #ccc;
            cursor: not-allowed;
            opacity: 0.6;
        }
        
        .btn-secondary {
            background: white;
            border: 2px solid #e0e0e0;
            color: #666;
        }
        
        .btn-secondary:hover {
            background: #f5f5f5;
        }
        
        .button-group {
            display: flex;
            gap: 15px;
            margin-top: 25px;
        }
        
        .hidden {
            display: none;
        }
        
        /* Alert Messages */
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-weight: 500;
        }
        
        .alert-warning {
            background: #fff3cd;
            color: #856404;
            border-left: 4px solid #ffc107;
        }
        
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid #f44336;
        }
        
        .alert-success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #4caf50;
        }
        
        /* Mobile Responsive */
        @media (max-width: 768px) {
            /* Keep header elements on one line: logo left, cart right */
            .header-content {
                flex-wrap: nowrap; /* prevent nav from wrapping under the logo */
                gap: 12px;
                align-items: center;
            }

            /* Make the logo take available space and stay left */
            .logo {
                flex: 1 1 auto;
                text-align: left;
                font-size: 20px;
            }

            /* Keep nav compact and align it to the right */
            .nav {
                width: auto;
                justify-content: flex-end;
                display: flex;
                align-items: center;
            }
            
            .tudung-grid {
                grid-template-columns: 1fr;
            }
            
            .crystal-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .button-group {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
            }
            
            .step-container {
                padding: 20px;
            }
            
            .step-title {
                font-size: 18px;
            }
            
            .crystal-header {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <div class="header-content">
            <div class="logo">💎 <?php echo defined('EVENT_NAME') ? EVENT_NAME : 'Crystal Tudung Shop'; ?></div>
            <nav class="nav">
                <a href="cart.php" class="cart-icon">
                    🛒
                    <div class="cart-badge"><?php echo $totalCartItems; ?></div>
                </a>
            </nav>
        </div>
    </div>
    
    <div class="container">
        <?php if (isset($_SESSION['flash_success'])): ?>
            <div class="flash-message flash-success">
                ✓ <?php echo htmlspecialchars($_SESSION['flash_success']); unset($_SESSION['flash_success']); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['flash_error'])): ?>
            <div class="flash-message flash-error">
                ⚠️ <?php echo htmlspecialchars($_SESSION['flash_error']); unset($_SESSION['flash_error']); ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" id="customizeForm">
            <input type="hidden" name="add_custom_cart" value="1">
            <input type="hidden" name="variant" id="variantInput">
            <input type="hidden" name="tudung_sku" id="tudungSkuInput">
            <input type="hidden" name="tudung_name" id="tudungNameInput">
            
            <!-- Step 1: Select Package -->
            <div class="step-container">
                <div class="step-header">
                    <div class="step-number">1</div>
                    <div class="step-title">Choose Nafesa Luxe Variant</div>
                </div>
                <select class="package-select" id="packageSelect" required>
                    <option value="">-- Choose Nafesa Luxe Variant --</option>
                    <option value="60">Nafesa Luxe Bintang 60 (70 PV)</option>
                    <option value="120">Nafesa Luxe Bintang 120 (110 PV)</option>
                    <option value="180">Nafesa Luxe Bintang 180 (160 PV)</option>
                </select>
                <div style="margin-top:8px;font-size:12px;color:#555">Example: 60 crystals = 70 PV (PV used to calculate discount).</div>
            </div>
            
            <!-- Step 2: Select Tudung -->
            <div class="step-container hidden" id="tudungSection">
                <div class="step-header">
                    <div class="step-number">2</div>
                    <div class="step-title">Choose Scarf Color</div>
                </div>
                <div class="tudung-grid" id="tudungGrid">
                    <?php foreach ($products as $product): ?>
                        <div class="tudung-card" 
                             data-sku="<?php echo htmlspecialchars($product['sku']); ?>"
                             data-name="<?php echo htmlspecialchars($product['name']); ?>">
                            <img src="<?php echo htmlspecialchars($product['image']); ?>" 
                                 alt="<?php echo htmlspecialchars($product['name']); ?>" 
                                 class="tudung-image"
                                 loading="lazy"
                                 onerror="this.src='https://via.placeholder.com/300x300/1976d2/FFFFFF?text=<?php echo urlencode($product['name']); ?>'">
                            <div class="tudung-info">
                                <div class="tudung-name"><?php echo htmlspecialchars($product['name']); ?></div>
                                <div class="tudung-price" data-sku="<?php echo htmlspecialchars($product['sku']); ?>">RM 79.00</div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <!-- Step 3: Distribute Crystals -->
            <div class="step-container hidden" id="crystalSection">
                <div class="step-header">
                    <div class="step-number">3</div>
                    <div class="step-title">Choose and fill crystal</div>
                </div>
                
                <div class="crystal-section">
                    <div class="crystal-header">
                        <div class="crystal-title">Selected: <span id="selectedTudungName">-</span></div>
                        <div class="crystal-title">Price: <span id="selectedPrice" style="color: #1976d2;">RM 0.00</span></div>
                    </div>
                    
                    <div id="alertContainer"></div>
                    
                    <div class="crystal-grid">
                        <?php foreach ($crystals as $crystal): ?>
                            <div class="crystal-item">
                                <img src="<?php echo htmlspecialchars($crystal['image_path']); ?>" 
                                     alt="<?php echo htmlspecialchars($crystal['name']); ?>" 
                                     class="crystal-image"
                                     loading="lazy"
                                     onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22100%22 height=%22100%22%3E%3Ccircle cx=%2250%22 cy=%2250%22 r=%2245%22 fill=%22%23<?php echo str_pad(dechex(rand(0, 16777215)), 6, '0', STR_PAD_LEFT); ?>%22/%3E%3C/svg%3E'">
                                <div class="crystal-name"><?php echo htmlspecialchars($crystal['name']); ?></div>
                                <input type="number" 
                                       name="crystal_<?php echo $crystal['id']; ?>"
                                       class="crystal-input" 
                                       min="0" 
                                       value="0" 
                                       data-crystal-id="<?php echo $crystal['id']; ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- Progress Bar -->
                    <div class="progress-container">
                        <div class="progress-label">
                            <span>Total Crystal:</span>
                            <span><strong id="currentTotal">0</strong> / <strong id="requiredTotal">0</strong></span>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill" id="progressFill" style="width: 0%">0%</div>
                        </div>
                    </div>
                    
                    <div class="button-group">
                        <button type="button" class="btn btn-secondary" onclick="window.location.reload()">Reset</button>
                        <button type="submit" class="btn btn-primary" id="addToCartBtn" disabled>Add to Cart</button>
                    </div>
                </div>
            </div>
        </form>
    </div>
    
    <script>
        const packagePrices = {
            60: 90.00,
            120: 140.00,
            180: 200.00
        };
    // discountPercent intentionally not applied on index page; discounts are shown in cart/checkout only
        
        let selectedPackage = 0;
        let selectedTudung = null;
        
        // Package Selection
        document.getElementById('packageSelect').addEventListener('change', function() {
            selectedPackage = parseInt(this.value) || 0;
            document.getElementById('variantInput').value = selectedPackage;
            
            if (selectedPackage > 0) {
                // Update all tudung prices (show base package prices on index page)
                document.querySelectorAll('.tudung-price').forEach(priceEl => {
                    let p = packagePrices[selectedPackage];
                    priceEl.textContent = 'RM ' + p.toFixed(2);
                });
                
                document.getElementById('tudungSection').classList.remove('hidden');
                document.getElementById('crystalSection').classList.add('hidden');
                
                // Reset tudung selection
                document.querySelectorAll('.tudung-card').forEach(c => c.classList.remove('selected'));
                selectedTudung = null;
                
                // Scroll to tudung section
                setTimeout(() => {
                    document.getElementById('tudungSection').scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 100);
            } else {
                document.getElementById('tudungSection').classList.add('hidden');
                document.getElementById('crystalSection').classList.add('hidden');
            }
        });
        
        // Tudung Selection
        document.querySelectorAll('.tudung-card').forEach(card => {
            card.addEventListener('click', function() {
                if (selectedPackage === 0) {
                    alert('Please select a crystal package first!');
                    document.getElementById('packageSelect').focus();
                    return;
                }
                
                // Update selection
                document.querySelectorAll('.tudung-card').forEach(c => c.classList.remove('selected'));
                this.classList.add('selected');
                
                selectedTudung = {
                    sku: this.dataset.sku,
                    name: this.dataset.name
                };
                
                // Update hidden inputs
                document.getElementById('tudungSkuInput').value = selectedTudung.sku;
                document.getElementById('tudungNameInput').value = selectedTudung.name;
                
                // Update crystal section
                document.getElementById('selectedTudungName').textContent = selectedTudung.name;
                let p = packagePrices[selectedPackage];
                document.getElementById('selectedPrice').textContent = 'RM ' + p.toFixed(2);
                document.getElementById('requiredTotal').textContent = selectedPackage;
                
                document.getElementById('crystalSection').classList.remove('hidden');
                
                // Scroll to crystal section
                setTimeout(() => {
                    document.getElementById('crystalSection').scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 100);
            });
        });
        
        // Crystal Input Changes
        const crystalInputs = document.querySelectorAll('.crystal-input');
        crystalInputs.forEach(input => {
            input.addEventListener('input', function() {
                let val = parseInt(this.value) || 0;
                if (val < 0) {
                    this.value = 0;
                }
                updateProgress();
            });
            
            // Prevent negative values
            input.addEventListener('keydown', function(e) {
                if (e.key === '-' || e.key === '+' || e.key === 'e') {
                    e.preventDefault();
                }
            });
        });
        
        // Update Progress
        function updateProgress() {
            let total = 0;
            crystalInputs.forEach(input => {
                total += parseInt(input.value) || 0;
            });
            
            const required = selectedPackage;
            const percentage = Math.min((total / required) * 100, 100);
            
            document.getElementById('currentTotal').textContent = total;
            
            const progressFill = document.getElementById('progressFill');
            progressFill.style.width = percentage + '%';
            progressFill.textContent = Math.round(percentage) + '%';
            
            const addBtn = document.getElementById('addToCartBtn');
            const alertContainer = document.getElementById('alertContainer');
            
            progressFill.classList.remove('complete', 'over');
            alertContainer.innerHTML = '';
            
            if (total === required) {
                progressFill.classList.add('complete');
                addBtn.disabled = false;
                showAlert('success', '✓ Perfect! You can add to cart now.');
            } else if (total > required) {
                progressFill.classList.add('over');
                addBtn.disabled = true;
                showAlert('error', `⚠️ Too many! Reduce by ${total - required} crystals.`);
            } else {
                addBtn.disabled = true;
                const needed = required - total;
                showAlert('warning', `ℹ️ You need ${needed} more crystals.`);
            }
        }
        
        function showAlert(type, message) {
            const alertContainer = document.getElementById('alertContainer');
            const alert = document.createElement('div');
            alert.className = `alert alert-${type}`;
            alert.textContent = message;
            alertContainer.appendChild(alert);
        }
        
        // Form Validation
        document.getElementById('customizeForm').addEventListener('submit', function(e) {
            if (selectedPackage === 0) {
                e.preventDefault();
                alert('Please select a crystal package first!');
                document.getElementById('packageSelect').focus();
                return false;
            }

            if (!selectedTudung) {
                e.preventDefault();
                alert('Please select a scarf color first!');
                window.scrollTo({ top: document.getElementById('tudungSection').offsetTop - 100, behavior: 'smooth' });
                return false;
            }
            
            let total = 0;
            crystalInputs.forEach(input => {
                total += parseInt(input.value) || 0;
            });
            
            if (total !== selectedPackage) {
                e.preventDefault();
                if (total < selectedPackage) {
                    alert(`You still need ${selectedPackage - total} more crystals!`);
                } else {
                    alert(`You have selected ${total - selectedPackage} extra crystals! Please reduce.`);
                }
                return false;
            }
        });
    </script>
    </script>

</body>
</html>