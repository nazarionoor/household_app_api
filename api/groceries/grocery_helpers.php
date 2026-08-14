<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/request.php';
require_once __DIR__ . '/../middleware/auth.php';

function applyGroceriesBootstrap(): PDO
{
    applyCorsHeaders();
    handleOptionsRequest();

    return getDatabaseConnection();
}

function getGroceryHouseholdRole(PDO $pdo, int $userId, int $householdId): ?string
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

function requireGroceryHouseholdAccess(PDO $pdo, int $userId, int $householdId): string
{
    if ($householdId <= 0) {
        sendErrorResponse('householdId is required.', 422);
    }

    $role = getGroceryHouseholdRole($pdo, $userId, $householdId);

    if ($role === null) {
        sendErrorResponse('You do not have access to this household.', 403);
    }

    return $role;
}

function getOrCreateActiveGroceryList(PDO $pdo, int $householdId, int $userId): array
{
    $statement = $pdo->prepare(
        "SELECT *
         FROM gr_grocery_lists
         WHERE GR_HOUSEHOLD_ID = :householdId
           AND GR_STATUS = 'active'
         ORDER BY GR_ID DESC
         LIMIT 1"
    );

    $statement->execute([
        ':householdId' => $householdId
    ]);

    $list = $statement->fetch();

    if ($list) {
        return $list;
    }

    $title = 'Active List Groceries - ' . date('Y-m-d');

    $insertStatement = $pdo->prepare(
        "INSERT INTO gr_grocery_lists (
            GR_HOUSEHOLD_ID,
            GR_CREATED_BY_USER_ID,
            GR_TITLE,
            GR_STATUS,
            GR_OPENED_AT
        ) VALUES (
            :householdId,
            :createdByUserId,
            :title,
            'active',
            NOW()
        )"
    );

    $insertStatement->execute([
        ':householdId' => $householdId,
        ':createdByUserId' => $userId,
        ':title' => $title
    ]);

    $listId = (int) $pdo->lastInsertId();

    $newStatement = $pdo->prepare(
        'SELECT *
         FROM gr_grocery_lists
         WHERE GR_ID = :listId
         LIMIT 1'
    );

    $newStatement->execute([
        ':listId' => $listId
    ]);

    return $newStatement->fetch();
}

function getGroceryItemOrFail(PDO $pdo, int $itemId): array
{
    if ($itemId <= 0) {
        sendErrorResponse('itemId is required.', 422);
    }

    $statement = $pdo->prepare(
        'SELECT *
         FROM gi_grocery_items
         WHERE GI_ID = :itemId
         LIMIT 1'
    );

    $statement->execute([
        ':itemId' => $itemId
    ]);

    $item = $statement->fetch();

    if (!$item) {
        sendErrorResponse('Grocery item not found.', 404);
    }

    return $item;
}

function getGroceryListOrFail(PDO $pdo, int $listId): array
{
    if ($listId <= 0) {
        sendErrorResponse('listId is required.', 422);
    }

    $statement = $pdo->prepare(
        'SELECT *
         FROM gr_grocery_lists
         WHERE GR_ID = :listId
         LIMIT 1'
    );

    $statement->execute([
        ':listId' => $listId
    ]);

    $list = $statement->fetch();

    if (!$list) {
        sendErrorResponse('Grocery list not found.', 404);
    }

    return $list;
}

function normalizeGroceryItemPayload(array $body, bool $isUpdate = false): array
{
    $itemName = isset($body['itemName']) ? trim((string) $body['itemName']) : '';
    $quantity = isset($body['quantity']) ? trim((string) $body['quantity']) : '';
    $unit = isset($body['unit']) ? trim((string) $body['unit']) : '';
    $category = isset($body['category']) ? trim((string) $body['category']) : '';
    $notes = isset($body['notes']) ? trim((string) $body['notes']) : '';

    if ($itemName === '') {
        sendErrorResponse('Item name is required.', 422);
    }

    if (mb_strlen($itemName) > 160) {
        sendErrorResponse('Item name cannot be longer than 160 characters.', 422);
    }

    if (mb_strlen($quantity) > 60) {
        sendErrorResponse('Quantity cannot be longer than 60 characters.', 422);
    }

    if (mb_strlen($unit) > 60) {
        sendErrorResponse('Unit cannot be longer than 60 characters.', 422);
    }

    if (mb_strlen($category) > 100) {
        sendErrorResponse('Category cannot be longer than 100 characters.', 422);
    }

    return [
        'itemName' => $itemName,
        'quantity' => $quantity !== '' ? $quantity : null,
        'unit' => $unit !== '' ? $unit : null,
        'category' => $category !== '' ? $category : null,
        'notes' => $notes !== '' ? $notes : null
    ];
}

function mapGroceryListRow(array $row): array
{
    return [
        'id' => (int) $row['GR_ID'],
        'householdId' => (int) $row['GR_HOUSEHOLD_ID'],
        'createdByUserId' => (int) $row['GR_CREATED_BY_USER_ID'],
        'title' => $row['GR_TITLE'],
        'status' => $row['GR_STATUS'],
        'openedAt' => $row['GR_OPENED_AT'],
        'closedAt' => $row['GR_CLOSED_AT'] ?? null,
        'closedByUserId' => isset($row['GR_CLOSED_BY_USER_ID']) ? (int) $row['GR_CLOSED_BY_USER_ID'] : null,
        'createdAt' => $row['GR_CREATED_AT'],
        'updatedAt' => $row['GR_UPDATED_AT']
    ];
}

function mapGroceryItemRow(array $row): array
{
    $displayName = trim((string) ($row['US_FIRST_NAME'] ?? '') . ' ' . (string) ($row['US_LAST_NAME'] ?? ''));
    if ($displayName === '') {
        $displayName = $row['US_EMAIL'] ?? 'Unknown';
    }

    $markedByName = trim((string) ($row['MARKED_FIRST_NAME'] ?? '') . ' ' . (string) ($row['MARKED_LAST_NAME'] ?? ''));
    if ($markedByName === '') {
        $markedByName = $row['MARKED_EMAIL'] ?? null;
    }

    return [
        'id' => (int) $row['GI_ID'],
        'listId' => (int) $row['GI_LIST_ID'],
        'householdId' => (int) $row['GI_HOUSEHOLD_ID'],
        'createdByUserId' => (int) $row['GI_CREATED_BY_USER_ID'],
        'createdByName' => $displayName,
        'itemName' => $row['GI_ITEM_NAME'],
        'quantity' => $row['GI_QUANTITY'],
        'unit' => $row['GI_UNIT'],
        'category' => $row['GI_CATEGORY'],
        'notes' => $row['GI_NOTES'],
        'status' => $row['GI_STATUS'],
        'isCarryOver' => (int) $row['GI_IS_CARRY_OVER'] === 1,
        'carriedFromItemId' => isset($row['GI_CARRIED_FROM_ITEM_ID']) ? (int) $row['GI_CARRIED_FROM_ITEM_ID'] : null,
        'markedByUserId' => isset($row['GI_MARKED_BY_USER_ID']) ? (int) $row['GI_MARKED_BY_USER_ID'] : null,
        'markedByName' => $markedByName,
        'markedAt' => $row['GI_MARKED_AT'],
        'createdAt' => $row['GI_CREATED_AT'],
        'updatedAt' => $row['GI_UPDATED_AT']
    ];
}
