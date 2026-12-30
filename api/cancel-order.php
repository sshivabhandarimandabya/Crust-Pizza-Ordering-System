<?php
// api/cancel-order.php - Cancel customer order
require_once '../includes/init.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isLoggedIn() || !isCustomer()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Please login to cancel orders']);
    exit;
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

requireCsrfApi();

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);
$order_id = $input['order_id'] ?? null;

// Validate input
if (!$order_id || !is_numeric($order_id)) {
    echo json_encode(['success' => false, 'message' => 'Invalid order ID']);
    exit;
}

$customer_id = getCurrentUserId();

try {
    // All cancellation rules (status, history, refund) live in includes/order-cancel.php
    $result = cancelCustomerOrder($conn, $order_id, $customer_id);

    if (!$result['success']) {
        echo json_encode($result);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => $result['message'],
        'order_id' => $result['order_id'],
        'order_number' => $result['order_number'],
        'refund_processed' => $result['refund_processed'],
        'refund_amount' => $result['refund_amount']
    ]);
} catch (Exception $e) {
    logError('Cancel order error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'An error occurred while cancelling your order. Please contact customer service.']);
}
?>
