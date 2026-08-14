<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/request.php';
require_once __DIR__ . '/../middleware/auth.php';

applyCorsHeaders();
handleOptionsRequest();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendErrorResponse('Method not allowed.', 405);
}

try {
    $pdo = getDatabaseConnection();
    $userId = getAuthenticatedUserId($pdo);
    $householdId = isset($_GET['householdId']) ? (int) $_GET['householdId'] : 0;

    if ($householdId <= 0) {
        sendErrorResponse('householdId is required.', 422);
    }

    $accessStatement = $pdo->prepare(
        'SELECT UH_ID
         FROM uh_user_households
         WHERE UH_USER_ID = :userId
           AND UH_HOUSEHOLD_ID = :householdId
           AND UH_IS_ACTIVE = 1
         LIMIT 1'
    );

    $accessStatement->execute([
        ':userId' => $userId,
        ':householdId' => $householdId
    ]);

    if (!$accessStatement->fetch()) {
        sendErrorResponse('You do not have access to this household.', 403);
    }

    $statement = $pdo->prepare(
        'SELECT
            us_users.US_ID,
            us_users.US_FIRST_NAME,
            us_users.US_LAST_NAME,
            us_users.US_EMAIL,
            uh_user_households.UH_ROLE
         FROM uh_user_households
         INNER JOIN us_users
            ON us_users.US_ID = uh_user_households.UH_USER_ID
         WHERE uh_user_households.UH_HOUSEHOLD_ID = :householdId
           AND uh_user_households.UH_IS_ACTIVE = 1
           AND us_users.US_IS_ACTIVE = 1
         ORDER BY us_users.US_FIRST_NAME ASC, us_users.US_LAST_NAME ASC'
    );

    $statement->execute([
        ':householdId' => $householdId
    ]);

    $users = array_map(function (array $row): array {
        return [
            'id' => (int) $row['US_ID'],
            'firstName' => $row['US_FIRST_NAME'],
            'lastName' => $row['US_LAST_NAME'],
            'email' => $row['US_EMAIL'],
            'role' => $row['UH_ROLE'],
            'displayName' => trim($row['US_FIRST_NAME'] . ' ' . $row['US_LAST_NAME'])
        ];
    }, $statement->fetchAll());

    sendJsonResponse(true, 'Household users loaded.', [
        'users' => $users
    ]);
} catch (Throwable $exception) {
    sendErrorResponse('Could not load household users.', 500, [
        'error' => $exception->getMessage()
    ]);
}
