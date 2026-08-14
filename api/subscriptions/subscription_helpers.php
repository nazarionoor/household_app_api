<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/request.php';
require_once __DIR__ . '/../middleware/auth.php';

function applySubscriptionBootstrap(): PDO
{
    applyCorsHeaders();
    handleOptionsRequest();

    return getDatabaseConnection();
}

function getCurrentHouseholdRole(PDO $pdo, int $userId, int $householdId): ?string
{
    $statement = $pdo->prepare(
        'SELECT UH_ROLE
         FROM uh_user_households
         WHERE UH_USER_ID = :userId
           AND UH_HOUSEHOLD_ID = :householdId
           AND UH_IS_ACTIVE = 1
         LIMIT 1'
    );

    $statement->execute([
        ':userId' => $userId,
        ':householdId' => $householdId
    ]);

    $row = $statement->fetch();

    return $row ? (string) $row['UH_ROLE'] : null;
}

function requireSubscriptionHouseholdAccess(PDO $pdo, int $userId, int $householdId): string
{
    if ($householdId <= 0) {
        sendErrorResponse('householdId is required.', 422);
    }

    $role = getCurrentHouseholdRole($pdo, $userId, $householdId);

    if ($role === null) {
        sendErrorResponse('You do not have access to this household.', 403);
    }

    return $role;
}

function getSubscriptionOrFail(PDO $pdo, int $subscriptionId): array
{
    if ($subscriptionId <= 0) {
        sendErrorResponse('subscriptionId is required.', 422);
    }

    $statement = $pdo->prepare(
        'SELECT *
         FROM su_subscriptions
         WHERE SU_ID = :subscriptionId
         LIMIT 1'
    );

    $statement->execute([
        ':subscriptionId' => $subscriptionId
    ]);

    $subscription = $statement->fetch();

    if (!$subscription) {
        sendErrorResponse('Subscription not found.', 404);
    }

    return $subscription;
}

function requireSubscriptionWriteAccess(PDO $pdo, int $userId, array $subscription): void
{
    $householdId = (int) $subscription['SU_HOUSEHOLD_ID'];
    $role = requireSubscriptionHouseholdAccess($pdo, $userId, $householdId);
    $createdByUserId = (int) $subscription['SU_CREATED_BY_USER_ID'];

    if ($createdByUserId !== $userId && !in_array($role, ['owner', 'admin'], true)) {
        sendErrorResponse('Only the creator, household owner, or household admin can change this subscription.', 403);
    }
}

function validateDateValue(?string $value, string $fieldName, bool $required): ?string
{
    $value = $value !== null ? trim($value) : '';

    if ($value === '') {
        if ($required) {
            sendErrorResponse($fieldName . ' is required.', 422);
        }

        return null;
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);
    $errors = DateTime::getLastErrors();

    if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
        sendErrorResponse($fieldName . ' must use YYYY-MM-DD format.', 422);
    }

    return $date->format('Y-m-d');
}

function normalizeSubscriptionPayload(array $body, bool $isUpdate = false): array
{
    $name = isset($body['name']) ? trim((string) $body['name']) : '';
    $link = isset($body['link']) ? trim((string) $body['link']) : null;
    $category = isset($body['category']) ? trim((string) $body['category']) : null;
    $paymentMethod = isset($body['paymentMethod']) ? trim((string) $body['paymentMethod']) : null;
    $notes = isset($body['notes']) ? trim((string) $body['notes']) : null;
    $currency = isset($body['currency']) ? strtoupper(trim((string) $body['currency'])) : 'EUR';
    $renewalInterval = isset($body['renewalInterval']) ? strtolower(trim((string) $body['renewalInterval'])) : 'monthly';
    $paymentAmount = isset($body['paymentAmount']) ? (float) $body['paymentAmount'] : -1;
    $autoRenew = !empty($body['autoRenew']) ? 1 : 0;
    $reminderDays = isset($body['reminderDays']) ? (int) $body['reminderDays'] : 7;

    $allowedIntervals = ['daily', 'weekly', 'monthly', 'quarterly', 'yearly'];

    if ($name === '') {
        sendErrorResponse('Subscription name is required.', 422);
    }

    if (strlen($name) > 150) {
        sendErrorResponse('Subscription name must be 150 characters or less.', 422);
    }

    if ($link !== null && $link !== '' && !filter_var($link, FILTER_VALIDATE_URL)) {
        sendErrorResponse('Subscription link must be a valid URL.', 422);
    }

    if ($paymentAmount < 0) {
        sendErrorResponse('paymentAmount must be zero or greater.', 422);
    }

    if (!preg_match('/^[A-Z]{3}$/', $currency)) {
        sendErrorResponse('currency must be a 3-letter code such as EUR, USD, or GBP.', 422);
    }

    if (!in_array($renewalInterval, $allowedIntervals, true)) {
        sendErrorResponse('renewalInterval must be daily, weekly, monthly, quarterly, or yearly.', 422);
    }

    if ($reminderDays < 0 || $reminderDays > 365) {
        sendErrorResponse('reminderDays must be between 0 and 365.', 422);
    }

    $subscriptionDate = validateDateValue($body['subscriptionDate'] ?? null, 'subscriptionDate', true);
    $expirationDate = validateDateValue($body['expirationDate'] ?? null, 'expirationDate', false);

    if ($expirationDate !== null && $subscriptionDate !== null && $expirationDate < $subscriptionDate) {
        sendErrorResponse('expirationDate cannot be before subscriptionDate.', 422);
    }

    return [
        'name' => $name,
        'link' => $link !== '' ? $link : null,
        'subscriptionDate' => $subscriptionDate,
        'expirationDate' => $expirationDate,
        'paymentAmount' => $paymentAmount,
        'currency' => $currency,
        'renewalInterval' => $renewalInterval,
        'category' => $category !== '' ? $category : null,
        'paymentMethod' => $paymentMethod !== '' ? $paymentMethod : null,
        'autoRenew' => $autoRenew,
        'reminderDays' => $reminderDays,
        'notes' => $notes !== '' ? $notes : null
    ];
}

function mapSubscriptionRow(array $row): array
{
    return [
        'id' => (int) $row['SU_ID'],
        'householdId' => (int) $row['SU_HOUSEHOLD_ID'],
        'createdByUserId' => (int) $row['SU_CREATED_BY_USER_ID'],
        'createdByName' => trim(($row['US_FIRST_NAME'] ?? '') . ' ' . ($row['US_LAST_NAME'] ?? '')),
        'name' => $row['SU_NAME'],
        'link' => $row['SU_LINK'] ?? null,
        'subscriptionDate' => $row['SU_SUBSCRIPTION_DATE'] ?? null,
        'expirationDate' => $row['SU_EXPIRATION_DATE'] ?? null,
        'paymentAmount' => (float) $row['SU_AMOUNT'],
        'currency' => $row['SU_CURRENCY'],
        'renewalInterval' => $row['SU_RENEWAL_INTERVAL'],
        'category' => $row['SU_CATEGORY'] ?? null,
        'paymentMethod' => $row['SU_PAYMENT_METHOD'] ?? null,
        'autoRenew' => isset($row['SU_AUTO_RENEW']) ? (int) $row['SU_AUTO_RENEW'] : 0,
        'reminderDays' => isset($row['SU_REMINDER_DAYS']) ? (int) $row['SU_REMINDER_DAYS'] : 7,
        'notes' => $row['SU_NOTES'] ?? null,
        'isActive' => (int) $row['SU_IS_ACTIVE'],
        'createdAt' => $row['SU_CREATED_AT'],
        'updatedAt' => $row['SU_UPDATED_AT']
    ];
}
