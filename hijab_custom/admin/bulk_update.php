<?php
require '../config.php';

// Simple protection for demo - in production validate admin session properly
if (!isset($_SESSION['admin_logged_in'])) {
    header('Location: admin.php');
    exit;
}

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: admin.php');
    exit;
}

$action = $_POST['action'] ?? '';

if ($action === 'mark_all_paid_collected') {
    // Update all orders with status PAID -> COLLECTED
    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare("UPDATE orders SET status = 'COLLECTED', updated_at = NOW() WHERE status = 'PAID'");
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $conn->commit();
        // Redirect back with message
        header('Location: admin.php?bulk_updated=1&affected=' . intval($affected));
        exit;
    } catch (Exception $e) {
        $conn->rollback();
        header('Location: admin.php?bulk_updated=0&error=' . urlencode($e->getMessage()));
        exit;
    }
}

header('Location: admin.php');
exit;
