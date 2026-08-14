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

    $payload = normalizeSubscriptionPayload($body, true);

    $statement = $pdo->prepare(
        'UPDATE su_subscriptions
         SET
            SU_NAME = :name,
            SU_LINK = :link,
            SU_SUBSCRIPTION_DATE = :subscriptionDate,
            SU_EXPIRATION_DATE = :expirationDate,
            SU_AMOUNT = :paymentAmount,
            SU_CURRENCY = :currency,
            SU_RENEWAL_INTERVAL = :renewalInterval,
            SU_CATEGORY = :category,
            SU_PAYMENT_METHOD = :paymentMethod,
            SU_AUTO_RENEW = :autoRenew,
            SU_REMINDER_DAYS = :reminderDays,
            SU_NOTES = :notes,
            SU_UPDATED_AT = CURRENT_TIMESTAMP
         WHERE SU_ID = :subscriptionId'
    );

    $statement->execute([
        ':subscriptionId' => $subscriptionId,
        ':name' => $payload['name'],
        ':link' => $payload['link'],
        ':subscriptionDate' => $payload['subscriptionDate'],
        ':expirationDate' => $payload['expirationDate'],
        ':paymentAmount' => $payload['paymentAmount'],
        ':currency' => $payload['currency'],
        ':renewalInterval' => $payload['renewalInterval'],
        ':category' => $payload['category'],
        ':paymentMethod' => $payload['paymentMethod'],
        ':autoRenew' => $payload['autoRenew'],
        ':reminderDays' => $payload['reminderDays'],
        ':notes' => $payload['notes']
    ]);

    sendJsonResponse(true, 'Subscription updated successfully.');
} catch (Throwable $exception) {
    sendErrorResponse('Could not update subscription.', 500, [
        'error' => $exception->getMessage()
    ]);
}
