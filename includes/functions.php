<?php
/**
 * Shared Helper & Transactional Business Logic Functions
 */

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatCurrency(float|string|null $amount): string
{
    return '₹' . number_format((float) ($amount ?? 0), 2, '.', ',');
}

function formatDateTime(?string $datetime): string
{
    if (!$datetime) {
        return '—';
    }
    $ts = strtotime($datetime);
    if ($ts === false) {
        return e($datetime);
    }
    return date('M d, Y · h:i A', $ts);
}

function formatDateOnly(?string $datetime): string
{
    if (!$datetime) {
        return '—';
    }
    $ts = strtotime($datetime);
    return $ts ? date('M d, Y', $ts) : e($datetime);
}

function generateReferenceId(): string
{
    return 'TXN-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function getSupportedBanks(): array
{
    return [
        'HDFC Bank',
        'State Bank of India (SBI)',
        'ICICI Bank',
        'Axis Bank',
        'Kotak Mahindra Bank',
        'Punjab National Bank',
        'Chase Bank',
        'Bank of America',
        'Citibank',
    ];
}

function getCardThemes(): array
{
    return [
        'navy'     => ['label' => 'Midnight Navy',   'swatch' => '#142B4A'],
        'emerald'  => ['label' => 'Emerald Mint',    'swatch' => '#104E43'],
        'obsidian' => ['label' => 'Obsidian Slate',  'swatch' => '#1E293B'],
        'royal'    => ['label' => 'Royal Indigo',    'swatch' => '#3730A3'],
        'sunset'   => ['label' => 'Crimson Amber',   'swatch' => '#9A3412'],
        'teal'     => ['label' => 'Ocean Teal',      'swatch' => '#0E7490'],
    ];
}

function normalizeMobileNumber(string $raw): string
{
    $digits = preg_replace('/\D/', '', $raw);
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        $digits = substr($digits, 2);
    }
    if (!preg_match('/^\d{10}$/', $digits)) {
        throw new InvalidArgumentException('Mobile number must be exactly 10 digits.');
    }
    return $digits;
}

function parsePositiveAmount(mixed $raw): float
{
    $str = trim((string) $raw);
    if ($str === '' || !preg_match('/^\d+(\.\d{1,2})?$/', $str)) {
        throw new InvalidArgumentException('Please enter a valid positive amount (up to 2 decimal places).');
    }

    $value = round((float) $str, 2);
    if ($value <= 0.00) {
        throw new InvalidArgumentException('Amount must be greater than ₹0.00.');
    }
    if ($value > 1000000.00) {
        throw new InvalidArgumentException('Amount exceeds the single-operation simulation limit of ₹1,000,000.00.');
    }

    return $value;
}

function assertNotDuplicateRequest(PDO $pdo, ?string $idempotencyKey): ?string
{
    $clean = trim((string) $idempotencyKey);
    if ($clean === '') {
        return null;
    }
    $clean = substr($clean, 0, 64);
    $stmt = $pdo->prepare('SELECT reference_id FROM transactions WHERE idempotency_key = ? LIMIT 1');
    $stmt->execute([$clean]);
    $existing = $stmt->fetch();
    if ($existing) {
        throw new InvalidArgumentException(
            'Duplicate submission blocked. Request was already processed (Ref: ' . $existing['reference_id'] . ').'
        );
    }
    return $clean;
}

function verifyCustomerPaymentPin(PDO $pdo, int $userId, string $pinInput): void
{
    $pin = trim($pinInput);
    if (!preg_match('/^\d{4,6}$/', $pin)) {
        throw new InvalidArgumentException('Please enter a valid 4 to 6 digit Payment PIN.');
    }
    $stmt = $pdo->prepare('SELECT payment_pin FROM users WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row || empty($row['payment_pin'])) {
        throw new InvalidArgumentException('Payment PIN is not configured. Please set one in My Profile.');
    }
    if (!password_verify($pin, $row['payment_pin'])) {
        throw new InvalidArgumentException('Incorrect Payment PIN. Transfer was not executed.');
    }
}

function updatePaymentPin(PDO $pdo, int $userId, string $accountPassword, string $newPin): void
{
    $cleanPin = trim($newPin);
    if (!preg_match('/^\d{4,6}$/', $cleanPin)) {
        throw new InvalidArgumentException('Payment PIN must be 4 to 6 digits.');
    }
    $stmt = $pdo->prepare('SELECT password FROM users WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($accountPassword, $row['password'])) {
        throw new InvalidArgumentException('Your account password is incorrect.');
    }
    $hash = password_hash($cleanPin, PASSWORD_DEFAULT);
    $upd = $pdo->prepare('UPDATE users SET payment_pin = ? WHERE user_id = ?');
    $upd->execute([$hash, $userId]);
}

function normalizeAndMaskBankAccount(string $rawAccount): string
{
    $digits = preg_replace('/\D/', '', $rawAccount);
    if (strlen($digits) < 6 || strlen($digits) > 18) {
        throw new InvalidArgumentException('Bank account number must be 6 to 18 digits (simulated).');
    }
    return 'XXXX XXXX ' . substr($digits, -4);
}

function updateUserBankDetails(
    PDO $pdo,
    int $userId,
    string $bankName,
    string $rawAccountNumber,
    string $ifsc,
    string $upiId
): void {
    $cleanBank = trim($bankName);
    $cleanIfsc = strtoupper(trim($ifsc));
    $cleanUpi = strtolower(trim($upiId));

    if ($cleanBank === '') {
        throw new InvalidArgumentException('Please select a bank name.');
    }
    $maskedAcc = normalizeAndMaskBankAccount($rawAccountNumber);
    if (!preg_match('/^[A-Z0-9]{4,16}$/', $cleanIfsc)) {
        throw new InvalidArgumentException('IFSC / Routing code must be 4 to 16 alphanumeric characters.');
    }
    if (!preg_match('/^[a-z0-9._-]{2,40}@[a-z]{2,30}$/', $cleanUpi)) {
        throw new InvalidArgumentException('Simulated UPI ID must look like name@vaultpay.');
    }

    $stmt = $pdo->prepare(
        'UPDATE users SET bank_name = ?, bank_account_masked = ?, bank_ifsc = ?, upi_id = ? WHERE user_id = ?'
    );
    $stmt->execute([$cleanBank, $maskedAcc, $cleanIfsc, $cleanUpi, $userId]);
}

function linkExistingCard(
    PDO $pdo,
    int $userId,
    string $bankName,
    string $cardholderName,
    string $rawCardNumber,
    string $expiryDate,
    string $cvv,
    string $cardType,
    string $theme
): int {
    $cleanBank = trim($bankName);
    $cleanHolder = trim($cardholderName);
    $digits = preg_replace('/\D/', '', $rawCardNumber);
    $cleanExpiry = trim($expiryDate);
    $cleanCvv = trim($cvv);
    $themes = getCardThemes();
    $safeTheme = array_key_exists($theme, $themes) ? $theme : 'navy';
    $safeType = in_array($cardType, ['Debit Card', 'Credit Card', 'Prepaid Wallet'], true) ? $cardType : 'Debit Card';

    if ($cleanBank === '') {
        throw new InvalidArgumentException('Please select the issuing bank name.');
    }
    if (mb_strlen($cleanHolder) < 2 || mb_strlen($cleanHolder) > 120) {
        throw new InvalidArgumentException('Cardholder name must be 2 to 120 characters.');
    }
    if (strlen($digits) !== 16) {
        throw new InvalidArgumentException('Card number must be exactly 16 digits.');
    }
    if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $cleanExpiry, $matches)) {
        throw new InvalidArgumentException('Expiry date must be in MM/YY format.');
    }
    $expMonth = (int) $matches[1];
    $expYear = 2000 + (int) $matches[2];
    $nowYear = (int) date('Y');
    $nowMonth = (int) date('n');
    if ($expYear < $nowYear || ($expYear === $nowYear && $expMonth < $nowMonth)) {
        throw new InvalidArgumentException('Card expiry date cannot be in the past.');
    }
    if (!preg_match('/^\d{3,4}$/', $cleanCvv)) {
        throw new InvalidArgumentException('CVV must be 3 or 4 digits (verified only, never stored).');
    }

    $lastFour = substr($digits, -4);
    $masked = '**** **** **** ' . $lastFour;

    $dup = $pdo->prepare('SELECT card_id FROM cards WHERE user_id = ? AND masked_number = ? AND bank_name = ? LIMIT 1');
    $dup->execute([$userId, $masked, $cleanBank]);
    if ($dup->fetch()) {
        throw new InvalidArgumentException('A card from ' . $cleanBank . ' ending in ' . $lastFour . ' is already linked.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO cards (user_id, bank_name, cardholder_name, masked_number, last_four, expiry_date, card_type, card_theme, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $cleanBank, $cleanHolder, $masked, $lastFour, $cleanExpiry, $safeType, $safeTheme, 'active']);
    return (int) $pdo->lastInsertId();
}

function registerCustomerAccount(
    PDO $pdo,
    string $name,
    string $email,
    string $mobileNumber,
    string $plainPassword,
    string $paymentPin,
    ?array $bankData = null
): int {
    $normalizedEmail = strtolower(trim($email));
    $cleanName = trim($name);
    $cleanMobile = normalizeMobileNumber($mobileNumber);
    $cleanPin = trim($paymentPin);

    if (!preg_match('/^\d{4,6}$/', $cleanPin)) {
        throw new InvalidArgumentException('Payment PIN must be 4 to 6 digits.');
    }

    $checkEmail = $pdo->prepare('SELECT user_id FROM users WHERE email = ? LIMIT 1');
    $checkEmail->execute([$normalizedEmail]);
    if ($checkEmail->fetch()) {
        throw new InvalidArgumentException('An account with this email address already exists.');
    }

    $checkMobile = $pdo->prepare('SELECT user_id FROM users WHERE mobile_number = ? LIMIT 1');
    $checkMobile->execute([$cleanMobile]);
    if ($checkMobile->fetch()) {
        throw new InvalidArgumentException('An account with this mobile number already exists.');
    }

    $bankName = null;
    $bankAccMasked = null;
    $bankIfsc = null;
    $upiId = null;

    if ($bankData && trim((string) ($bankData['bank_name'] ?? '')) !== '') {
        $bankName = trim((string) $bankData['bank_name']);
        $bankAccMasked = normalizeAndMaskBankAccount((string) ($bankData['bank_account'] ?? ''));
        $bankIfsc = strtoupper(trim((string) ($bankData['bank_ifsc'] ?? 'VAULT0001')));
        if (!preg_match('/^[A-Z0-9]{4,16}$/', $bankIfsc)) {
            throw new InvalidArgumentException('IFSC / Routing code must be 4 to 16 alphanumeric characters.');
        }
        $upiRaw = strtolower(trim((string) ($bankData['upi_id'] ?? '')));
        if ($upiRaw !== '') {
            if (!preg_match('/^[a-z0-9._-]{2,40}@[a-z]{2,30}$/', $upiRaw)) {
                throw new InvalidArgumentException('Simulated UPI ID must look like name@vaultpay.');
            }
            $upiId = $upiRaw;
        } else {
            $prefix = preg_replace('/[^a-z0-9]/', '', explode('@', $normalizedEmail)[0]) ?: 'user';
            $upiId = substr($prefix, 0, 20) . '@vaultpay';
        }
    }

    $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
    $pinHash = password_hash($cleanPin, PASSWORD_DEFAULT);

    $pdo->beginTransaction();
    try {
        $insertUser = $pdo->prepare(
            'INSERT INTO users (name, email, mobile_number, password, payment_pin, role, status, bank_name, bank_account_masked, bank_ifsc, upi_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insertUser->execute([
            $cleanName,
            $normalizedEmail,
            $cleanMobile,
            $hash,
            $pinHash,
            'customer',
            'active',
            $bankName,
            $bankAccMasked,
            $bankIfsc,
            $upiId,
        ]);
        $userId = (int) $pdo->lastInsertId();

        $insertWallet = $pdo->prepare('INSERT INTO wallets (user_id, balance) VALUES (?, 0.00)');
        $insertWallet->execute([$userId]);

        $pdo->commit();
        return $userId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function depositToWallet(
    PDO $pdo,
    int $userId,
    float $amount,
    string $method = 'bank',
    ?string $sourceLabel = null,
    ?string $idempotencyKey = null
): array {
    $safeKey = assertNotDuplicateRequest($pdo, $idempotencyKey);
    $refId = generateReferenceId();
    $safeMethod = in_array($method, ['bank', 'card', 'upi'], true) ? $method : 'bank';
    $detail = $sourceLabel ?: 'Linked Bank Fetch';

    $pdo->beginTransaction();
    try {
        $lockStmt = $pdo->prepare('SELECT wallet_id, balance FROM wallets WHERE user_id = ? FOR UPDATE');
        $lockStmt->execute([$userId]);
        $wallet = $lockStmt->fetch();
        if (!$wallet) {
            throw new RuntimeException('Wallet not found for this customer account.');
        }

        $amtStr = number_format($amount, 2, '.', '');
        $upd = $pdo->prepare('UPDATE wallets SET balance = balance + ? WHERE user_id = ?');
        $upd->execute([$amtStr, $userId]);

        $ins = $pdo->prepare(
            'INSERT INTO transactions (reference_id, idempotency_key, sender_id, receiver_id, amount, type, payment_method, payment_detail, note, status)
             VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $refId,
            $safeKey,
            $userId,
            $amtStr,
            'deposit',
            $safeMethod,
            mb_substr($detail, 0, 150),
            'Wallet top-up via ' . strtoupper($safeMethod) . ' (simulated)',
            'completed',
        ]);

        $newBalance = round((float) $wallet['balance'] + $amount, 2);
        $pdo->commit();

        return ['reference_id' => $refId, 'new_balance' => $newBalance];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function withdrawFromWallet(
    PDO $pdo,
    int $userId,
    float $amount,
    ?string $destLabel = null,
    string $simStatus = 'completed',
    ?string $idempotencyKey = null
): array {
    $safeKey = assertNotDuplicateRequest($pdo, $idempotencyKey);
    $refId = generateReferenceId();
    $detail = $destLabel ?: 'Linked Bank Account';
    $status = in_array($simStatus, ['completed', 'processing', 'failed'], true) ? $simStatus : 'completed';

    $pdo->beginTransaction();
    try {
        $lockStmt = $pdo->prepare('SELECT wallet_id, balance FROM wallets WHERE user_id = ? FOR UPDATE');
        $lockStmt->execute([$userId]);
        $wallet = $lockStmt->fetch();
        if (!$wallet) {
            throw new RuntimeException('Wallet not found for this customer account.');
        }

        $currentBalance = (float) $wallet['balance'];
        if ($currentBalance < $amount) {
            throw new InvalidArgumentException(
                'Insufficient funds. Available wallet balance is ' . formatCurrency($currentBalance) . '.'
            );
        }

        $amtStr = number_format($amount, 2, '.', '');

        // Reduce wallet balance when withdrawal is requested
        $upd = $pdo->prepare('UPDATE wallets SET balance = balance - ? WHERE user_id = ? AND balance >= ?');
        $upd->execute([$amtStr, $userId, $amtStr]);
        if ($upd->rowCount() !== 1) {
            throw new RuntimeException('Balance verification failed during withdrawal.');
        }

        if ($status === 'failed') {
            // Give the money back automatically if the withdrawal fails
            $refund = $pdo->prepare('UPDATE wallets SET balance = balance + ? WHERE user_id = ?');
            $refund->execute([$amtStr, $userId]);
            $note = 'Simulated bank rejection — funds refunded to wallet';
            $newBalance = $currentBalance;
        } elseif ($status === 'processing') {
            $note = 'Bank clearance in progress (simulated)';
            $newBalance = round($currentBalance - $amount, 2);
        } else {
            $note = 'Simulated withdrawal to bank';
            $newBalance = round($currentBalance - $amount, 2);
        }

        $ins = $pdo->prepare(
            'INSERT INTO transactions (reference_id, idempotency_key, sender_id, receiver_id, amount, type, payment_method, payment_detail, note, status)
             VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $refId,
            $safeKey,
            $userId,
            $amtStr,
            'withdrawal',
            'bank',
            mb_substr($detail, 0, 150),
            $note,
            $status,
        ]);

        $pdo->commit();

        return ['reference_id' => $refId, 'new_balance' => $newBalance, 'status' => $status];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Resolves a customer recipient by Email OR 10-digit Mobile Number.
 */
function findCustomerRecipient(PDO $pdo, string $identifier): ?array
{
    $trimmed = trim($identifier);
    if ($trimmed === '') {
        return null;
    }
    $digitsOnly = preg_replace('/\D/', '', $trimmed);
    if (strlen($digitsOnly) === 12 && str_starts_with($digitsOnly, '91')) {
        $digitsOnly = substr($digitsOnly, 2);
    }

    if (preg_match('/^\d{10}$/', $digitsOnly) && !str_contains($trimmed, '@')) {
        $stmt = $pdo->prepare('SELECT user_id, name, email, mobile_number, role, status FROM users WHERE mobile_number = ? LIMIT 1');
        $stmt->execute([$digitsOnly]);
    } else {
        $stmt = $pdo->prepare('SELECT user_id, name, email, mobile_number, role, status FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([strtolower($trimmed)]);
    }

    return $stmt->fetch() ?: null;
}

function transferBetweenWallets(
    PDO $pdo,
    int $senderId,
    string $recipientIdentifier,
    float $amount,
    string $note = '',
    string $method = 'p2p',
    ?string $paymentDetail = null,
    ?string $idempotencyKey = null
): array {
    $safeKey = assertNotDuplicateRequest($pdo, $idempotencyKey);
    $recipient = findCustomerRecipient($pdo, $recipientIdentifier);

    if (!$recipient) {
        throw new InvalidArgumentException('No registered user found with that email or mobile number.');
    }
    if ($recipient['role'] !== 'customer') {
        throw new InvalidArgumentException('Transfers can only be sent to registered customer wallets.');
    }
    if ($recipient['status'] !== 'active') {
        throw new InvalidArgumentException('Recipient account is currently blocked and cannot receive funds.');
    }
    $receiverId = (int) $recipient['user_id'];
    if ($receiverId === $senderId) {
        throw new InvalidArgumentException('Self-transfers are not allowed. Choose another recipient.');
    }

    $cleanNote = mb_substr(trim($note), 0, 200);
    $refId = generateReferenceId();
    $amtStr = number_format($amount, 2, '.', '');
    $safeMethod = in_array($method, ['p2p', 'upi', 'qr', 'card', 'merchant'], true) ? $method : 'p2p';
    $detail = $paymentDetail ?: $recipient['email'];

    $pdo->beginTransaction();
    try {
        $firstId = min($senderId, $receiverId);
        $secondId = max($senderId, $receiverId);

        $lockStmt = $pdo->prepare(
            'SELECT user_id, balance FROM wallets WHERE user_id IN (?, ?) ORDER BY user_id ASC FOR UPDATE'
        );
        $lockStmt->execute([$firstId, $secondId]);
        $lockedRows = $lockStmt->fetchAll();

        $walletsByUser = [];
        foreach ($lockedRows as $row) {
            $walletsByUser[(int) $row['user_id']] = (float) $row['balance'];
        }

        if (!isset($walletsByUser[$senderId]) || !isset($walletsByUser[$receiverId])) {
            throw new RuntimeException('Sender or recipient wallet could not be located.');
        }

        $senderBalance = $walletsByUser[$senderId];
        if ($senderBalance < $amount) {
            throw new InvalidArgumentException(
                'Insufficient balance. Your current balance is ' . formatCurrency($senderBalance) . '.'
            );
        }

        $debit = $pdo->prepare('UPDATE wallets SET balance = balance - ? WHERE user_id = ? AND balance >= ?');
        $debit->execute([$amtStr, $senderId, $amtStr]);
        if ($debit->rowCount() !== 1) {
            throw new RuntimeException('Unable to debit sender wallet.');
        }

        $credit = $pdo->prepare('UPDATE wallets SET balance = balance + ? WHERE user_id = ?');
        $credit->execute([$amtStr, $receiverId]);
        if ($credit->rowCount() !== 1) {
            throw new RuntimeException('Unable to credit recipient wallet.');
        }

        $log = $pdo->prepare(
            'INSERT INTO transactions (reference_id, idempotency_key, sender_id, receiver_id, amount, type, payment_method, payment_detail, note, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $log->execute([
            $refId,
            $safeKey,
            $senderId,
            $receiverId,
            $amtStr,
            'transfer',
            $safeMethod,
            mb_substr($detail, 0, 150),
            $cleanNote !== '' ? $cleanNote : null,
            'completed',
        ]);

        $pdo->commit();

        return [
            'reference_id'    => $refId,
            'recipient_name'  => $recipient['name'],
            'recipient_email' => $recipient['email'],
            'new_balance'     => round($senderBalance - $amount, 2),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function executeMultiMethodPayment(PDO $pdo, int $senderId, string $method, array $payload): array
{
    // Verify Payment PIN before every transfer or payment
    verifyCustomerPaymentPin($pdo, $senderId, (string) ($payload['payment_pin'] ?? ''));

    $amount = parsePositiveAmount($payload['amount'] ?? '');
    $note = trim((string) ($payload['note'] ?? ''));
    $idempotencyKey = $payload['idempotency_key'] ?? null;

    if ($method === 'p2p') {
        $identifier = trim((string) ($payload['recipient_email'] ?? ''));
        if ($identifier === '') {
            throw new InvalidArgumentException('Enter the recipient email address or 10-digit mobile number.');
        }
        return transferBetweenWallets(
            $pdo,
            $senderId,
            $identifier,
            $amount,
            $note,
            'p2p',
            null,
            $idempotencyKey
        );
    }

    if ($method === 'merchant') {
        $merchantCode = strtoupper(trim((string) ($payload['merchant_code'] ?? '')));
        if ($merchantCode === '') {
            throw new InvalidArgumentException('Please choose a merchant or enter a valid Merchant ID.');
        }
        $mStmt = $pdo->prepare('SELECT merchant_code, merchant_name, status FROM merchants WHERE merchant_code = ? LIMIT 1');
        $mStmt->execute([$merchantCode]);
        $merchant = $mStmt->fetch();
        if (!$merchant || $merchant['status'] !== 'active') {
            throw new InvalidArgumentException('Merchant ID "' . $merchantCode . '" was not found or is inactive.');
        }
        $detail = $merchant['merchant_code'] . ' · ' . $merchant['merchant_name'];
        return debitSimulatedPayment($pdo, $senderId, $amount, 'merchant', $detail, $note, $idempotencyKey);
    }

    if ($method === 'upi') {
        $upi = strtolower(trim((string) ($payload['upi_id'] ?? '')));
        if (!preg_match('/^[a-z0-9._-]{2,50}@[a-z]{2,30}$/', $upi)) {
            throw new InvalidArgumentException('Enter a valid UPI ID (e.g. priya@vaultpay or shop@okaxis).');
        }
        $uStmt = $pdo->prepare('SELECT email FROM users WHERE upi_id = ? AND role = "customer" LIMIT 1');
        $uStmt->execute([$upi]);
        $match = $uStmt->fetch();
        if ($match) {
            return transferBetweenWallets($pdo, $senderId, $match['email'], $amount, $note, 'upi', $upi, $idempotencyKey);
        }
        return debitSimulatedPayment($pdo, $senderId, $amount, 'upi', $upi, $note, $idempotencyKey);
    }

    if ($method === 'qr') {
        $qrCode = trim((string) ($payload['qr_code'] ?? ''));
        if (mb_strlen($qrCode) < 4 || mb_strlen($qrCode) > 100) {
            throw new InvalidArgumentException('Enter or scan a valid simulated QR payment code.');
        }
        return debitSimulatedPayment($pdo, $senderId, $amount, 'qr', $qrCode, $note, $idempotencyKey);
    }

    if ($method === 'card') {
        $targetCard = preg_replace('/\D/', '', (string) ($payload['target_card_number'] ?? ''));
        $cardLabel = trim((string) ($payload['target_card_holder'] ?? 'Card Recipient'));
        if (strlen($targetCard) !== 16) {
            throw new InvalidArgumentException('Enter a valid 16-digit simulated destination card number.');
        }
        $masked = '**** **** **** ' . substr($targetCard, -4);
        $detail = $cardLabel !== '' ? ($cardLabel . ' (' . $masked . ')') : $masked;
        return debitSimulatedPayment($pdo, $senderId, $amount, 'card', $detail, $note, $idempotencyKey);
    }

    throw new InvalidArgumentException('Unsupported payment method.');
}

function debitSimulatedPayment(
    PDO $pdo,
    int $senderId,
    float $amount,
    string $method,
    string $detail,
    string $note,
    ?string $idempotencyKey = null
): array {
    $safeKey = assertNotDuplicateRequest($pdo, $idempotencyKey);
    $refId = generateReferenceId();
    $amtStr = number_format($amount, 2, '.', '');
    $cleanNote = mb_substr(trim($note), 0, 200);

    $pdo->beginTransaction();
    try {
        $lockStmt = $pdo->prepare('SELECT balance FROM wallets WHERE user_id = ? FOR UPDATE');
        $lockStmt->execute([$senderId]);
        $wallet = $lockStmt->fetch();
        if (!$wallet) {
            throw new RuntimeException('Sender wallet not found.');
        }
        $currentBalance = (float) $wallet['balance'];
        if ($currentBalance < $amount) {
            throw new InvalidArgumentException(
                'Insufficient balance. Available balance is ' . formatCurrency($currentBalance) . '.'
            );
        }

        $upd = $pdo->prepare('UPDATE wallets SET balance = balance - ? WHERE user_id = ? AND balance >= ?');
        $upd->execute([$amtStr, $senderId, $amtStr]);
        if ($upd->rowCount() !== 1) {
            throw new RuntimeException('Unable to debit wallet.');
        }

        $ins = $pdo->prepare(
            'INSERT INTO transactions (reference_id, idempotency_key, sender_id, receiver_id, amount, type, payment_method, payment_detail, note, status)
             VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $refId,
            $safeKey,
            $senderId,
            $amtStr,
            'transfer',
            $method,
            mb_substr($detail, 0, 150),
            $cleanNote !== '' ? $cleanNote : null,
            'completed',
        ]);

        $pdo->commit();
        return [
            'reference_id'    => $refId,
            'recipient_name'  => $detail,
            'recipient_email' => strtoupper($method),
            'new_balance'     => round($currentBalance - $amount, 2),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

function getActiveMerchants(PDO $pdo): array
{
    return $pdo->query("SELECT merchant_id, merchant_code, merchant_name, category FROM merchants WHERE status = 'active' ORDER BY merchant_code ASC")->fetchAll();
}

/**
 * Flag unusual activity for admin review
 * - Rapid transfers (>= 3 outgoing transfers in 1 hour)
 * - High-value single transactions (>= ₹10,000)
 * - Repeated failed login attempts / temporarily locked accounts
 */
function getFlaggedActivities(PDO $pdo): array
{
    $flags = [];

    $rapidStmt = $pdo->query(
        "SELECT t.sender_id, u.name, u.email, COUNT(*) AS tx_count, SUM(t.amount) AS total_amt
         FROM transactions t
         INNER JOIN users u ON u.user_id = t.sender_id
         WHERE t.type = 'transfer' AND t.created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)
         GROUP BY t.sender_id, u.name, u.email
         HAVING COUNT(*) >= 3"
    );
    foreach ($rapidStmt->fetchAll() as $r) {
        $flags[] = [
            'severity' => 'high',
            'rule'     => 'Rapid Transfers (1h)',
            'user'     => $r['name'] . ' (' . $r['email'] . ')',
            'detail'   => (int) $r['tx_count'] . ' transfers totaling ' . formatCurrency($r['total_amt']) . ' within 60 minutes.',
        ];
    }

    $highValStmt = $pdo->query(
        "SELECT t.reference_id, t.amount, t.type, t.created_at, u.name, u.email
         FROM transactions t
         LEFT JOIN users u ON u.user_id = COALESCE(t.sender_id, t.receiver_id)
         WHERE t.amount >= 10000.00
         ORDER BY t.created_at DESC LIMIT 5"
    );
    foreach ($highValStmt->fetchAll() as $hv) {
        $flags[] = [
            'severity' => 'medium',
            'rule'     => 'High-Value Transaction (>= ₹10,000)',
            'user'     => ($hv['name'] ?: 'User') . ' (' . ($hv['email'] ?: 'N/A') . ')',
            'detail'   => $hv['reference_id'] . ' · ' . strtoupper($hv['type']) . ' of ' . formatCurrency($hv['amount']),
        ];
    }

    $lockStmt = $pdo->query(
        "SELECT name, email, failed_login_attempts, locked_until
         FROM users
         WHERE failed_login_attempts >= 3 OR (locked_until IS NOT NULL AND locked_until > NOW())"
    );
    foreach ($lockStmt->fetchAll() as $lk) {
        $isLocked = !empty($lk['locked_until']) && strtotime($lk['locked_until']) > time();
        $flags[] = [
            'severity' => $isLocked ? 'high' : 'medium',
            'rule'     => $isLocked ? 'Account Locked (5 Failed Logins)' : 'Repeated Failed Logins',
            'user'     => $lk['name'] . ' (' . $lk['email'] . ')',
            'detail'   => (int) $lk['failed_login_attempts'] . ' failed login attempt(s)' . ($isLocked ? ' · Locked until ' . formatDateTime($lk['locked_until']) : ''),
        ];
    }

    return $flags;
}

function getCustomerWalletBalance(PDO $pdo, int $userId): float
{
    $stmt = $pdo->prepare('SELECT balance FROM wallets WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ? (float) $row['balance'] : 0.00;
}

function svgIcon(string $name, string $class = 'icon'): string
{
    $icons = [
        'wallet' => '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>',
        'dashboard' => '<rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/>',
        'plus-circle' => '<circle cx="12" cy="12" r="10"/><path d="M8 12h8"/><path d="M12 8v8"/>',
        'send' => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'arrow-down-circle' => '<circle cx="12" cy="12" r="10"/><path d="M12 8v8"/><path d="m8 12 4 4 4-4"/>',
        'list' => '<path d="M8 6h13"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M3 6h.01"/><path d="M3 12h.01"/><path d="M3 18h.01"/>',
        'credit-card' => '<rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/>',
        'user' => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/>',
        'shield' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>',
        'eye' => '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'snowflake' => '<line x1="2" x2="22" y1="12" y2="12"/><line x1="12" x2="12" y1="2" y2="22"/><path d="m20 16-4-4 4-4"/><path d="m4 8 4 4-4 4"/><path d="m16 4-4 4-4-4"/><path d="m8 20 4-4 4 4"/>',
        'trash' => '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/>',
        'menu' => '<line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="18" y2="18"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
        'moon' => '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'qr' => '<rect width="5" height="5" x="3" y="3" rx="1"/><rect width="5" height="5" x="16" y="3" rx="1"/><rect width="5" height="5" x="3" y="16" rx="1"/><path d="M21 16h-3a2 2 0 0 0-2 2v3"/><path d="M21 21v.01"/><path d="M12 7v3a2 2 0 0 1-2 2H7"/><path d="M3 12h.01"/><path d="M12 3h.01"/><path d="M12 16v.01"/><path d="M16 12h1"/><path d="M21 12v.01"/><path d="M12 21v-1"/>',
        'smartphone' => '<rect width="14" height="20" x="5" y="2" rx="2" ry="2"/><path d="M12 18h.01"/>',
        'bank' => '<path d="M3 22h18"/><path d="M6 18v-7"/><path d="M10 18v-7"/><path d="M14 18v-7"/><path d="M18 18v-7"/><polygon points="12 2 20 7 4 7"/>',
        'home' => '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'printer' => '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect width="12" height="8" x="6" y="14"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" x2="12" y1="15" y2="3"/>',
        'receipt' => '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1Z"/><path d="M8 7h8"/><path d="M8 11h8"/><path d="M8 15h5"/>',
        'store' => '<path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M15 22v-4a2 2 0 0 0-2-2h-2a2 2 0 0 0-2 2v4"/><path d="M2 7h20"/><path d="M22 7v3a2 2 0 0 1-2 2v0a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 16 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 12 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 8 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 4 12v0a2 2 0 0 1-2-2V7"/>',
        'message' => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/>',
        'alert' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
    ];

    $paths = $icons[$name] ?? '';
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="' . e($class) . '" aria-hidden="true">' . $paths . '</svg>';
}
