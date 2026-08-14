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

    $householdId = isset($body['householdId']) ? (int) $body['householdId'] : 0;
    requireSubscriptionHouseholdAccess($pdo, $userId, $householdId);

    $payload = normalizeSubscriptionPayload($body);

    $statement = $pdo->prepare(
        'INSERT INTO su_subscriptions (
            SU_HOUSEHOLD_ID,
            SU_CREATED_BY_USER_ID,
            SU_NAME,
            SU_LINK,
            SU_SUBSCRIPTION_DATE,
            SU_EXPIRATION_DATE,
            SU_AMOUNT,
            SU_CURRENCY,
            SU_RENEWAL_INTERVAL,
            SU_CATEGORY,
            SU_PAYMENT_METHOD,
            SU_AUTO_RENEW,
            SU_REMINDER_DAYS,
            SU_NOTES,
            SU_IS_ACTIVE
        ) VALUES (
            :householdId,
            :createdByUserId,
            :name,
            :link,
            :subscriptionDate,
            :expirationDate,
            :paymentAmount,
            :currency,
            :renewalInterval,
            :category,
            :paymentMethod,
            :autoRenew,
            :reminderDays,
            :notes,
            1
        )'
    );

    $statement->execute([
        ':householdId' => $householdId,
        ':createdByUserId' => $userId,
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

    sendJsonResponse(true, 'Subscription added successfully.', [
        'subscriptionId' => (int) $pdo->lastInsertId()
    ], 201);
} catch (Throwable $exception) {
    sendErrorResponse('Could not add subscription.', 500, [
        'error' => $exception->getMessage()
    ]);
}
