<?php
// includes/order-cancel.php - Shared rules for cancelling a customer order
// Used by both api/cancel-order.php and customer/cancel-order.php so that
// status, history and refund handling always stay the same.

/**
 * Cancel a customer's own order.
 *
 * Rules:
 * - The order must belong to the customer.
 * - Only pending (within 5 minutes) or preparing (within 2 minutes) orders can be cancelled.
 * - The order status becomes ORDER_STATUS_CANCELLED.
 * - One status history row is added with the note "Order cancelled by customer".
 * - A completed non-cash payment gets a refund transaction (negative amount) and
 *   the order payment status becomes "refunded". Cash on delivery and unpaid orders get no refund.
 * - Any assigned delivery is marked as failed.
 *
 * Returns an array with:
 *   success (bool), message (string)
 *   On success: order_id, order_number, refund_processed (bool), refund_amount (formatted string|null)
 *
 * Throws an Exception if a database error happens (the transaction is rolled back).
 */
function cancelCustomerOrder($conn, $order_id, $customer_id) {
    $order_id = (int)$order_id;
    $customer_id = (int)$customer_id;

    if ($order_id <= 0 || $customer_id <= 0) {
        return ['success' => false, 'message' => 'Invalid order ID'];
    }

    $conn->begin_transaction();

    try {
        // Lock the order row so two requests cannot cancel and refund the same order twice
        $order_stmt = $conn->prepare("
            SELECT order_id, order_number, order_status_id, total_amount,
                   payment_method, payment_status, created_at
            FROM orders
            WHERE order_id = ? AND customer_id = ?
            FOR UPDATE
        ");
        $order_stmt->bind_param("ii", $order_id, $customer_id);
        $order_stmt->execute();
        $order = $order_stmt->get_result()->fetch_assoc();
        $order_stmt->close();

        if (!$order) {
            $conn->rollback();
            return ['success' => false, 'message' => 'Order not found or access denied'];
        }

        // Check if the order can still be cancelled
        $cancellable_statuses = [ORDER_STATUS_PENDING, ORDER_STATUS_PREPARING];
        if (!in_array((int)$order['order_status_id'], $cancellable_statuses, true)) {
            $conn->rollback();
            return ['success' => false, 'message' => 'This order cannot be cancelled as it is already being processed'];
        }

        // Allow cancellation within 5 minutes for pending orders, 2 minutes for preparing orders
        $max_cancel_time = ((int)$order['order_status_id'] === ORDER_STATUS_PENDING) ? 300 : 120;
        if (time() - strtotime($order['created_at']) > $max_cancel_time) {
            $conn->rollback();
            return ['success' => false, 'message' => 'This order can no longer be cancelled. Please contact the store.'];
        }

        // Update order status to cancelled
        $cancelled_status = ORDER_STATUS_CANCELLED;
        $update_stmt = $conn->prepare("
            UPDATE orders
            SET order_status_id = ?, updated_at = NOW()
            WHERE order_id = ?
        ");
        $update_stmt->bind_param("ii", $cancelled_status, $order_id);
        if (!$update_stmt->execute()) {
            throw new Exception('Failed to update order status');
        }
        $update_stmt->close();

        // Add status history entry
        $changed_by_type = 'customer';
        $note = 'Order cancelled by customer';
        $history_stmt = $conn->prepare("
            INSERT INTO order_status_history (order_id, status_id, changed_by_type, changed_by_id, notes, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $history_stmt->bind_param("iisis", $order_id, $cancelled_status, $changed_by_type, $customer_id, $note);
        if (!$history_stmt->execute()) {
            throw new Exception('Failed to add status history');
        }
        $history_stmt->close();

        // Handle refund for paid, non-cash orders
        $refund_processed = false;
        if ($order['payment_status'] === PAYMENT_COMPLETED && $order['payment_method'] !== 'cash_on_delivery') {
            // In a real system, you would integrate with a payment gateway for refunds.
            // For now, record a refund transaction with a negative amount.
            $refund_ref = 'REFUND_' . $order['order_number'] . '_' . date('YmdHis');
            $refund_amount = -$order['total_amount'];

            $refund_stmt = $conn->prepare("
                INSERT INTO payment_transactions (
                    order_id, transaction_reference, amount, payment_method,
                    status, gateway_response, created_at
                ) VALUES (?, ?, ?, ?, 'success', 'Automatic refund processed for cancelled order', NOW())
            ");
            $refund_stmt->bind_param("isds", $order_id, $refund_ref, $refund_amount, $order['payment_method']);
            if (!$refund_stmt->execute()) {
                throw new Exception('Failed to record refund transaction');
            }
            $refund_stmt->close();

            // Update order payment status
            $refunded_status = PAYMENT_REFUNDED;
            $payment_update_stmt = $conn->prepare("
                UPDATE orders
                SET payment_status = ?
                WHERE order_id = ?
            ");
            $payment_update_stmt->bind_param("si", $refunded_status, $order_id);
            if (!$payment_update_stmt->execute()) {
                throw new Exception('Failed to update payment status');
            }
            $payment_update_stmt->close();

            $refund_processed = true;
        }

        // Release any delivery assignments if they exist
        $delivery_stmt = $conn->prepare("
            UPDATE delivery_assignments
            SET delivery_status = 'failed',
                failure_reason = 'Order cancelled by customer'
            WHERE order_id = ? AND delivery_status = 'assigned'
        ");
        $delivery_stmt->bind_param("i", $order_id);
        $delivery_stmt->execute();
        $delivery_stmt->close();

        $conn->commit();

        // Build the success message
        $message = 'Order #' . $order['order_number'] . ' has been cancelled successfully';
        if ($refund_processed) {
            $message .= '. Your refund has been processed and will appear in your account within 3-5 business days';
        } elseif ($order['payment_method'] === 'cash_on_delivery') {
            $message .= '. No payment was processed for this order';
        }

        // Log the cancellation
        logError('Order cancelled: Order ID ' . $order_id . ' by customer ID ' . $customer_id);

        return [
            'success' => true,
            'message' => $message,
            'order_id' => $order_id,
            'order_number' => $order['order_number'],
            'refund_processed' => $refund_processed,
            'refund_amount' => $refund_processed ? formatPrice($order['total_amount']) : null
        ];
    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }
}
?>
