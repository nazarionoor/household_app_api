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

    $payload = normalizeGroceryItemPayload($body, true);

    $statement = $pdo->prepare(
        'UPDATE gi_grocery_items
         SET GI_ITEM_NAME = :itemName,
             GI_QUANTITY = :quantity,
             GI_UNIT = :unit,
             GI_CATEGORY = :category,
             GI_NOTES = :notes,
             GI_UPDATED_AT = CURRENT_TIMESTAMP
         WHERE GI_ID = :itemId'
    );

    $statement->execute([
        ':itemId' => $itemId,
        ':itemName' => $payload['itemName'],
        ':quantity' => $payload['quantity'],
        ':unit' => $payload['unit'],
        ':category' => $payload['category'],
        ':notes' => $payload['notes']
    ]);

    sendJsonResponse(true, 'Grocery item updated successfully.');
} catch (Throwable $exception) {
    sendErrorResponse('Could not update grocery item.', 500, [
        'error' => $exception->getMessage()
    ]);
}
