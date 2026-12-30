<?php
require_once '../includes/init.php';

header('Content-Type: application/json');

// Only accept POST requests with a valid CSRF token
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

requireCsrfApi();

// Clear from session
unset($_SESSION[SESSION_LOCATION_ID]);

// Clear cookie
setcookie(COOKIE_LOCATION, '', [
    'expires' => time() - 3600,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax'
]);

echo json_encode(['success' => true]);
