<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../core/response.php';
require_once __DIR__ . '/../../core/auth_middleware.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(false, 'Method not allowed.', [], 405);
}

$token = getBearerToken();

if (!$token) {
    sendJsonResponse(false, 'Missing authentication token.', [], 401);
}

$tokenHash = hash('sha256', $token);

$query = "
    UPDATE at_auth_tokens
    SET AT_REVOKED_AT = NOW()
    WHERE AT_TOKEN_HASH = :tokenHash
    AND AT_REVOKED_AT IS NULL
";

$statement = $pdo->prepare($query);
$statement->execute([
    ':tokenHash' => $tokenHash
]);

sendJsonResponse(true, 'Logout successful.');
