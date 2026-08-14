<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../core/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(false, 'Method not allowed.', [], 405);
}

$input = getJsonInput();

$email = strtolower(trim($input['email'] ?? ''));
$token = trim($input['token'] ?? '');
$newPassword = $input['newPassword'] ?? '';

if ($email === '' || $token === '' || $newPassword === '') {
    sendJsonResponse(false, 'Email, token, and new password are required.', [], 422);
}

if (strlen($newPassword) < 8) {
    sendJsonResponse(false, 'Password must have at least 8 characters.', [], 422);
}

$tokenHash = hash('sha256', $token);

$query = "
    SELECT 
        pr_password_resets.PR_ID,
        pr_password_resets.PR_USER_ID
    FROM pr_password_resets
    INNER JOIN us_users
        ON us_users.US_ID = pr_password_resets.PR_USER_ID
    WHERE us_users.US_EMAIL = :email
    AND pr_password_resets.PR_TOKEN_HASH = :tokenHash
    AND pr_password_resets.PR_USED_AT IS NULL
    AND pr_password_resets.PR_EXPIRES_AT > NOW()
    AND us_users.US_IS_ACTIVE = 1
    LIMIT 1
";

$statement = $pdo->prepare($query);
$statement->execute([
    ':email' => $email,
    ':tokenHash' => $tokenHash
]);

$passwordReset = $statement->fetch();

if (!$passwordReset) {
    sendJsonResponse(false, 'Invalid or expired password reset link.', [], 400);
}

try {
    $pdo->beginTransaction();

    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

    $updatePasswordQuery = "
        UPDATE us_users
        SET US_PASSWORD_HASH = :passwordHash
        WHERE US_ID = :userId
    ";

    $updatePasswordStatement = $pdo->prepare($updatePasswordQuery);
    $updatePasswordStatement->execute([
        ':passwordHash' => $passwordHash,
        ':userId' => $passwordReset['PR_USER_ID']
    ]);

    $markUsedQuery = "
        UPDATE pr_password_resets
        SET PR_USED_AT = NOW()
        WHERE PR_ID = :passwordResetId
    ";

    $markUsedStatement = $pdo->prepare($markUsedQuery);
    $markUsedStatement->execute([
        ':passwordResetId' => $passwordReset['PR_ID']
    ]);

    $revokeTokensQuery = "
        UPDATE at_auth_tokens
        SET AT_REVOKED_AT = NOW()
        WHERE AT_USER_ID = :userId
        AND AT_REVOKED_AT IS NULL
    ";

    $revokeTokensStatement = $pdo->prepare($revokeTokensQuery);
    $revokeTokensStatement->execute([
        ':userId' => $passwordReset['PR_USER_ID']
    ]);

    $pdo->commit();

    sendJsonResponse(true, 'Password recovered successfully.');
} catch (Exception $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    sendJsonResponse(false, 'Unable to recover password.', [], 500);
}
