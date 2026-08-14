<?php

require_once __DIR__ . '/subscription_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    applyCorsHeaders();
    handleOptionsRequest();
    sendErrorResponse('Method not allowed.', 405);
}

try {
    $pdo = applySubscriptionBootstrap();
    $userId = getAuthenticatedUserId($pdo);
    $body = getJsonRequestBody();

    $subscriptionId = isset($body['subscriptionId']) ? (int) $body['subscriptionId'] : 0;
    $subscription = getSubscriptionOrFail($pdo, $subscriptionId);
    requireSubscriptionWriteAccess($pdo, $userId, $subscription);

    $statement = $pdo->prepare(
        'UPDATE su_subscriptions
         SET SU_IS_ACTIVE = 0,
             SU_UPDATED_AT = CURRENT_TIMESTAMP
         WHERE SU_ID = :subscriptionId'
    );

    $statement->execute([
        ':subscriptionId' => $subscriptionId
    ]);

    sendJsonResponse(true, 'Subscription archived successfully.');
} catch (Throwable $exception) {
    sendErrorResponse('Could not archive subscription.', 500, [
        'error' => $exception->getMessage()
    ]);
}
