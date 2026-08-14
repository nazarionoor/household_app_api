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
        'DELETE FROM su_subscriptions
         WHERE SU_ID = :subscriptionId'
    );

    $statement->execute([
        ':subscriptionId' => $subscriptionId
    ]);

    sendJsonResponse(true, 'Subscription deleted successfully.');
} catch (Throwable $exception) {
    sendErrorResponse('Could not delete subscription.', 500, [
        'error' => $exception->getMessage()
    ]);
}
