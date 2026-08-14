<?php

require_once __DIR__ . '/grocery_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    applyCorsHeaders();
    handleOptionsRequest();
    sendErrorResponse('Method not allowed.', 405);
}

try {
    $pdo = applyGroceriesBootstrap();
    $userId = getAuthenticatedUserId($pdo);
    $body = getJsonRequestBody();

    $householdId = isset($body['householdId']) ? (int) $body['householdId'] : 0;
    requireGroceryHouseholdAccess($pdo, $userId, $householdId);

    $activeList = getOrCreateActiveGroceryList($pdo, $householdId, $userId);
    $listId = (int) $activeList['GR_ID'];

    $pdo->beginTransaction();

    $remainingStatement = $pdo->prepare(
        "SELECT *
         FROM gi_grocery_items
         WHERE GI_LIST_ID = :listId
           AND GI_HOUSEHOLD_ID = :householdId
           AND GI_STATUS IN ('pending', 'not_found')
         ORDER BY GI_CREATED_AT ASC"
    );

    $remainingStatement->execute([
        ':listId' => $listId,
        ':householdId' => $householdId
    ]);

    $remainingItems = $remainingStatement->fetchAll();

    $closeStatement = $pdo->prepare(
        "UPDATE gr_grocery_lists
         SET GR_STATUS = 'archived',
             GR_CLOSED_BY_USER_ID = :closedByUserId,
             GR_CLOSED_AT = NOW(),
             GR_UPDATED_AT = CURRENT_TIMESTAMP
         WHERE GR_ID = :listId
           AND GR_STATUS = 'active'"
    );

    $closeStatement->execute([
        ':listId' => $listId,
        ':closedByUserId' => $userId
    ]);

    $newTitle = 'Active List Groceries - ' . date('Y-m-d');
    $newListStatement = $pdo->prepare(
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

    $newListStatement->execute([
        ':householdId' => $householdId,
        ':createdByUserId' => $userId,
        ':title' => $newTitle
    ]);

    $newListId = (int) $pdo->lastInsertId();

    $carryStatement = $pdo->prepare(
        "INSERT INTO gi_grocery_items (
            GI_LIST_ID,
            GI_HOUSEHOLD_ID,
            GI_CREATED_BY_USER_ID,
            GI_ITEM_NAME,
            GI_QUANTITY,
            GI_UNIT,
            GI_CATEGORY,
            GI_NOTES,
            GI_STATUS,
            GI_IS_CARRY_OVER,
            GI_CARRIED_FROM_ITEM_ID
        ) VALUES (
            :newListId,
            :householdId,
            :createdByUserId,
            :itemName,
            :quantity,
            :unit,
            :category,
            :notes,
            'pending',
            1,
            :carriedFromItemId
        )"
    );

    foreach ($remainingItems as $remainingItem) {
        $carryStatement->execute([
            ':newListId' => $newListId,
            ':householdId' => $householdId,
            ':createdByUserId' => (int) $remainingItem['GI_CREATED_BY_USER_ID'],
            ':itemName' => $remainingItem['GI_ITEM_NAME'],
            ':quantity' => $remainingItem['GI_QUANTITY'],
            ':unit' => $remainingItem['GI_UNIT'],
            ':category' => $remainingItem['GI_CATEGORY'],
            ':notes' => $remainingItem['GI_NOTES'],
            ':carriedFromItemId' => (int) $remainingItem['GI_ID']
        ]);
    }

    $newList = getGroceryListOrFail($pdo, $newListId);
    $pdo->commit();

    sendJsonResponse(true, 'Grocery list archived. Remaining items were moved to the new active list.', [
        'closedListId' => $listId,
        'newList' => mapGroceryListRow($newList),
        'carriedItemsCount' => count($remainingItems)
    ]);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    sendErrorResponse('Could not close grocery list.', 500, [
        'error' => $exception->getMessage()
    ]);
}
