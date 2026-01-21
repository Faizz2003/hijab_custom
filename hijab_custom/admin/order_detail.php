<?php
require '../config.php';

// Ensure admin session exists (same quick auto-login used in admin.php for demo)
if (session_status() === PHP_SESSION_NONE) session_start();
if (!isset($_SESSION['admin_logged_in'])) {
    $_SESSION['admin_logged_in'] = true;
}

$order_no = $_GET['no'] ?? '';

if (empty($order_no)) {
    header('Location: admin.php');
    exit;
}

// Get order details
$stmt = $conn->prepare("SELECT * FROM orders WHERE order_no = ?");
$stmt->bind_param("s", $order_no);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();

if (!$order) {
    die("Order not found");
}

// Load products map (sku -> name,image)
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

// Load crystals map
$crystal_map = [];
$rC = $conn->query("SELECT id, name FROM crystals ORDER BY display_order ASC");
if ($rC && $rC->num_rows > 0) {
    while ($cr = $rC->fetch_assoc()) {
        $crystal_map['crystal_' . intval($cr['id'])] = $cr['name'];
        $crystal_map['stone_' . intval($cr['id'])] = $cr['name'];
    }
}

// Load order items and their stones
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

// compute total items count for summary
$total_qty = 0;
foreach ($order_items as $oi) { $total_qty += intval($oi['quantity']); }

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'];
    $paid_method = $_POST['paid_method'] ?? '';
    $paid_ref = $_POST['paid_ref_last4'] ?? '';
    
    if ($action === 'mark_paid') {
        $status = 'PAID';
        $paid_time = date('Y-m-d H:i:s');
        $stmt = $conn->prepare("UPDATE orders SET status = ?, paid_method = ?, paid_ref_last4 = ?, paid_time = ?, updated_at = NOW() WHERE order_no = ?");
        $stmt->bind_param("sssss", $status, $paid_method, $paid_ref, $paid_time, $order_no);
    } elseif ($action === 'mark_collected') {
        $status = 'COLLECTED';
        $stmt = $conn->prepare("UPDATE orders SET status = ?, updated_at = NOW() WHERE order_no = ?");
        $stmt->bind_param("ss", $status, $order_no);
    }
    
    if ($stmt->execute()) {
        header("Location: order_detail.php?no=" . urlencode($order_no) . "&updated=1");
        exit;
    }
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1" name="viewport" />
    <title>Order Details - <?php echo htmlspecialchars($order_no); ?> - <?php echo htmlspecialchars(EVENT_NAME); ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="icon" href="../assets/favicon.png"/>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />
    <style>
        body { font-family: 'Inter', sans-serif; background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%); }
        .sidebar { background: linear-gradient(180deg, #1e293b 0%, #334155 100%); box-shadow: 4px 0 15px rgba(0,0,0,0.1); }
        .main-content { background: rgba(255,255,255,0.8); backdrop-filter: blur(10px); }
        .card { background: rgba(255,255,255,0.9); backdrop-filter: blur(20px); border: 1px solid rgba(255,255,255,0.2); box-shadow: 0 8px 32px rgba(0,0,0,0.1); }
        .order-container { max-width:1000px; margin: 0 auto; }
        .receipt { background: white; border: 1px solid #eee; padding: 20px; border-radius:8px; }

        /* Items table for admin receipt */
        .items-table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        .items-table th, .items-table td { padding: 10px; border-bottom: 1px solid #eee; text-align: left; vertical-align: middle; }
        .items-table th { font-size: 12px; color: #666; text-transform: uppercase; letter-spacing: 0.6px; }
        .items-table img { width: 72px; height: 72px; object-fit: cover; border-radius: 6px; border: 1px solid #e6e6e6; }
        .crystals-inline { display:flex; gap:6px; flex-wrap:wrap; }
        .crystal-badge { background: #fff; border: 1px solid #e6e6e6; padding: 4px 8px; border-radius: 12px; font-size: 12px; }

        /* Print Dialog Modal */
        .print-modal {
            display: none;
            position: fixed;
            z-index: 999;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.7);
            backdrop-filter: blur(5px);
        }
        .print-modal.active { display: flex; align-items: center; justify-content: center; }
        .print-modal-content {
            background: white;
            padding: 30px;
            border-radius: 16px;
            max-width: 400px;
            width: 90%;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        .print-option {
            border: 2px solid #e5e7eb;
            padding: 20px;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s;
            margin-bottom: 15px;
        }
        .print-option:hover {
            border-color: #ef4444;
            background: #fef2f2;
            transform: translateY(-2px);
        }
        .print-option i {
            font-size: 32px;
            color: #ef4444;
            margin-bottom: 10px;
        }

        /* 58mm Thermal Receipt Print Styles */
        @media print {
            @page {
                margin: 0;
            }
            body.print-58mm {
                margin: 0;
                padding: 0;
                background: white !important;
            }
            body.print-58mm * {
                visibility: hidden;
            }
            body.print-58mm #receipt-58mm,
            body.print-58mm #receipt-58mm * {
                visibility: visible;
            }
            body.print-58mm #receipt-58mm {
                position: absolute;
                left: 0;
                top: 0;
                width: 58mm;
                padding: 5mm;
                margin: 0;
            }
        }

        /* A4 Receipt Print Styles */
        @media print {
            body.print-a4 {
                background: white !important;
            }
            body.print-a4 * {
                visibility: hidden;
            }
            body.print-a4 #receipt-a4,
            body.print-a4 #receipt-a4 * {
                visibility: visible;
            }
            body.print-a4 #receipt-a4 {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                padding: 20mm;
                margin: 0;
            }
        }

        /* 58mm Receipt Design */
        #receipt-58mm {
            display: none;
            width: 58mm;
            font-family: 'Courier New', monospace;
            font-size: 10px;
            line-height: 1.4;
        }
        #receipt-58mm .header {
            text-align: center;
            border-bottom: 1px dashed #000;
            padding-bottom: 8px;
            margin-bottom: 8px;
        }
        #receipt-58mm .logo {
            font-size: 16px;
            font-weight: bold;
            margin-bottom: 4px;
        }
        #receipt-58mm .divider {
            border-bottom: 1px dashed #000;
            margin: 8px 0;
        }
        #receipt-58mm .item-row {
            margin-bottom: 6px;
        }
        #receipt-58mm .crystals {
            font-size: 8px;
            color: #666;
            margin-left: 10px;
        }
        #receipt-58mm .total-section {
            border-top: 1px dashed #000;
            padding-top: 8px;
            margin-top: 8px;
            font-weight: bold;
        }
        #receipt-58mm .footer {
            text-align: center;
            margin-top: 10px;
            font-size: 9px;
        }

        /* A4 Receipt Design */
        #receipt-a4 {
            display: none;
            max-width: 800px;
            margin: 0 auto;
            background: white;
            padding: 40px;
            font-family: 'Inter', sans-serif;
        }
        #receipt-a4 .header-a4 {
            text-align: center;
            border-bottom: 3px solid #ef4444;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        #receipt-a4 .logo-a4 {
            font-size: 28px;
            font-weight: bold;
            color: #ef4444;
            margin-bottom: 5px;
        }
        #receipt-a4 .invoice-title {
            font-size: 32px;
            font-weight: bold;
            color: #1f2937;
            margin-bottom: 10px;
        }
        #receipt-a4 .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }
        #receipt-a4 .info-box {
            background: #f9fafb;
            padding: 20px;
            border-radius: 8px;
        }
        #receipt-a4 .info-label {
            font-size: 11px;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }
        #receipt-a4 .info-value {
            font-size: 14px;
            color: #1f2937;
            font-weight: 500;
        }
        #receipt-a4 table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
        }
        #receipt-a4 th {
            background: #f3f4f6;
            padding: 12px;
            text-align: left;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #6b7280;
            border-bottom: 2px solid #e5e7eb;
        }
        #receipt-a4 td {
            padding: 15px 12px;
            border-bottom: 1px solid #e5e7eb;
            font-size: 13px;
        }
        #receipt-a4 .total-row {
            background: #fef2f2;
            font-weight: bold;
            font-size: 16px;
        }
        #receipt-a4 .total-row td {
            padding: 20px 12px;
            border-bottom: none;
        }
        #receipt-a4 .footer-a4 {
            text-align: center;
            margin-top: 40px;
            padding-top: 20px;
            border-top: 2px dashed #e5e7eb;
            color: #6b7280;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <!-- Print Format Selection Modal -->
    <div id="printModal" class="print-modal">
        <div class="print-modal-content">
            <h2 style="font-size: 24px; font-weight: bold; margin-bottom: 20px; text-align: center;">
                <i class="fas fa-print" style="color: #ef4444;"></i> Print Receipt
            </h2>
            
            <div class="print-option" onclick="printReceipt('58mm')">
                <div style="text-align: center;">
                    <i class="fas fa-receipt"></i>
                    <h3 style="font-weight: 600; font-size: 16px; margin-bottom: 5px;">58mm Thermal Printer</h3>
                    <p style="color: #6b7280; font-size: 13px;">Untuk thermal printer / POS printer</p>
                </div>
            </div>

            <div class="print-option" onclick="printReceipt('a4')">
                <div style="text-align: center;">
                    <i class="fas fa-file-invoice"></i>
                    <h3 style="font-weight: 600; font-size: 16px; margin-bottom: 5px;">A4 Paper</h3>
                    <p style="color: #6b7280; font-size: 13px;">Untuk printer biasa / cetak A4</p>
                </div>
            </div>

            <button onclick="closeModal()" style="width: 100%; padding: 12px; background: #e5e7eb; border: none; border-radius: 8px; cursor: pointer; font-weight: 500; margin-top: 10px;">
                Cancel
            </button>
        </div>
    </div>

    <!-- 58mm Thermal Receipt (Hidden, for print only) -->
    <div id="receipt-58mm">
        <div class="header">
            <div style="font-size: 9px;">RESIT PEMBELIAN / SALES RECEIPT</div>
        </div>

        <div style="margin-bottom: 8px;">
            <div><strong>Order No:</strong> <?php echo htmlspecialchars($order['order_no']); ?></div>
            <div><strong>Date:</strong> <?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?></div>
        </div>

        <div class="divider"></div>

        <div style="margin-bottom: 8px;">
            <div><strong>Customer:</strong></div>
            <div><?php echo htmlspecialchars($order['name']); ?></div>
            <div><?php echo htmlspecialchars($order['phone']); ?></div>
            <?php if (!empty($order['member_id'])): ?>
                <div>Member: <?php echo htmlspecialchars($order['member_id']); ?></div>
            <?php endif; ?>
        </div>

        <div class="divider"></div>

        <?php foreach ($order_items as $it): 
            $pname = $products[$it['sku']]['name'] ?? $it['sku'];
        ?>
            <div class="item-row">
                <div><strong><?php echo htmlspecialchars($pname); ?></strong></div>
                <?php if (!empty($it['stones'])): ?>
                    <div class="crystals">
                        <?php foreach ($it['stones'] as $s): 
                            $stype = $s['stone_type']; 
                            $sqty = intval($s['qty']);
                            $label = $crystal_map[$stype] ?? $stype;
                        ?>
                            • <?php echo htmlspecialchars($label); ?>: <?php echo $sqty; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <div style="display: flex; justify-content: space-between; margin-top: 3px;">
                    <span><?php echo intval($it['quantity']); ?> x RM<?php echo number_format(floatval($it['price']), 2); ?></span>
                    <span>RM<?php echo number_format(floatval($it['subtotal']), 2); ?></span>
                </div>
            </div>
        <?php endforeach; ?>

        <div class="total-section">
            <div style="display: flex; justify-content: space-between; font-size: 12px;">
                <span>Subtotal:</span>
                <span>RM<?php echo number_format($order['subtotal_amount'] ?? 0, 2); ?></span>
            </div>
            <?php
                // Always show discount line (show 0.00 if none). Use discount_percent fallback if available.
                $disc_amt = floatval($order['discount_amount'] ?? 0.0);
                $disc_pct = floatval($order['discount_percent'] ?? ($order['pv_calculated_percent'] ?? 0));
            ?>
            <div style="display: flex; justify-content: space-between; font-size: 12px;">
                <span>Discount (<?php echo number_format($disc_pct, 0); ?>%):</span>
                <span>-RM<?php echo number_format($disc_amt, 2); ?></span>
            </div>
            <div style="display: flex; justify-content: space-between; font-size: 12px; font-weight:700; color:#ef4444; margin-top:6px;">
                <span>Total Payable:</span>
                <span>RM<?php echo number_format($order['total_amount'], 2); ?></span>
            </div>
        </div>

        <div class="divider"></div>

        <div style="margin-bottom: 8px;">
            <div><strong>Status:</strong> <?php echo htmlspecialchars($order['status']); ?></div>
            <?php if ($order['status'] === 'PAID' && !empty($order['paid_method'])): ?>
                <div>Bayaran: <?php echo htmlspecialchars($order['paid_method']); ?></div>
            <?php endif; ?>
        </div>

        <div class="footer">
            <div>Terima Kasih / Thank You</div>
            <div>━━━━━━━━━━━━━━━━━━━</div>
            <div><?php echo date('d/m/Y H:i:s'); ?></div>
        </div>
    </div>

    <!-- A4 Receipt (Hidden, for print only) -->
    <div id="receipt-a4">
        <div class="header-a4">
            <div class="invoice-title">INVOICE :<?php echo htmlspecialchars($order['order_no']); ?></div>
            <div style="color: #6b7280; font-size: 14px;">Sales Receipt</div>
        </div>

        <div class="info-grid">
            <div class="info-box">
                <div class="info-label">Invoice No</div>
                <div class="info-value" style="font-size: 18px; color: #ef4444;"><?php echo htmlspecialchars($order['order_no']); ?></div>
                
                <div class="info-label" style="margin-top: 15px;">Date</div>
                <div class="info-value"><?php echo date('d F Y, H:i', strtotime($order['created_at'])); ?></div>

                <div class="info-label" style="margin-top: 15px;">Status</div>
                <div class="info-value">
                    <span style="background: <?php echo $order['status']==='PENDING' ? '#fef3c7' : ($order['status']==='PAID' ? '#dbeafe' : '#f3f4f6'); ?>; color: <?php echo $order['status']==='PENDING' ? '#92400e' : ($order['status']==='PAID' ? '#1e40af' : '#374151'); ?>; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600;">
                        <?php echo htmlspecialchars($order['status']); ?>
                    </span>
                </div>
            </div>

            <div class="info-box">
                <div class="info-label">Customer Information</div>
                <div class="info-value" style="font-size: 16px; margin-bottom: 10px;"><?php echo htmlspecialchars($order['name']); ?></div>
                
                <div class="info-label">Phone</div>
                <div class="info-value" style="margin-bottom: 10px;"><?php echo htmlspecialchars($order['phone']); ?></div>

                <?php if (!empty($order['member_id'])): ?>
                    <div class="info-label">Member ID</div>
                    <div class="info-value"><?php echo htmlspecialchars($order['member_id']); ?></div>
                <?php endif; ?>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th style="width: 40%;">Item Description</th>
                    <th>Crystals</th>
                    <th style="text-align: center; width: 10%;">Qty</th>
                    <th style="text-align: right; width: 15%;">Unit Price</th>
                    <th style="text-align: right; width: 15%;">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($order_items)): ?>
                    <?php foreach ($order_items as $it):
                        $pname = $products[$it['sku']]['name'] ?? $it['sku'];
                    ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($pname); ?></strong>
                                <?php if (!empty($it['stones'])): ?>
                                    <div style="font-size:12px;color:#555;margin-top:6px;">
                                        <?php foreach ($it['stones'] as $s):
                                            $stype = $s['stone_type']; $sqty = intval($s['qty']);
                                            $label = $crystal_map[$stype] ?? $stype;
                                            echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . ': ' . intval($sqty) . ' '; 
                                        endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($it['stones'])): foreach ($it['stones'] as $s):
                                    $stype = $s['stone_type']; $sqty = intval($s['qty']);
                                    $label = $crystal_map[$stype] ?? $stype;
                                ?>
                                    <div style="font-size:12px"><?php echo htmlspecialchars($label); ?>: <?php echo $sqty; ?></div>
                                <?php endforeach; else: ?>
                                    <span style="color: #9ca3af;">—</span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align: center;"><?php echo intval($it['quantity']); ?></td>
                            <td style="text-align: right;">RM<?php echo number_format(floatval($it['price']), 2); ?></td>
                            <td style="text-align: right; font-weight: 600;">RM<?php echo number_format(floatval($it['subtotal']), 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="5"><span style="color: #9ca3af;">No items</span></td></tr>
                <?php endif; ?>
                <?php
                    $disc_amt = floatval($order['discount_amount'] ?? 0.0);
                    $disc_pct = floatval($order['discount_percent'] ?? ($order['pv_calculated_percent'] ?? 0));
                    $subtotal = floatval($order['subtotal_amount'] ?? 0.0);
                ?>
                <tr>
                    <td colspan="4" style="text-align: right;">Subtotal:</td>
                    <td style="text-align: right;">RM<?php echo number_format($subtotal, 2); ?></td>
                </tr>
                <tr>
                    <td colspan="4" style="text-align: right;">Discount (<?php echo number_format($disc_pct, 0); ?>%):</td>
                    <td style="text-align: right;">-RM<?php echo number_format($disc_amt, 2); ?></td>
                </tr>
                <tr class="total-row">
                    <td colspan="4" style="text-align: right; color: #ef4444; font-weight:700;">Total Payable:</td>
                    <td style="text-align: right; color: #ef4444; font-weight:700;">RM<?php echo number_format($order['total_amount'], 2); ?></td>
                </tr>
            </tbody>
        </table>

        <?php if ($order['status'] === 'PAID' && !empty($order['paid_method'])): ?>
            <div style="background: #f0fdf4; padding: 15px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #22c55e;">
                <div style="font-weight: 600; margin-bottom: 5px;">Payment Information</div>
                <div style="font-size: 13px; color: #166534;">
                    Method: <?php echo htmlspecialchars($order['paid_method']); ?>
                    <?php if (!empty($order['paid_ref_last4'])): ?>
                        | Ref: <?php echo htmlspecialchars($order['paid_ref_last4']); ?>
                    <?php endif; ?>
                    <?php if (!empty($order['paid_time'])): ?>
                        | Paid: <?php echo date('d/m/Y H:i', strtotime($order['paid_time'])); ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="footer-a4">
            <div style="font-weight: 600; margin-bottom: 10px;">Terima Kasih / Thank You for Your Purchase</div>
            <div>Sila simpan resit ini untuk rujukan / Please keep this receipt for your records</div>
            <div style="margin-top: 10px; font-size: 11px;">Printed on <?php echo date('d F Y, H:i:s'); ?></div>
        </div>
    </div>

    <div id="sidebar" class="sidebar fixed left-0 top-0 h-full w-64 z-40 md:translate-x-0">
        <div class="p-6 border-b border-slate-600">
            <div class="flex items-center space-x-3">
                <img src="../assets/logo-putih-sasia.png" alt="Logo" class="w-10 h-10">
                <div>
                    <h2 class="text-white font-bold text-lg">Admin Portal</h2>
                    <p class="text-slate-300 text-xs">Collection Management</p>
                </div>
            </div>
        </div>
        <nav class="p-4">
            <ul class="space-y-2">
                <li>
                    <a href="admin.php" class="nav-item active flex items-center space-x-3 text-white p-3 rounded-lg">
                        <i class="fas fa-dashboard w-5"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
            </ul>
        </nav>
        <div class="absolute bottom-0 left-0 right-0 p-4 border-t border-slate-600">
            <div class="flex items-center space-x-3 text-white mb-3">
                <div class="w-8 h-8 bg-red-500 rounded-full flex items-center justify-center">
                    <i class="fas fa-user text-sm"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-medium truncate">Admin</p>
                    <p class="text-xs text-slate-300 truncate">Administrator</p>
                </div>
            </div>
            <a href="logout.php" class="block w-full bg-red-600 hover:bg-red-700 text-white text-center py-2 rounded-lg transition-colors duration-200">
                <i class="fas fa-sign-out-alt mr-2"></i>Logout
            </a>
        </div>
    </div>

    <div class="md:ml-64 min-h-screen">
        <header class="main-content bg-white shadow-sm border-b border-gray-200 px-6 py-4">
            <div class="flex justify-between items-center">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">Order Details</h1>
                    <p class="text-gray-600 text-sm"><?php echo htmlspecialchars(EVENT_NAME); ?></p>
                </div>
                <div class="flex items-center space-x-4">
                    <div class="text-right">
                        <p class="text-sm font-medium text-gray-900">Admin</p>
                        <p class="text-xs text-gray-500">Administrator</p>
                    </div>
                    <div class="w-10 h-10 bg-gradient-to-br from-red-500 to-red-600 rounded-full flex items-center justify-center">
                        <i class="fas fa-user text-white text-sm"></i>
                    </div>
                </div>
            </div>
        </header>

        <div class="p-6 order-container">
            <div class="card rounded-2xl p-6 mb-6">
                <?php if (isset($_GET['updated'])): ?>
                    <div class="p-3 mb-4 bg-green-50 border border-green-100 text-green-800 rounded-lg">✅ Order status updated successfully!</div>
                <?php endif; ?>

                <div class="flex justify-between items-center mb-4">
                    <div>
                        <h2 class="text-xl font-bold">Order: <?php echo htmlspecialchars($order['order_no']); ?></h2>
                        <div class="text-sm text-gray-500"><?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?></div>
                    </div>
                    <div>
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-semibold <?php echo $order['status']==='PENDING' ? 'bg-yellow-100 text-yellow-800' : ($order['status']==='PAID' ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-800'); ?>">
                            <?php echo htmlspecialchars($order['status']); ?>
                        </span>
                    </div>
                </div>

                <div class="grid md:grid-cols-2 gap-6">
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <h3 class="font-semibold mb-3">Customer</h3>
                        <div class="text-sm text-gray-700">Name: <?php echo htmlspecialchars($order['name']); ?></div>
                        <div class="text-sm text-gray-700">Phone: <?php echo htmlspecialchars($order['phone']); ?></div>
                        <div class="text-sm text-gray-700">Email: <?php echo htmlspecialchars($order['email']); ?></div>
                        <?php if (!empty($order['member_id'])): ?><div class="text-sm text-gray-700">Member ID: <?php echo htmlspecialchars($order['member_id']); ?></div><?php endif; ?>
                    </div>

                    <div class="bg-gray-50 p-4 rounded-lg">
                        <h3 class="font-semibold mb-3">Order</h3>
                        <div class="text-sm text-gray-700">Items: <?php echo intval($total_qty ?: $order['quantity']); ?></div>
                        <div class="text-sm text-gray-700 font-bold text-red-600">Total: RM<?php echo number_format($order['total_amount'],2); ?></div>
                    </div>
                </div>

                <?php if ($order['status'] === 'PENDING'): ?>
                    <div class="mt-6 p-4 bg-yellow-50 rounded-lg">
                        <h3 class="font-semibold mb-2">Mark as Paid</h3>
                        <form method="POST" class="space-y-3">
                            <div>
                                <label class="block text-sm font-medium">Payment Method</label>
                                <select name="paid_method" required class="mt-1 block w-full rounded-md border-gray-300">
                                    <option value="">Select method</option>
                                    <option value="Debit Card">Debit Card</option>
                                    <option value="Credit Card">Credit Card</option>
                                    <option value="QR Payment">QR Payment</option>
                                    <option value="Online Transfer">Online Transfer</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium">Reference Last 4</label>
                                <input type="text" name="paid_ref_last4" maxlength="10" class="mt-1 block w-full rounded-md border-gray-300" placeholder="Last 4 digits or screenshot ref">
                            </div>
                            <div>
                                <button type="submit" name="action" value="mark_paid" class="bg-blue-600 text-white px-4 py-2 rounded-md font-semibold">✅ Mark as PAID</button>
                            </div>
                        </form>
                    </div>
                <?php elseif ($order['status'] === 'PAID'): ?>
                    <div class="mt-6 p-4 bg-green-50 rounded-lg">
                        <h3 class="font-semibold mb-2">Mark as Collected</h3>
                        <form method="POST">
                            <button type="submit" name="action" value="mark_collected" class="bg-green-600 text-white px-4 py-2 rounded-md font-semibold">📦 Mark as COLLECTED</button>
                        </form>
                        <?php
                            // WhatsApp reminder link
                            $raw_phone = preg_replace('/[^0-9+]/', '', $order['phone'] ?? '');
                            $wa_phone = $raw_phone;
                            if ($wa_phone !== '' && strpos($wa_phone, '+') !== 0) {
                                if (strpos($wa_phone, '0') === 0) {
                                    $wa_phone = '60' . substr($wa_phone, 1);
                                }
                            }
                            $wa_msg = rawurlencode("Hello, your order " . ($order['order_no'] ?? '') . " is ready for pickup. Invoice: " . ($order['order_no'] ?? '') . "\nPlease bring this invoice when collecting. Thank you.");
                            $wa_link = ($wa_phone !== '') ? ('https://wa.me/' . $wa_phone . '?text=' . $wa_msg) : '#';
                        ?>
                        <div class="mt-3">
                            <a href="<?php echo htmlspecialchars($wa_link); ?>" target="_blank" class="inline-block bg-yellow-400 text-white px-3 py-2 rounded-md" rel="noopener noreferrer"><i class="fab fa-whatsapp mr-2"></i>Send Reminder</a>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="mt-6">
                    <div class="receipt">
                        <div class="text-center mb-3"><strong><?php echo EVENT_NAME; ?></strong><div class="text-sm text-gray-500">Order Receipt</div></div>
                        <div class="grid grid-cols-2 gap-2 text-sm">
                            <div>Order No:</div><div class="text-right"><?php echo htmlspecialchars($order['order_no']); ?></div>
                            <div>Date:</div><div class="text-right"><?php echo date('d/m/Y H:i', strtotime($order['created_at'])); ?></div>
                            <div>Customer:</div><div class="text-right"><?php echo htmlspecialchars($order['name']); ?></div>
                            <div>Phone:</div><div class="text-right"><?php echo htmlspecialchars($order['phone']); ?></div>
                        </div>

                        <hr class="my-3">

                        <?php if (!empty($order_items)): ?>
                            <table class="items-table">
                                <thead>
                                    <tr>
                                        <th>Item</th>
                                        <th>Crystals</th>
                                        <th style="text-align:right">Qty</th>
                                        <th style="text-align:right">Unit</th>
                                        <th style="text-align:right">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($order_items as $it):
                                        $img = $products[$it['sku']]['image'] ?? null;
                                        $pname = $products[$it['sku']]['name'] ?? $it['sku'];
                                        $unit_price = number_format(floatval($it['price'] ?? 0), 2);
                                    ?>
                                        <tr>
                                            <td>
                                                    <div>
                                                        <div class="font-semibold"><?php echo htmlspecialchars($pname); ?></div>
                                                    </div>
                                                </td>
                                            <td>
                                                <div class="crystals-inline">
                                                    <?php if (!empty($it['stones'])): foreach ($it['stones'] as $s):
                                                        $stype = $s['stone_type']; $sqty = intval($s['qty']);
                                                        $label = $crystal_map[$stype] ?? null;
                                                        if (!$label) {
                                                            if (preg_match('/(?:stone|crystal)_(\d+)/', $stype, $m)) {
                                                                $alt = 'crystal_' . intval($m[1]);
                                                                $label = $crystal_map[$alt] ?? $stype;
                                                            } else { $label = $stype; }
                                                        }
                                                    ?>
                                                        <span class="crystal-badge"><?php echo htmlspecialchars($label); ?>: <?php echo $sqty; ?></span>
                                                    <?php endforeach; else: ?>
                                                        <span class="text-xs text-gray-500">—</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td style="text-align:right"><?php echo intval($it['quantity']); ?></td>
                                            <td style="text-align:right">RM<?php echo $unit_price; ?></td>
                                            <td style="text-align:right" class="font-bold text-red-600">RM<?php echo number_format(floatval($it['subtotal']), 2); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="text-sm text-gray-500">No itemized lines found for this order.</div>
                        <?php endif; ?>

                        <div class="mt-3 text-sm">
                            <?php
                                $disc_amt = floatval($order['discount_amount'] ?? 0.0);
                                $disc_pct = floatval($order['discount_percent'] ?? ($order['pv_calculated_percent'] ?? 0));
                            ?>
                            <div><strong>Subtotal:</strong> RM<?php echo number_format($order['subtotal_amount'] ?? 0, 2); ?></div>
                            <div><strong>Discount (<?php echo number_format($disc_pct, 0); ?>%):</strong> -RM<?php echo number_format($disc_amt, 2); ?></div>
                            <div class="mt-2 text-right text-lg font-bold text-red-600">Total Payable: RM<?php echo number_format($order['total_amount'], 2); ?></div>
                        </div>

                        <div class="mt-3 text-sm">Status: <?php echo htmlspecialchars($order['status']); ?></div>
                        <?php if (!empty($order['member_id'])): ?><div class="text-sm">Member ID: <?php echo htmlspecialchars($order['member_id']); ?></div><?php endif; ?>
                    </div>
                </div>

                <div class="mt-4 flex gap-3">
                    <a href="admin.php" class="px-4 py-2 bg-gray-200 rounded-md">← Back to Dashboard</a>
                    <button onclick="openPrintModal()" class="px-4 py-2 bg-red-600 text-white rounded-md font-semibold hover:bg-red-700">🖨️ Print Receipt</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        function openPrintModal() {
            document.getElementById('printModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('printModal').classList.remove('active');
        }

        function printReceipt(format) {
            closeModal();
            
            if (format === '58mm') {
                // Show 58mm receipt
                document.getElementById('receipt-58mm').style.display = 'block';
                document.getElementById('receipt-a4').style.display = 'none';
                document.body.classList.add('print-58mm');
                document.body.classList.remove('print-a4');
            } else {
                // Show A4 receipt
                document.getElementById('receipt-58mm').style.display = 'none';
                document.getElementById('receipt-a4').style.display = 'block';
                document.body.classList.add('print-a4');
                document.body.classList.remove('print-58mm');
            }
            
            // Small delay to ensure styles are applied
            setTimeout(function() {
                window.print();
                
                // Hide receipts after print dialog closes
                setTimeout(function() {
                    document.getElementById('receipt-58mm').style.display = 'none';
                    document.getElementById('receipt-a4').style.display = 'none';
                    document.body.classList.remove('print-58mm', 'print-a4');
                }, 100);
            }, 100);
        }

        // Close modal when clicking outside
        document.getElementById('printModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
    </script>

</body>
</html>