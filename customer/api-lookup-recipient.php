<?php
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');

$user = currentUser();
if (!$user || $user['role'] !== 'customer') {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$query = trim($_GET['query'] ?? $_GET['email'] ?? '');
if ($query === '') {
    echo json_encode(['ok' => false, 'error' => 'Enter a recipient email or 10-digit mobile number.']);
    exit;
}

$pdo = getDbConnection();
$recipient = findCustomerRecipient($pdo, $query);

if (!$recipient) {
    echo json_encode(['ok' => false, 'error' => 'No registered user found with that email or mobile number.']);
    exit;
}

if ((int) $recipient['user_id'] === (int) $user['user_id']) {
    echo json_encode(['ok' => false, 'error' => 'Self-transfers are not allowed.']);
    exit;
}

if ($recipient['role'] !== 'customer') {
    echo json_encode(['ok' => false, 'error' => 'Transfers can only be sent to customer accounts.']);
    exit;
}

if ($recipient['status'] !== 'active') {
    echo json_encode(['ok' => false, 'error' => 'Recipient account is currently blocked.']);
    exit;
}

echo json_encode([
    'ok'        => true,
    'recipient' => [
        'user_id'       => (int) $recipient['user_id'],
        'name'          => $recipient['name'],
        'email'         => $recipient['email'],
        'mobile_number' => $recipient['mobile_number'] ?? '—',
    ],
]);
