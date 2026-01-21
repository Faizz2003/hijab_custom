<?php
require 'config.php';

// Load products from database into associative array keyed by SKU
$products = [];
$res = $conn->query("SELECT sku, name, image_path FROM products");
if ($res && $res->num_rows > 0) {
    while ($r = $res->fetch_assoc()) {
        $products[$r['sku']] = [
            'name' => $r['name'],
            'image' => !empty($r['image_path']) ? $r['image_path'] : null,
            'price' => floatval($r['price'] ?? 0)
        ];
    }
} else {
    $products = [
        'TUDUNG01' => [
            'name' => 'Tudung XYZ Premium',
            'price' => 0.00
        ]
    ];
}

// Check if both legacy cart and custom cart are empty
if ((empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) && (empty($_SESSION['cart_items']) || !is_array($_SESSION['cart_items']))) {
    header('Location: index.php');
    exit;
}

// Load crystal names map
$crystal_map = [];
$resC = $conn->query("SELECT id, name FROM crystals ORDER BY display_order ASC");
if ($resC && $resC->num_rows > 0) {
    while ($r = $resC->fetch_assoc()) {
        $crystal_map['crystal_' . intval($r['id'])] = $r['name'];
        $crystal_map['stone_' . intval($r['id'])] = $r['name'];
    }
}

// Calculate total
$total_items = 0;
$total_amount = 0.0;
$cart_items = [];
$legacy_items = [];

if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $sku => $qty) {
        if (!isset($products[$sku])) continue;
        $n = intval($qty);
        if ($n <= 0) continue;
        $price = floatval($products[$sku]['price'] ?? 0);
        $subtotal = $price * $n;
        $total_items += $n;
        $total_amount += $subtotal;
        $item = [
            'sku' => $sku,
            'name' => $products[$sku]['name'],
            'price' => $price,
            'quantity' => $n,
            'subtotal' => $subtotal
        ];
        $cart_items[] = $item;
        $legacy_items[] = $item;
    }
}

if (!empty($_SESSION['cart_items']) && is_array($_SESSION['cart_items'])) {
    foreach ($_SESSION['cart_items'] as $ci) {
        $ci_qty = intval($ci['quantity'] ?? 1);
        $ci_price = floatval($ci['price'] ?? 0.0);
        $ci_sub = floatval($ci['subtotal'] ?? ($ci_price * $ci_qty));
        $total_items += $ci_qty;
        $total_amount += $ci_sub;
        $cart_items[] = [
            'sku' => $ci['sku'] ?? '',
            'name' => $ci['name'] ?? ('Custom Tudung'),
            'price' => $ci_price,
            'quantity' => $ci_qty,
            'subtotal' => $ci_sub
        ];
    }
}

// Compute PV discount
$pv_total = 0.0;
if (!empty($_SESSION['cart_items']) && is_array($_SESSION['cart_items'])) {
    foreach ($_SESSION['cart_items'] as $ci) {
        $pkg = intval($ci['package_qty'] ?? 0);
        $qty = intval($ci['quantity'] ?? 1);
        if ($pkg > 0 && $qty > 0) {
            $pv_total += pv_value_for_package($pkg) * $qty;
        }
    }
}
$pv_discount_percent = pv_discount_percent_from_total($pv_total);
$preview_discount_amount = round(($pv_total * $pv_discount_percent) / 100.0, 2);
$preview_total_after_discount = round($total_amount - $preview_discount_amount, 2);

// Handle form submission
$error = '';
$success = '';

// Helper: get max length for a varchar column so we can safely truncate
function getColumnMaxLength($conn, $table, $column) {
    $sql = "SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return null;
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res && $row = $res->fetch_assoc()) {
        return intval($row['CHARACTER_MAXIMUM_LENGTH']) ?: null;
    }
    return null;
}

// Determine SKU max length for order_items.sku (fallback to 50)
$sku_max_len = getColumnMaxLength($conn, 'order_items', 'sku') ?: 50;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_order'])) {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $member_id = trim($_POST['member_id'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $postcode = trim($_POST['postcode'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $country = trim($_POST['country'] ?? '');

    if ($name === '' || $phone === '' || $email === '' || $address === '' || $postcode === '' || $state === '' || $country === '') {
        $error = 'Please fill in all required fields';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address';
    } elseif (!preg_match('/^\d+$/', $postcode)) {
        $error = 'Postcode must contain only numbers';
    } elseif (!preg_match('/^\d+$/', $phone)) {
        $error = 'Phone number must contain digits only';
    } else {
        $name = strtoupper($name);
        $member_id = strtoupper($member_id);
        $address = strtoupper($address);
        $state = strtoupper($state);
        $country = strtoupper($country);

        $prefix = 'CF25-';
        $result = $conn->query("SELECT COUNT(*) as count FROM orders WHERE order_no LIKE '$prefix%'");
        $row = $result->fetch_assoc();
        $next_number = str_pad($row['count'] + 1, 4, '0', STR_PAD_LEFT);
        $order_no = $prefix . $next_number;

        // Ensure SKU pieces are not longer than order_items.sku column limits
        $sku_list = implode(',', array_map(function($i) use ($sku_max_len){ return substr($i['sku'] ?? '', 0, $sku_max_len); }, $cart_items));
        // Also ensure the combined sku_list fits into orders.sku column
        $orders_sku_max = getColumnMaxLength($conn, 'orders', 'sku') ?: 255;
        if (strlen($sku_list) > $orders_sku_max) {
            // Truncate preserving start of string; log that truncation happened
            error_log("[WARN] Truncating combined SKU list from " . strlen($sku_list) . " to {$orders_sku_max} chars for order_no={$order_no}");
            $sku_list = substr($sku_list, 0, $orders_sku_max);
        }

        $pv_total = 0.0;
        if (!empty($_SESSION['cart_items']) && is_array($_SESSION['cart_items'])) {
            foreach ($_SESSION['cart_items'] as $ci) {
                $pkg = intval($ci['package_qty'] ?? 0);
                $qty = intval($ci['quantity'] ?? 1);
                if ($pkg > 0 && $qty > 0) {
                    $pv_total += pv_value_for_package($pkg) * $qty;
                }
            }
        }
        $discount_percent = pv_discount_percent_from_total($pv_total);
        $discount_amount = round(($pv_total * $discount_percent) / 100.0, 2);
        $total_after_discount = round($total_amount - $discount_amount, 2);

        $stmt = $conn->prepare("INSERT INTO orders (order_no, name, phone, email, member_id, address, postcode, state, country, sku, quantity, subtotal_amount, discount_amount, discount_percent, total_amount, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'PENDING', NOW())");

        $stmt->bind_param("ssssssssssidddd",
            $order_no,
            $name,
            $phone,
            $email,
            $member_id,
            $address,
            $postcode,
            $state,
            $country,
            $sku_list,
            $total_items,
            $total_amount,
            $discount_amount,
            $discount_percent,
            $total_after_discount
        );

        if ($stmt->execute()) {
                // Insert order items into `order_items` and `order_item_stones` so confirmation can display them
                $order_id = $conn->insert_id;
                if ($order_id) {
                    // Prepare statements for inserting items and stones
                    $stmtItem = $conn->prepare("INSERT INTO order_items (order_id, sku, price, quantity, subtotal, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                    $stmtStone = $conn->prepare("INSERT INTO order_item_stones (order_item_id, stone_type, qty, created_at) VALUES (?, ?, ?, NOW())");

                    // Insert legacy items
                    if (!empty($legacy_items) && is_array($legacy_items)) {
                        foreach ($legacy_items as $li) {
                            // truncate sku to actual column max length to avoid DB errors
                            $li_sku = substr($li['sku'] ?? '', 0, $sku_max_len);
                            $li_price = floatval($li['price'] ?? 0);
                            $li_qty = intval($li['quantity'] ?? 1);
                            $li_sub = floatval($li['subtotal'] ?? ($li_price * $li_qty));
                            if ($stmtItem) {
                                    // attempt execute, shorten SKU progressively on data-too-long errors
                                    $attempt_sku = $li_sku;
                                    $executed = false;
                                    try {
                                        $stmtItem->bind_param('isdid', $order_id, $attempt_sku, $li_price, $li_qty, $li_sub);
                                        $stmtItem->execute();
                                        $executed = true;
                                    } catch (Exception $e) {
                                        // progressively truncate until it fits or becomes empty
                                        $orig_len = strlen($attempt_sku);
                                        $len = $orig_len;
                                        while (!$executed && $len > 0) {
                                            $len = max(0, $len - 10);
                                            $attempt_sku = substr($li_sku, 0, $len);
                                            try {
                                                $stmtItem->bind_param('isdid', $order_id, $attempt_sku, $li_price, $li_qty, $li_sub);
                                                $stmtItem->execute();
                                                $executed = true;
                                                // log that we truncated a SKU to fit
                                                if ($len < $orig_len) {
                                                    error_log("[WARN] Truncated legacy SKU for order_id={$order_id} from length {$orig_len} to {$len}");
                                                }
                                            } catch (Exception $e2) {
                                                // continue truncating
                                                continue;
                                            }
                                        }
                                        if (!$executed) {
                                            // final attempt with empty sku to avoid crash
                                            $attempt_sku = '';
                                            try {
                                                $stmtItem->bind_param('isdid', $order_id, $attempt_sku, $li_price, $li_qty, $li_sub);
                                                $stmtItem->execute();
                                                $executed = true;
                                                error_log("[WARN] Inserted legacy item with empty SKU for order_id={$order_id}");
                                            } catch (Exception $e3) {
                                                // give up and rethrow to surface the error
                                                throw $e3;
                                            }
                                        }
                                    }
                                }
                        }
                    }

                    // Insert custom session items and their stones
                    if (!empty($_SESSION['cart_items']) && is_array($_SESSION['cart_items'])) {
                        foreach ($_SESSION['cart_items'] as $ci) {
                            // truncate sku to actual column max length to avoid DB errors
                            $ci_sku = substr($ci['sku'] ?? '', 0, $sku_max_len);
                            $ci_price = floatval($ci['price'] ?? 0);
                            $ci_qty = intval($ci['quantity'] ?? 1);
                            $ci_sub = floatval($ci['subtotal'] ?? ($ci_price * $ci_qty));
                            if ($stmtItem) {
                                // attempt insertion with progressive SKU truncation similar to legacy items
                                $attempt_sku = $ci_sku;
                                $executed = false;
                                try {
                                    $stmtItem->bind_param('isdid', $order_id, $attempt_sku, $ci_price, $ci_qty, $ci_sub);
                                    $stmtItem->execute();
                                    $executed = true;
                                } catch (Exception $e) {
                                    $orig_len = strlen($attempt_sku);
                                    $len = $orig_len;
                                    while (!$executed && $len > 0) {
                                        $len = max(0, $len - 10);
                                        $attempt_sku = substr($ci_sku, 0, $len);
                                        try {
                                            $stmtItem->bind_param('isdid', $order_id, $attempt_sku, $ci_price, $ci_qty, $ci_sub);
                                            $stmtItem->execute();
                                            $executed = true;
                                            if ($len < $orig_len) {
                                                error_log("[WARN] Truncated custom SKU for order_id={$order_id} from length {$orig_len} to {$len}");
                                            }
                                        } catch (Exception $e2) {
                                            continue;
                                        }
                                    }
                                    if (!$executed) {
                                        $attempt_sku = '';
                                        try {
                                            $stmtItem->bind_param('isdid', $order_id, $attempt_sku, $ci_price, $ci_qty, $ci_sub);
                                            $stmtItem->execute();
                                            $executed = true;
                                            error_log("[WARN] Inserted custom item with empty SKU for order_id={$order_id}");
                                        } catch (Exception $e3) {
                                            throw $e3;
                                        }
                                    }
                                }
                                $order_item_id = $conn->insert_id;
                                // Insert stones for this order item
                                if (!empty($ci['stones']) && is_array($ci['stones']) && $stmtStone) {
                                    foreach ($ci['stones'] as $stone_key => $stone_qty) {
                                        $sq = intval($stone_qty);
                                        if ($sq <= 0) continue;
                                        $stmtStone->bind_param('isi', $order_item_id, $stone_key, $sq);
                                        $stmtStone->execute();
                                    }
                                }
                            }
                        }
                    }

                    if ($stmtItem) $stmtItem->close();
                    if ($stmtStone) $stmtStone->close();
                }

            $order_items_for_email = [];
            if (!empty($legacy_items) && is_array($legacy_items)) {
                foreach ($legacy_items as $li) {
                    $order_items_for_email[] = [
                        'sku' => $li['sku'] ?? '',
                        'name' => $li['name'] ?? '',
                        'price' => floatval($li['price'] ?? 0),
                        'quantity' => intval($li['quantity'] ?? 1),
                        'subtotal' => floatval($li['subtotal'] ?? 0),
                        'stones' => []
                    ];
                }
            }

            if (!empty($_SESSION['cart_items']) && is_array($_SESSION['cart_items'])) {
                foreach ($_SESSION['cart_items'] as $ci) {
                    $order_items_for_email[] = [
                        'sku' => $ci['sku'] ?? '',
                        'name' => $ci['name'] ?? 'Custom Tudung',
                        'price' => floatval($ci['price'] ?? 0),
                        'quantity' => intval($ci['quantity'] ?? 1),
                        'subtotal' => floatval($ci['subtotal'] ?? ($ci['price'] ?? 0)),
                        'stones' => !empty($ci['stones']) ? $ci['stones'] : []
                    ];
                }
            }

            $order_data = [];
            $order_data['order_no'] = $order_no;
            $order_data['id'] = $stmt->insert_id ?? null;
            $order_data['created_at'] = date('Y-m-d H:i:s');
            $order_data['name'] = $name;
            $order_data['phone'] = $phone;
            $order_data['email'] = $email;
            $order_data['member_id'] = $member_id;
            $order_data['sku'] = $sku_list;
            $order_data['items'] = $order_items_for_email;
            $order_data['subtotal_amount'] = $total_amount;
            $order_data['discount_amount'] = $discount_amount;
            $order_data['discount_percent'] = $discount_percent;
            $order_data['total_amount'] = $total_after_discount;

            if (EMAIL_ENABLED) {
                sendOrderEmail($order_data);
            }
            
            if (isset($_SESSION['flash_success'])) unset($_SESSION['flash_success']);
            if (isset($_SESSION['flash_error'])) unset($_SESSION['flash_error']);

            unset($_SESSION['cart']);
            unset($_SESSION['cart_items']);

            header('Location: order_confirm.php?order_no=' . urlencode($order_no));
            exit;
        } else {
            $error = 'Failed to create order. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <title><?php echo EVENT_NAME; ?> - Checkout</title>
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
        
        .checkout-container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        /* Header */
        .checkout-header {
            background: white;
            padding: 24px;
            border-radius: 16px;
            margin-bottom: 20px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }
        
        .checkout-header h1 {
            font-size: 26px;
            font-weight: 700;
            color: #1976d2;
            margin-bottom: 8px;
            line-height: 1.2;
        }
        
        .checkout-header p {
            color: #666;
            font-size: 15px;
            line-height: 1.4;
        }
        
        /* Error Message */
        .error {
            background: #ffebee;
            border: 2px solid #f44336;
            color: #c62828;
            padding: 16px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-weight: 600;
        }
        
        /* Mobile-First: Stack vertically */
        .checkout-grid {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        
        /* Order Summary */
        .order-summary {
            background: white;
            padding: 24px;
            border-radius: 16px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }
        
        .order-summary h3 {
            font-size: 20px;
            font-weight: 700;
            color: #333;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 2px solid #f0f0f0;
        }
        
        /* Cart Item */
        .cart-item {
            background: #fafafa;
            border: 2px solid #e3f2fd;
            border-radius: 12px;
            padding: 16px;
            margin-bottom: 16px;
            transition: all 0.3s ease;
        }
        
        .cart-item:active {
            transform: scale(0.98);
        }
        
        .item-layout {
            display: flex;
            gap: 12px;
            align-items: flex-start;
        }
        
        .item-image {
            flex-shrink: 0;
        }
        
        .item-image img {
            width: 100px;
            height: 100px;
            object-fit: cover;
            border-radius: 10px;
            border: 2px solid #e0e0e0;
        }
        
        .item-details {
            flex: 1;
        }
        
        .item-name {
            font-size: 16px;
            font-weight: 700;
            color: #1976d2;
            margin-bottom: 6px;
            line-height: 1.3;
        }
        
        .item-color {
            color: #666;
            font-size: 13px;
            margin-bottom: 6px;
        }
        
        .item-package {
            font-size: 14px;
            color: #333;
            font-weight: 600;
            padding: 6px 10px;
            background: #f5f5f5;
            border-radius: 8px;
            display: inline-block;
            margin-bottom: 8px;
        }
        
        .stone-badges {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 8px;
        }
        
        .stone-badge {
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            border: 1px solid #90caf9;
            padding: 6px 12px;
            border-radius: 16px;
            font-size: 12px;
            color: #0d47a1;
            font-weight: 600;
            white-space: nowrap;
        }
        
        .item-price {
            text-align: right;
            font-size: 18px;
            font-weight: 800;
            color: #1976d2;
            margin-top: 8px;
        }
        
        /* Order Total */
        .order-total {
            margin-top: 20px;
            padding-top: 16px;
            border-top: 2px solid #e0e0e0;
        }
        
        .total-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            font-size: 15px;
            color: #666;
        }
        
        .total-row strong {
            color: #333;
            font-weight: 600;
        }
        
        .discount-row {
            color: #f44336 !important;
            font-weight: 600;
        }
        
        .total-final {
            display: flex;
            justify-content: space-between;
            padding: 16px 0;
            margin-top: 12px;
            border-top: 2px solid #e0e0e0;
            font-size: 22px;
            font-weight: 800;
            color: #1976d2;
        }
        
        .payment-note {
            background: #fff3cd;
            border: 2px solid #ffc107;
            padding: 12px;
            border-radius: 10px;
            margin: 16px 0;
            font-size: 14px;
            color: #856404;
        }
        
        .back-link {
            display: block;
            width: 100%;
            padding: 14px;
            background: white;
            border: 2px solid #e0e0e0;
            color: #666;
            text-align: center;
            border-radius: 12px;
            text-decoration: none;
            font-weight: 600;
            margin-top: 16px;
            transition: all 0.2s ease;
            touch-action: manipulation;
        }
        
        .back-link:active {
            background: #f5f5f5;
            border-color: #1976d2;
            color: #1976d2;
        }
        
        /* Customer Form */
        .customer-form {
            background: white;
            padding: 24px;
            border-radius: 16px;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
        }
        
        .customer-form h3 {
            font-size: 20px;
            font-weight: 700;
            color: #333;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid #f0f0f0;
        }
        
        .form-group {
            margin-bottom: 16px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
            font-size: 14px;
        }
        
        .form-group label.required::after {
            content: " *";
            color: #f44336;
        }
        
        .form-group input {
            width: 100%;
            padding: 14px;
            border: 2px solid #e0e0e0;
            border-radius: 10px;
            font-size: 15px;
            transition: all 0.2s ease;
            -webkit-appearance: none;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #1976d2;
            box-shadow: 0 0 0 3px rgba(25, 118, 210, 0.1);
        }
        
        .btn-submit {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, #1976d2 0%, #1565c0 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            margin-top: 24px;
            transition: all 0.2s ease;
            box-shadow: 0 4px 12px rgba(25, 118, 210, 0.3);
            touch-action: manipulation;
        }
        
        .btn-submit:active {
            transform: scale(0.98);
            box-shadow: 0 2px 8px rgba(25, 118, 210, 0.3);
        }
        
        /* Confirmation Modal */
        #confirmOverlay {
            display: none;
            position: fixed;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.6);
            z-index: 9999;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .modal-content {
            background: white;
            border-radius: 16px;
            max-width: 420px;
            width: 100%;
            padding: 28px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.3);
            text-align: center;
        }
        
        .modal-content h3 {
            font-size: 22px;
            margin-bottom: 12px;
            color: #333;
        }
        
        .modal-content p {
            color: #666;
            margin-bottom: 24px;
            font-size: 15px;
            line-height: 1.5;
        }
        
        .modal-buttons {
            display: flex;
            gap: 12px;
            justify-content: center;
        }
        
        .modal-buttons button {
            flex: 1;
            padding: 14px 20px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 15px;
            cursor: pointer;
            transition: all 0.2s ease;
            touch-action: manipulation;
        }
        
        #confirmNo {
            background: #f5f5f5;
            border: 2px solid #e0e0e0;
            color: #666;
        }
        
        #confirmNo:active {
            background: #e0e0e0;
        }
        
        #confirmYes {
            background: #1976d2;
            border: none;
            color: white;
        }
        
        #confirmYes:active {
            background: #1565c0;
            transform: scale(0.98);
        }
        
        /* Tablet & Desktop */
        @media (min-width: 768px) {
            body {
                padding: 24px;
            }
            
            .checkout-header {
                padding: 32px;
                margin-bottom: 24px;
            }
            
            .checkout-header h1 {
                font-size: 32px;
            }
            
            .checkout-header p {
                font-size: 16px;
            }
            
            .checkout-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 24px;
            }
            
            .order-summary,
            .customer-form {
                padding: 28px;
            }
            
            .item-image img {
                width: 120px;
                height: 120px;
            }
            
            .item-name {
                font-size: 18px;
            }
            
            .item-package {
                font-size: 15px;
            }
            
            .stone-badge {
                font-size: 13px;
            }
            
            .item-price {
                font-size: 20px;
            }
        }
        
        /* Large Desktop */
        @media (min-width: 1024px) {
            .checkout-grid {
                grid-template-columns: 1.5fr 1fr;
            }
            
            .item-layout {
                gap: 16px;
            }
            
            .item-image img {
                width: 140px;
                height: 140px;
            }
        }
        
        /* Small Mobile */
        @media (max-width: 375px) {
            body {
                padding: 12px;
            }
            
            .checkout-header,
            .order-summary,
            .customer-form {
                padding: 20px;
            }
            
            .checkout-header h1 {
                font-size: 22px;
            }
            
            .cart-item {
                padding: 14px;
            }
            
            .item-image img {
                width: 90px;
                height: 90px;
            }
            
            .item-name {
                font-size: 15px;
            }
            
            .stone-badge {
                font-size: 11px;
                padding: 5px 10px;
            }
            
            .item-price {
                font-size: 16px;
            }
            
            .total-final {
                font-size: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="checkout-container">
        <!-- Header -->
        <div class="checkout-header">
            <h1>💳 Checkout</h1>
            <p>Please fill in your details to complete the order</p>
        </div>
        
        <?php if ($error): ?>
            <div class="error">⚠️ <?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="checkout-grid">
            <!-- Order Summary -->
            <div class="order-summary">
                <h3>📋 Order Summary</h3>

                <?php if (!empty($_SESSION['cart_items']) && is_array($_SESSION['cart_items'])): ?>
                    <?php foreach ($_SESSION['cart_items'] as $ci): ?>
                        <?php
                            $variant_count = 0;
                            if (!empty($ci['stones']) && is_array($ci['stones'])) {
                                foreach ($ci['stones'] as $sv) { 
                                    if (intval($sv) > 0) $variant_count++; 
                                }
                            }
                            $img = !empty($ci['image']) ? $ci['image'] : (!empty($products[$ci['sku']]['image']) ? $products[$ci['sku']]['image'] : 'https://via.placeholder.com/140x140/1976d2/FFFFFF?text=Tudung');
                        ?>
                        <div class="cart-item">
                            <div class="item-layout">
                                <div class="item-image">
                                    <img src="<?php echo htmlspecialchars($img); ?>" 
                                         alt="<?php echo htmlspecialchars($ci['name']); ?>"
                                         onerror="this.src='https://via.placeholder.com/140x140/1976d2/FFFFFF?text=Tudung'">
                                </div>
                                <div class="item-details">
                                    <div class="item-name"><?php echo htmlspecialchars($ci['name']); ?></div>
                                    <?php if (!empty($ci['color'])): ?>
                                        <div class="item-color">Color: <?php echo htmlspecialchars($ci['color']); ?></div>
                                    <?php endif; ?>
                                    <div class="item-package">
                                        📦 <?php echo intval($ci['package_qty']); ?> Crystals • <?php echo $variant_count; ?> Types
                                    </div>
                                    <?php if (!empty($ci['stones'])): ?>
                                        <div class="stone-badges">
                                            <?php foreach ($ci['stones'] as $k => $v): 
                                                if (intval($v) <= 0) continue;
                                                $label = $crystal_map[$k] ?? null;
                                                if (!$label) {
                                                    if (preg_match('/(?:stone|crystal)_(\d+)/', $k, $m)) {
                                                        $alt = 'crystal_' . intval($m[1]);
                                                        $label = $crystal_map[$alt] ?? null;
                                                    }
                                                }
                                                if (!$label) {
                                                    $label = ucwords(str_replace(['_','stone','crystal'], [' ','Stone','Crystal'], $k));
                                                }
                                            ?>
                                                <span class="stone-badge">
                                                    💎 <?php echo htmlspecialchars($label); ?>: <?php echo intval($v); ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="item-price">
                                        RM <?php echo number_format(floatval($ci['subtotal'] ?? $ci['price'] ?? 0), 2); ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <div class="order-total">
                    <div class="total-row">
                        <span>Subtotal:</span>
                        <strong>RM <?php echo number_format($total_amount, 2); ?></strong>
                    </div>
                    <?php if ($pv_discount_percent > 0): ?>
                    <div class="total-row discount-row">
                        <span>Discount (<?php echo number_format($pv_discount_percent,0); ?>%):</span>
                        <span>-RM <?php echo number_format($preview_discount_amount, 2); ?></span>
                    </div>
                    <div class="total-final">
                        <span>Total Payable:</span>
                        <span>RM <?php echo number_format($preview_total_after_discount, 2); ?></span>
                    </div>
                    <?php else: ?>
                    <div class="total-final">
                        <span>Total Amount:</span>
                        <span>RM <?php echo number_format($total_amount, 2); ?></span>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="payment-note">
                    <strong>💳 Payment Methods:</strong><br>
                    Payment QR, Online transfer, and Debit or Credit Card only.
                </div>

                <a href="cart.php" class="back-link">← Back to Cart</a>
            </div>
            
            <!-- Customer Form -->
            <div class="customer-form">
                <h3>👤 Customer Information</h3>
                <form method="POST" id="checkoutForm">
                    <div class="form-group">
                        <label for="name" class="required">Full Name</label>
                        <input type="text" id="name" name="name" required 
                               value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>"
 full name">
                    </div>
                
                    <div class="form-group">
                        <label for="phone" class="required">Phone Number</label>
                        <input type="tel" id="phone" name="phone" required 
                               value="<?php echo isset($_POST['phone']) ? htmlspecialchars($_POST['phone']) : ''; ?>"
                               placeholder="e.g., 0123456789" pattern="\d*" inputmode="numeric">
                    </div>
                    
                    <div class="form-group">
                        <label for="email" class="required">Email Address</label>
                        <input type="email" id="email" name="email" required 
                               value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>"
                               placeholder="your@email.com">
                    </div>
                    
                    <div class="form-group">
                        <label for="member_id" class="required">Member ID</label>
                        <input type="text" id="member_id" name="member_id" required
                               value="<?php echo isset($_POST['member_id']) ? htmlspecialchars($_POST['member_id']) : ''; ?>"
                               placeholder="Enter your Member ID">
                    </div>

                    <div class="form-group">
                        <label for="address" class="required">Address</label>
                        <input type="text" id="address" name="address" required
                               value="<?php echo isset($_POST['address']) ? htmlspecialchars($_POST['address']) : ''; ?>"
                               placeholder="Street address, unit no">
                    </div>

                    <div class="form-group">
                        <label for="postcode" class="required">Postcode</label>
                        <input type="text" id="postcode" name="postcode" required pattern="\d{3,10}"
                               value="<?php echo isset($_POST['postcode']) ? htmlspecialchars($_POST['postcode']) : ''; ?>"
                               placeholder="Enter postcode" inputmode="numeric">
                    </div>

                    <div class="form-group">
                        <label for="state" class="required">State</label>
                        <input type="text" id="state" name="state" required
                               value="<?php echo isset($_POST['state']) ? htmlspecialchars($_POST['state']) : ''; ?>"
                               placeholder="Enter state">
                    </div>

                    <div class="form-group">
                        <label for="country" class="required">Country</label>
                        <input type="text" id="country" name="country" required
                               value="<?php echo isset($_POST['country']) ? htmlspecialchars($_POST['country']) : ''; ?>"
                               placeholder="Enter country">
                    </div>
                    
                    <button type="submit" name="submit_order" class="btn-submit">
                        🛍️ Submit Order
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Confirmation Modal -->
    <div id="confirmOverlay">
        <div class="modal-content">
            <h3>✅ Confirm Order</h3>
            <p>Are you sure you want to submit this order? Please confirm to proceed.</p>
            <div class="modal-buttons">
                <button id="confirmNo" type="button">No, go back</button>
                <button id="confirmYes" type="button">Yes, submit</button>
            </div>
        </div>
    </div>

    <script>
    // Uppercase input handler
    (function(){
        function toUpperInput(el){
            el.addEventListener('input', function(){
                var start = el.selectionStart, end = el.selectionEnd;
                el.value = el.value.toUpperCase();
                try{ el.setSelectionRange(start, end); }catch(e){}
            });
        }

        var upperFields = ['name','member_id','address','state','country'];
        upperFields.forEach(function(id){
            var el = document.getElementById(id);
            if (el) toUpperInput(el);
        });

        var phone = document.getElementById('phone');
        if (phone){
            phone.addEventListener('input', function(){
                var cleaned = this.value.replace(/[^0-9]/g,'');
                if (cleaned !== this.value) this.value = cleaned;
            });
        }

        var postcode = document.getElementById('postcode');
        if (postcode){
            postcode.addEventListener('input', function(){
                this.value = this.value.replace(/[^0-9]/g,'');
            });
        }
    })();

    // Modal confirmation logic
    (function(){
        var form = document.getElementById('checkoutForm');
        if (!form) return;

        var overlay = document.getElementById('confirmOverlay');
        var btnYes = document.getElementById('confirmYes');
        var btnNo = document.getElementById('confirmNo');

        form.addEventListener('submit', function(e){
            if (form.dataset.confirmed === '1') return;
            e.preventDefault();
            if (overlay) overlay.style.display = 'flex';
        });

        if (btnNo) btnNo.addEventListener('click', function(){
            if (overlay) overlay.style.display = 'none';
        });

        if (btnYes) btnYes.addEventListener('click', function(){
            btnYes.disabled = true;
            var existing = form.querySelector('input[name="submit_order"]');
            if (!existing) {
                var hid = document.createElement('input');
                hid.type = 'hidden';
                hid.name = 'submit_order';
                hid.value = '1';
                form.appendChild(hid);
            }
            form.dataset.confirmed = '1';
            form.submit();
        });
    })();
    </script>
</body>
</html>


