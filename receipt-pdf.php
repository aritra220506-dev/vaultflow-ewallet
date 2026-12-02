<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/pdf_helper.php';

$user = requireLogin();
$pdo = getDbConnection();
$ref = trim($_GET['ref'] ?? '');

if ($ref === '') {
    http_response_code(400);
    exit('Transaction reference ID is required.');
}

$stmt = $pdo->prepare(
    "SELECT t.*,
            s.name AS sender_name, s.email AS sender_email,
            r.name AS receiver_name, r.email AS receiver_email
     FROM transactions t
     LEFT JOIN users s ON s.user_id = t.sender_id
     LEFT JOIN users r ON r.user_id = t.receiver_id
     WHERE t.reference_id = ? LIMIT 1"
);
$stmt->execute([$ref]);
$tx = $stmt->fetch();

if (!$tx) {
    http_response_code(404);
    exit('Transaction not found.');
}

// RBAC: customers may only download statements for their own transactions
if ($user['role'] !== 'admin') {
    $uid = (int) $user['user_id'];
    if ((int) $tx['sender_id'] !== $uid && (int) $tx['receiver_id'] !== $uid) {
        http_response_code(403);
        exit('Access denied.');
    }
}

$senderLabel = $tx['sender_id']
    ? ($tx['sender_name'] . ' (' . $tx['sender_email'] . ')')
    : ($tx['payment_detail'] ?: 'Connected Bank');

$receiverLabel = $tx['receiver_id']
    ? ($tx['receiver_name'] . ' (' . $tx['receiver_email'] . ')')
    : ($tx['payment_detail'] ?: 'External Target');

$rows = [
    ['Reference ID', $tx['reference_id'], false],
    ['Amount', 'Rs. ' . number_format((float) $tx['amount'], 2, '.', ','), true],
    ['Status', strtoupper($tx['status']), false],
    ['Transaction Type', strtoupper($tx['type']), false],
    ['Payment Method', strtoupper($tx['payment_method'] ?? 'p2p'), false],
    ['Sender / Source', $senderLabel, false],
    ['Receiver / Target', $receiverLabel, false],
    ['Date & Time', formatDateTime($tx['created_at']), false],
    ['Note / Remarks', $tx['note'] ?: 'N/A', false],
];

$pdfBinary = buildTransactionPdfBinary($rows, 'TRANSACTION RECEIPT STATEMENT');
$safeRef = preg_replace('/[^A-Za-z0-9_-]/', '', $tx['reference_id']) ?: 'TXN';

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="VaultFlow-Statement-' . $safeRef . '.pdf"');
header('Content-Length: ' . strlen($pdfBinary));
echo $pdfBinary;
