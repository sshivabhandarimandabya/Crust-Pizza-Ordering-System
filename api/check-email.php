<?php
// api/check-email.php - Check whether an email is already used by another account
require_once '../includes/init.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

if (!isLoggedIn() || !isCustomer()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'available' => false, 'message' => 'Please login first']);
    exit;
}

requireCsrfApi();

$input = json_decode(file_get_contents('php://input'), true);
$email = trim($input['email'] ?? '');

if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['success' => false, 'available' => false, 'message' => 'Invalid email address']);
    exit;
}

$customer_id = getCurrentUserId();
$stmt = $conn->prepare("SELECT customer_id FROM customers WHERE email = ? AND customer_id != ?");
$stmt->bind_param("si", $email, $customer_id);
$stmt->execute();
$available = $stmt->get_result()->num_rows === 0;
$stmt->close();

echo json_encode(['success' => true, 'available' => $available]);
