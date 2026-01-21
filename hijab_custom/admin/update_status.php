<?php
require '../config.php';

$order_no = $_GET['no'] ?? '';
$status = $_GET['status'] ?? '';

if (empty($order_no) || empty($status)) {
    header('Location: admin.php');
    exit;
}

// Validate status
$allowed_statuses = ['PAID', 'COLLECTED'];
if (!in_array($status, $allowed_statuses)) {
    die("Invalid status");
}

// Get current order status
$stmt = $conn->prepare("SELECT status FROM orders WHERE order_no = ?");
$stmt->bind_param("s", $order_no);
$stmt->execute();
$result = $stmt->get_result();
$order = $result->fetch_assoc();

if (!$order) {
    die("Order not found");
}

// Validate status transition
if ($order['status'] === 'PAID' && $status === 'PAID') {
    die("Order is already PAID");
}

if ($order['status'] === 'COLLECTED') {
    die("Order is already COLLECTED");
}

if ($order['status'] === 'PENDING' && $status === 'COLLECTED') {
    die("Cannot mark as COLLECTED before PAID");
}

// Update status
if ($status === 'PAID') {
    $paid_time = date('Y-m-d H:i:s');
    $update_stmt = $conn->prepare("UPDATE orders SET status = ?, paid_time = ?, updated_at = NOW() WHERE order_no = ?");
    $update_stmt->bind_param("sss", $status, $paid_time, $order_no);
} else {
    $update_stmt = $conn->prepare("UPDATE orders SET status = ?, updated_at = NOW() WHERE order_no = ?");
    $update_stmt->bind_param("ss", $status, $order_no);
}

if ($update_stmt->execute()) {
    header("Location: order_detail.php?no=" . urlencode($order_no) . "&updated=1");
} else {
    echo "Error updating status: " . $conn->error;
}
?>