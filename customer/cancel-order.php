<?php
// customer/cancel-order.php - Cancel a customer order (POST + CSRF protected)
require_once '../includes/init.php';

// Check if user is logged in and is a customer
if (!isLoggedIn() || !isCustomer()) {
    setFlashMessage('Please login to manage your orders.', 'info');
    redirect('../login.php');
}

// Only accept POST with a valid CSRF token
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    setFlashMessage('Invalid request. Please try again.', 'error');
    redirect('orders.php');
}

$customer_id = getCurrentUserId();
$order_id = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;

if ($order_id <= 0) {
    setFlashMessage('Invalid order ID.', 'error');
    redirect('orders.php');
}

try {
    // All cancellation rules (status, history, refund) live in includes/order-cancel.php
    $result = cancelCustomerOrder($conn, $order_id, $customer_id);
    setFlashMessage($result['message'], $result['success'] ? 'success' : 'error');
} catch (Exception $e) {
    logError('Cancel order error: ' . $e->getMessage());
    setFlashMessage('Could not cancel the order. Please contact support.', 'error');
}

redirect('orders.php');
?>
