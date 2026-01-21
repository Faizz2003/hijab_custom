<?php
// Start session only if not already started to avoid duplicate session_start warnings
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
// Database name per provided schema (schema.sql creates `event_order`)
define('DB_NAME', 'event_order');
// Base site URL (used for QR links). Assumption: running under Laragon at this path.
// Change if your local dev URL differs (e.g. http://pos_crown1.test)
define('SITE_URL', 'http://localhost/pos_crown1');
define('EVENT_NAME', 'NAFESA CUSTOMIZE');
// Global discount percentage applied to all orders (e.g. 10 for 10%)
define('DISCOUNT_PERCENT', 0);

// Email settings (for development only - in production use SMTP)
define('EMAIL_ENABLED', false); // Set true if you have email configured
define('ADMIN_EMAIL', 'noreply@saudagaarasia.com');

// Create connection
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

// Function to generate QR code URL
function generateQRUrl($order_no) {
    return SITE_URL . "/order_confirm.php?order_no=" . urlencode($order_no);
}

// PV (Point Value) helpers
// Map package (number of stones) to PV value per package
function pv_value_for_package($package_qty) {
    $map = [
        60 => 70,
        120 => 110,
        180 => 160,
    ];
    $k = intval($package_qty);
    return isset($map[$k]) ? $map[$k] : 0;
}

// Determine discount percent based on PV total
// If PV < 360 => 10%, otherwise 15% (if PV == 0 => 0%)
function pv_discount_percent_from_total($pv_total) {
    $pv = floatval($pv_total);
    if ($pv <= 0) return 0.0;
    return ($pv >= 360) ? 15.0 : 10.0;
}

// Function to send email
function sendOrderEmail($order_data) {
    if (!EMAIL_ENABLED) return true; // Skip in development
    
    $to = $order_data['email'];
    $subject = "Order " . $order_data['order_no'] . " - Pending Payment";
    // Build detailed items table if items provided
    $items_html = '';
    if (!empty($order_data['items']) && is_array($order_data['items'])) {
        // load crystal names map from DB for friendly labels
        $crystal_names_map = [];
        if (isset($GLOBALS['conn'])) {
            $q = $GLOBALS['conn']->query("SELECT id, name FROM crystals");
            if ($q) {
                while ($r = $q->fetch_assoc()) {
                    $crystal_names_map['crystal_' . intval($r['id'])] = $r['name'];
                    $crystal_names_map['stone_' . intval($r['id'])] = $r['name'];
                }
            }
        }

        // Table: Item | Qty | Price | Subtotal  (remove SKU column as requested)
        $items_html .= '<table style="width:100%;border-collapse:collapse">';
        $items_html .= '<thead><tr style="background:#f5f5f5;"><th style="text-align:left;padding:8px;border:1px solid #e0e0e0">Item</th><th style="text-align:center;padding:8px;border:1px solid #e0e0e0">Qty</th><th style="text-align:right;padding:8px;border:1px solid #e0e0e0">Price</th><th style="text-align:right;padding:8px;border:1px solid #e0e0e0">Subtotal</th></tr></thead>';
        $items_html .= '<tbody>';
        foreach ($order_data['items'] as $it) {
            $iname = htmlentities($it['name'] ?? ($it['sku'] ?? ''), ENT_QUOTES, 'UTF-8');
            $iqty = intval($it['quantity'] ?? 1);
            $iprice = number_format(floatval($it['price'] ?? 0), 2);
            $isub = number_format(floatval($it['subtotal'] ?? 0), 2);
            $items_html .= '<tr>';
            $items_html .= '<td style="padding:8px;border:1px solid #e0e0e0">' . $iname;
            // stones breakdown (if any) - show friendly crystal names when possible
            if (!empty($it['stones']) && is_array($it['stones'])) {
                $items_html .= '<div style="font-size:12px;color:#555;margin-top:6px">';
                $parts = [];
                foreach ($it['stones'] as $sk => $sv) {
                    $label = null;
                    if (isset($crystal_names_map[$sk])) {
                        $label = $crystal_names_map[$sk];
                    } else {
                        // try to extract id
                        if (preg_match('/(?:stone|crystal)_(\d+)/', $sk, $m)) {
                            $alt = 'crystal_' . intval($m[1]);
                            $label = $crystal_names_map[$alt] ?? $sk;
                        } else {
                            $label = $sk;
                        }
                    }
                    $parts[] = htmlentities($label, ENT_QUOTES, 'UTF-8') . ': ' . intval($sv);
                }
                $items_html .= implode(' | ', $parts);
                $items_html .= '</div>';
            }
            $items_html .= '</td>';
            $items_html .= '<td style="text-align:center;padding:8px;border:1px solid #e0e0e0">' . $iqty . '</td>';
            $items_html .= '<td style="text-align:right;padding:8px;border:1px solid #e0e0e0">RM' . $iprice . '</td>';
            $items_html .= '<td style="text-align:right;padding:8px;border:1px solid #e0e0e0">RM' . $isub . '</td>';
            $items_html .= '</tr>';
        }
        $items_html .= '</tbody></table>';
    }

    $subtotal_line = '';
    if (isset($order_data['subtotal_amount'])) {
        $subtotal_line = '<p><strong>Subtotal:</strong> RM' . number_format(floatval($order_data['subtotal_amount']), 2) . '</p>';
    }
    $discount_line = '';
    if (!empty($order_data['discount_amount'])) {
        $discount_line = '<p><strong>Discount (' . number_format(floatval($order_data['discount_percent'] ?? 0),0) . '%):</strong> -RM' . number_format(floatval($order_data['discount_amount']), 2) . '</p>';
    }

    $message = "\n    <html>\n    <head>\n        <title>Order Confirmation</title>\n    </head>\n    <body>\n        <h2>Thank you for your order!</h2>\n        <p><strong>Order Number:</strong> " . htmlentities($order_data['order_no'], ENT_QUOTES, 'UTF-8') . "</p>\n        <p><strong>Date:</strong> " . htmlentities($order_data['created_at'], ENT_QUOTES, 'UTF-8') . "</p>\n        <p><strong>Customer:</strong> " . htmlentities($order_data['name'], ENT_QUOTES, 'UTF-8') . "</p>\n        <p><strong>Phone:</strong> " . htmlentities($order_data['phone'], ENT_QUOTES, 'UTF-8') . "</p>\n        <p><strong>Email:</strong> " . htmlentities($order_data['email'], ENT_QUOTES, 'UTF-8') . "</p>\n        " . (!empty($order_data['member_id']) ? "<p><strong>Member ID:</strong> " . htmlentities($order_data['member_id'], ENT_QUOTES, 'UTF-8') . "</p>" : "") . "\n        <hr>\n        " . $items_html . "\n        " . $subtotal_line . "\n        " . $discount_line . "\n        <p><strong>Total Payable:</strong> RM" . number_format(floatval($order_data['total_amount']), 2) . "</p>\n        <p><strong>Payment Status:</strong> Pending</p>\n        <hr>\n        <p>Please proceed to the counter and show this email or the Order QR code to make payment.</p>\n        <p>Order details: " . generateQRUrl($order_data['order_no']) . "</p>\n    </body>\n    </html>\n    ";
    
    $headers = "MIME-Version: 1.0" . "\r\n";
    $headers .= "Content-type:text/html;charset=UTF-8" . "\r\n";
    $headers .= "From: " . EVENT_NAME . " <" . ADMIN_EMAIL . ">" . "\r\n";

    // Attempt to send via PHP mail(). On many local dev environments (e.g. Laragon)
    // PHP's mail() may not be configured. Log failures so you can inspect what
    // was attempted and why it failed.
    $ok = @mail($to, $subject, $message, $headers);
    if ($ok) {
        return true;
    }

    // Log failure to PHP error log and to a local file for debugging
    $errLine = "[" . date('Y-m-d H:i:s') . "] Email send failed to: " . $to . " | Subject: " . $subject . "\n";
    error_log($errLine);
    // Save verbose info to a local file so you can inspect headers and body
    $dump = $errLine . "Headers:\n" . $headers . "\nBody:\n" . $message . "\n\n";
    @file_put_contents(__DIR__ . '/email_failures.log', $dump, FILE_APPEND | LOCK_EX);
    return false;
}
?>