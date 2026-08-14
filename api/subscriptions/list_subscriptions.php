<?php

require_once __DIR__ . '/subscription_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    applyCorsHeaders();
    handleOptionsRequest();
    sendErrorResponse('Method not allowed.', 405);
}

try {
    $pdo = applySubscriptionBootstrap();
    $userId = getAuthenticatedUserId($pdo);

    $householdId = isset($_GET['householdId']) ? (int) $_GET['householdId'] : 0;
    $filterUserId = isset($_GET['userId']) && $_GET['userId'] !== '' && $_GET['userId'] !== 'all'
        ? (int) $_GET['userId']
        : 0;
    $status = isset($_GET['status']) ? strtolower(trim((string) $_GET['status'])) : 'active';

    requireSubscriptionHouseholdAccess($pdo, $userId, $householdId);

    $where = ['su_subscriptions.SU_HOUSEHOLD_ID = :householdId'];
    $params = [':householdId' => $householdId];

    if ($filterUserId > 0) {
        $where[] = 'su_subscriptions.SU_CREATED_BY_USER_ID = :filterUserId';
        $params[':filterUserId'] = $filterUserId;
    }

    if ($status === 'active') {
        $where[] = 'su_subscriptions.SU_IS_ACTIVE = 1';
    } elseif ($status === 'archived') {
        $where[] = 'su_subscriptions.SU_IS_ACTIVE = 0';
    } elseif ($status !== 'all') {
        sendErrorResponse('status must be active, archived, or all.', 422);
    }

    $sql = '
        SELECT
            su_subscriptions.*,
            us_users.US_FIRST_NAME,
            us_users.US_LAST_NAME
        FROM su_subscriptions
        INNER JOIN us_users
            ON us_users.US_ID = su_subscriptions.SU_CREATED_BY_USER_ID
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY
            su_subscriptions.SU_IS_ACTIVE DESC,
            su_subscriptions.SU_EXPIRATION_DATE IS NULL,
            su_subscriptions.SU_EXPIRATION_DATE ASC,
            su_subscriptions.SU_NAME ASC
    ';

    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    $subscriptions = array_map('mapSubscriptionRow', $statement->fetchAll());

    sendJsonResponse(true, 'Subscriptions loaded.', [
        'subscriptions' => $subscriptions
    ]);
} catch (Throwable $exception) {
    sendErrorResponse('Could not load subscriptions.', 500, [
        'error' => $exception->getMessage()
    ]);
}
