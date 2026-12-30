<?php
// customer/order-details.php - Customer Order Details Page
require_once '../includes/init.php';

// Check if user is logged in and is a customer
if (!isLoggedIn() || !isCustomer()) {
    setFlashMessage('Please login to view your order details.', 'info');
    redirect('../login.php');
}

$customer_id = getCurrentUserId();
$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;

if ($order_id <= 0) {
    setFlashMessage('Invalid order ID.', 'error');
    redirect('orders.php');
}

// Fetch the order only if it belongs to this customer
$stmt = $conn->prepare("
    SELECT o.*, l.store_name, l.address as store_address, l.city as store_city,
           l.phone as store_phone, os.status_name, os.status_id
    FROM orders o
    JOIN locations l ON o.location_id = l.location_id
    JOIN order_statuses os ON o.order_status_id = os.status_id
    WHERE o.order_id = ? AND o.customer_id = ?
");
$stmt->bind_param("ii", $order_id, $customer_id);
$stmt->execute();
$order_details = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order_details) {
    setFlashMessage('Order not found or you do not have permission to view it.', 'error');
    redirect('orders.php');
}

// Fetch order items
$items_stmt = $conn->prepare("
    SELECT oi.*, p.image_url
    FROM order_items oi
    LEFT JOIN products p ON oi.product_id = p.product_id
    WHERE oi.order_id = ?
    ORDER BY oi.order_item_id
");
$items_stmt->bind_param("i", $order_id);
$items_stmt->execute();
$order_items = $items_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$items_stmt->close();

// Fetch status history
$history_stmt = $conn->prepare("
    SELECT osh.*, os.status_name
    FROM order_status_history osh
    JOIN order_statuses os ON osh.status_id = os.status_id
    WHERE osh.order_id = ?
    ORDER BY osh.created_at ASC
");
$history_stmt->bind_param("i", $order_id);
$history_stmt->execute();
$status_history = $history_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$history_stmt->close();

// Include header
$current_page = 'orders.php';
include '../templates/header2.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Details - <?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo ASSETS_PATH; ?>css/main.css">
    <link rel="stylesheet" href="css/orders.css">
</head>
<body>
    <div class="orders-container">
        <div class="page-header">
            <h1>Order #<?php echo e($order_details['order_number']); ?></h1>
            <a href="orders.php" class="btn btn-secondary">← Back to Orders</a>
        </div>

        <div class="order-card" style="margin-bottom: 20px;">
            <div class="order-header">
                <div class="order-info">
                    <div class="order-number"><?php echo $order_details['order_type'] === 'delivery' ? '🚚 Delivery' : '🏪 Pickup'; ?></div>
                    <div class="order-date">Placed on <?php echo date('F j, Y \a\t g:i A', strtotime($order_details['created_at'])); ?></div>
                </div>
                <div class="order-status">
                    <div class="status-badge status-<?php echo strtolower(str_replace(' ', '-', $order_details['status_name'])); ?>">
                        <?php echo e($order_details['status_name']); ?>
                    </div>
                    <div class="order-total"><?php echo formatPrice($order_details['total_amount']); ?></div>
                </div>
            </div>

            <div style="padding: 20px; display: grid; gap: 15px;">
                <div>
                    <strong>Payment:</strong>
                    <?php echo ucfirst(str_replace('_', ' ', $order_details['payment_method'])); ?>
                    (<?php echo e(ucfirst($order_details['payment_status'])); ?>)
                </div>

                <?php if ($order_details['order_type'] === 'delivery'): ?>
                <div>
                    <strong>📍 Delivery Address:</strong><br>
                    <?php echo e($order_details['delivery_address']); ?><br>
                    <?php echo e($order_details['delivery_city'] . ', ' . $order_details['delivery_state'] . ' ' . $order_details['delivery_postal_code']); ?>
                </div>
                <?php else: ?>
                <div>
                    <strong>🏪 Pickup Location:</strong><br>
                    <?php echo e($order_details['store_name']); ?><br>
                    <?php echo e($order_details['store_address'] . ', ' . $order_details['store_city']); ?><br>
                    📞 <?php echo e($order_details['store_phone']); ?>
                </div>
                <?php endif; ?>

                <?php if (!empty($order_details['special_instructions'])): ?>
                <div>
                    <strong>📝 Special Instructions:</strong><br>
                    <?php echo e($order_details['special_instructions']); ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="order-card" style="margin-bottom: 20px;">
            <div class="order-header">
                <div class="order-info">
                    <div class="order-number">🍕 Items</div>
                </div>
            </div>
            <div style="padding: 20px;">
                <?php foreach ($order_items as $item): ?>
                <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                    <span>
                        <?php echo (int)$item['quantity']; ?>x <?php echo e($item['item_name']); ?>
                        <?php if ($item['item_type'] === 'custom'): ?><em>(Custom)</em><?php endif; ?>
                    </span>
                    <span style="font-weight: 600;"><?php echo formatPrice($item['total_price']); ?></span>
                </div>
                <?php endforeach; ?>

                <hr style="margin: 15px 0; border: none; border-top: 1px solid #eeeeee;">
                <div style="display: flex; justify-content: space-between;"><span>Subtotal</span><span><?php echo formatPrice($order_details['subtotal']); ?></span></div>
                <div style="display: flex; justify-content: space-between;"><span>GST</span><span><?php echo formatPrice($order_details['tax_amount']); ?></span></div>
                <?php if ($order_details['delivery_fee'] > 0): ?>
                <div style="display: flex; justify-content: space-between;"><span>Delivery Fee</span><span><?php echo formatPrice($order_details['delivery_fee']); ?></span></div>
                <?php endif; ?>
                <div style="display: flex; justify-content: space-between; font-weight: 700; margin-top: 8px;"><span>Total</span><span><?php echo formatPrice($order_details['total_amount']); ?></span></div>
            </div>
        </div>

        <?php if (!empty($status_history)): ?>
        <div class="order-card">
            <div class="order-header">
                <div class="order-info">
                    <div class="order-number">📋 Status History</div>
                </div>
            </div>
            <div style="padding: 20px;">
                <?php foreach ($status_history as $entry): ?>
                <div style="margin-bottom: 12px;">
                    <strong><?php echo e($entry['status_name']); ?></strong>
                    <span style="color: #636e72; font-size: 0.9rem;">
                        — <?php echo date('M j, g:i A', strtotime($entry['created_at'])); ?>
                    </span>
                    <?php if (!empty($entry['notes'])): ?>
                    <div style="color: #636e72; font-size: 0.9rem;"><?php echo e($entry['notes']); ?></div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <?php include '../templates/footer1.php'; ?>
</body>
</html>
