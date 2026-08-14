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
    $payload = normalizeGroceryItemPayload($body);

    $statement = $pdo->prepare(
        "INSERT INTO gi_grocery_items (
            GI_LIST_ID,
            GI_HOUSEHOLD_ID,
            GI_CREATED_BY_USER_ID,
            GI_ITEM_NAME,
            GI_QUANTITY,
            GI_UNIT,
            GI_CATEGORY,
            GI_NOTES,
            GI_STATUS
        ) VALUES (
            :listId,
            :householdId,
            :createdByUserId,
            :itemName,
            :quantity,
            :unit,
            :category,
            :notes,
            'pending'
        )"
    );

    $statement->execute([
        ':listId' => (int) $activeList['GR_ID'],
        ':householdId' => $householdId,
        ':createdByUserId' => $userId,
        ':itemName' => $payload['itemName'],
        ':quantity' => $payload['quantity'],
        ':unit' => $payload['unit'],
        ':category' => $payload['category'],
        ':notes' => $payload['notes']
    ]);

    sendJsonResponse(true, 'Grocery item added successfully.', [
        'itemId' => (int) $pdo->lastInsertId(),
        'list' => mapGroceryListRow($activeList)
    ], 201);
} catch (Throwable $exception) {
    sendErrorResponse('Could not add grocery item.', 500, [
        'error' => $exception->getMessage()
    ]);
}
