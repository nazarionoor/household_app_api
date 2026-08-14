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

    $itemId = isset($body['itemId']) ? (int) $body['itemId'] : 0;
    $item = getGroceryItemOrFail($pdo, $itemId);
    requireGroceryHouseholdAccess($pdo, $userId, (int) $item['GI_HOUSEHOLD_ID']);

    $statement = $pdo->prepare(
        'UPDATE gi_grocery_items
         SET GI_STATUS = "bought",
             GI_MARKED_BY_USER_ID = :markedByUserId,
             GI_MARKED_AT = NOW(),
             GI_UPDATED_AT = CURRENT_TIMESTAMP
         WHERE GI_ID = :itemId'
    );

    $statement->execute([
        ':itemId' => $itemId,
        ':markedByUserId' => $userId
    ]);

    sendJsonResponse(true, 'Grocery item marked as bought.');
} catch (Throwable $exception) {
    sendErrorResponse('Could not mark grocery item as bought.', 500, [
        'error' => $exception->getMessage()
    ]);
}
