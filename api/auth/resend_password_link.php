<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(false, 'Method not allowed.', [], 405);
}

$input = getJsonInput();

$email = strtolower(trim($input['email'] ?? ''));

if ($email === '') {
    sendJsonResponse(false, 'Email is required.', [], 422);
}

$userQuery = "
    SELECT US_ID, US_EMAIL
    FROM us_users
    WHERE US_EMAIL = :email
    AND US_IS_ACTIVE = 1
    LIMIT 1
";

$userStatement = $pdo->prepare($userQuery);
$userStatement->execute([
    ':email' => $email
]);

$user = $userStatement->fetch();

if (!$user) {
    sendJsonResponse(true, 'If this email exists, a new password reset link has been sent.');
}

$invalidateOldTokensQuery = "
    UPDATE pr_password_resets
    SET PR_USED_AT = NOW()
    WHERE PR_USER_ID = :userId
    AND PR_USED_AT IS NULL
";

$invalidateOldTokensStatement = $pdo->prepare($invalidateOldTokensQuery);
$invalidateOldTokensStatement->execute([
    ':userId' => $user['US_ID']
]);

$plainToken = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $plainToken);

$expiresAt = (new DateTime())
    ->modify("+{$passwordResetTokenMinutes} minutes")
    ->format('Y-m-d H:i:s');

$insertTokenQuery = "
    INSERT INTO pr_password_resets (
        PR_USER_ID,
        PR_TOKEN_HASH,
        PR_EXPIRES_AT
    ) VALUES (
        :userId,
        :tokenHash,
        :expiresAt
    )
";

$insertTokenStatement = $pdo->prepare($insertTokenQuery);
$insertTokenStatement->execute([
    ':userId' => $user['US_ID'],
    ':tokenHash' => $tokenHash,
    ':expiresAt' => $expiresAt
]);

$resetLink = "{$frontendUrl}/recover-password?token={$plainToken}&email=" . urlencode($email);

sendPasswordResetEmail($email, $resetLink);

sendJsonResponse(true, 'If this email exists, a new password reset link has been sent.');
