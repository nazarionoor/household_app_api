<?php

require_once __DIR__ . '/../helpers/request.php';
require_once __DIR__ . '/../helpers/response.php';

/**
 * Replace this function body if your existing login system uses JWT
 * or another authentication mechanism.
 *
 * Current implementation expects:
 * - Authorization: Bearer RAW_TOKEN
 * - Table: us_auth_tokens
 * - Stored value: hash('sha256', RAW_TOKEN)
 */
function getAuthenticatedUserId(PDO $pdo): int
{
    $token = getBearerToken();

    if ($token === null || $token === '') {
        sendErrorResponse('Missing authorization token.', 401);
    }

    $tokenHash = hash('sha256', $token);

    $statement = $pdo->prepare(
        'SELECT AT_USER_ID
         FROM at_auth_tokens
         WHERE AT_TOKEN_HASH = :tokenHash
           AND AT_REVOKED_AT IS NULL
           AND AT_EXPIRES_AT > NOW()
         LIMIT 1'
    );

    $statement->execute([
        ':tokenHash' => $tokenHash
    ]);

    $authRow = $statement->fetch();

    if (!$authRow) {
        sendErrorResponse('Invalid or expired authorization token.', 401);
    }

    return (int) $authRow['AT_USER_ID'];
}
