<?php

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/app.php';
require_once __DIR__ . '/../../core/response.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(false, 'Method not allowed.', [], 405);
}

$input = getJsonInput();

$email = strtolower(trim($input['email'] ?? ''));
$password = $input['password'] ?? '';

if ($email === '' || $password === '') {
    sendJsonResponse(false, 'Email and password are required.', [], 422);
}

$query = "
    SELECT 
        US_ID,
        US_PRIMARY_HOUSEHOLD_ID,
        US_FIRST_NAME,
        US_LAST_NAME,
        US_EMAIL,
        US_PASSWORD_HASH,
        US_IS_ACTIVE
    FROM us_users
    WHERE US_EMAIL = :email
    LIMIT 1
";

$statement = $pdo->prepare($query);
$statement->execute([
    ':email' => $email
]);

$user = $statement->fetch();

if (!$user || !password_verify($password, $user['US_PASSWORD_HASH'])) {
    sendJsonResponse(false, 'Invalid email or password.', [], 401);
}

if ((int) $user['US_IS_ACTIVE'] !== 1) {
    sendJsonResponse(false, 'Account is inactive.', [], 403);
}

$plainToken = bin2hex(random_bytes(32));
$tokenHash = hash('sha256', $plainToken);

$expiresAt = (new DateTime())
    ->modify("+{$authTokenDays} days")
    ->format('Y-m-d H:i:s');

$insertTokenQuery = "
    INSERT INTO at_auth_tokens (
        AT_USER_ID,
        AT_TOKEN_HASH,
        AT_EXPIRES_AT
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

$householdsQuery = "
    SELECT 
        ho_households.HO_ID,
        ho_households.HO_NAME,
        uh_user_households.UH_ROLE
    FROM uh_user_households
    INNER JOIN ho_households
        ON ho_households.HO_ID = uh_user_households.UH_HOUSEHOLD_ID
    WHERE uh_user_households.UH_USER_ID = :userId
    AND uh_user_households.UH_IS_ACTIVE = 1
    ORDER BY ho_households.HO_NAME ASC
";

$householdsStatement = $pdo->prepare($householdsQuery);
$householdsStatement->execute([
    ':userId' => $user['US_ID']
]);

$households = $householdsStatement->fetchAll();

sendJsonResponse(true, 'Login successful.', [
    'token' => $plainToken,
    'expiresAt' => $expiresAt,
    'user' => [
        'id' => (int) $user['US_ID'],
        'firstName' => $user['US_FIRST_NAME'],
        'lastName' => $user['US_LAST_NAME'],
        'email' => $user['US_EMAIL'],
        'primaryHouseholdId' => $user['US_PRIMARY_HOUSEHOLD_ID'] ? (int) $user['US_PRIMARY_HOUSEHOLD_ID'] : null
    ],
    'households' => array_map(function ($household) {
        return [
            'id' => (int) $household['HO_ID'],
            'name' => $household['HO_NAME'],
            'role' => $household['UH_ROLE']
        ];
    }, $households)
]);
