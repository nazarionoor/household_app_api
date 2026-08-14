<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/response.php';

function getBearerToken(): ?string
{
    $headers = getallheaders();

    if (!isset($headers['Authorization'])) {
        return null;
    }

    if (!preg_match('/Bearer\s(\S+)/', $headers['Authorization'], $matches)) {
        return null;
    }

    return $matches[1];
}

function requireAuth(PDO $pdo): array
{
    $token = getBearerToken();

    if (!$token) {
        sendJsonResponse(false, 'Missing authentication token.', [], 401);
    }

    $tokenHash = hash('sha256', $token);

    $query = "
        SELECT 
            at_auth_tokens.AT_ID,
            at_auth_tokens.AT_USER_ID,
            us_users.US_EMAIL,
            us_users.US_FIRST_NAME,
            us_users.US_LAST_NAME,
            us_users.US_PRIMARY_HOUSEHOLD_ID
        FROM at_auth_tokens
        INNER JOIN us_users 
            ON us_users.US_ID = at_auth_tokens.AT_USER_ID
        WHERE at_auth_tokens.AT_TOKEN_HASH = :tokenHash
        AND at_auth_tokens.AT_REVOKED_AT IS NULL
        AND at_auth_tokens.AT_EXPIRES_AT > NOW()
        AND us_users.US_IS_ACTIVE = 1
        LIMIT 1
    ";

    $statement = $pdo->prepare($query);
    $statement->execute([
        ':tokenHash' => $tokenHash
    ]);

    $user = $statement->fetch();

    if (!$user) {
        sendJsonResponse(false, 'Invalid or expired authentication token.', [], 401);
    }

    return $user;
}

function requireHouseholdAccess(PDO $pdo, int $userId, int $householdId): void
{
    $query = "
        SELECT UH_ID
        FROM uh_user_households
        WHERE UH_USER_ID = :userId
        AND UH_HOUSEHOLD_ID = :householdId
        AND UH_IS_ACTIVE = 1
        LIMIT 1
    ";

    $statement = $pdo->prepare($query);
    $statement->execute([
        ':userId' => $userId,
        ':householdId' => $householdId
    ]);

    if (!$statement->fetch()) {
        sendJsonResponse(false, 'You do not have access to this household.', [], 403);
    }
}
