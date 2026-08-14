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
    $status = isset($body['status']) ? strtolower(trim((string) $body['status'])) : '';

    if (!in_array($status, ['pending', 'bought', 'not_found', 'archived'], true)) {
        sendErrorResponse('status must be pending, bought, not_found, or archived.', 422);
    }

    $item = getGroceryItemOrFail($pdo, $itemId);
    requireGroceryHouseholdAccess($pdo, $userId, (int) $item['GI_HOUSEHOLD_ID']);

    $statement = $pdo->prepare(
        'UPDATE gi_grocery_items
         SET GI_STATUS = :status,
             GI_MARKED_BY_USER_ID = :markedByUserId,
             GI_MARKED_AT = CASE WHEN :statusForDate = "pending" THEN NULL ELSE NOW() END,
             GI_UPDATED_AT = CURRENT_TIMESTAMP
         WHERE GI_ID = :itemId'
    );

    $statement->execute([
        ':itemId' => $itemId,
        ':status' => $status,
        ':statusForDate' => $status,
        ':markedByUserId' => $status === 'pending' ? null : $userId
    ]);

    sendJsonResponse(true, 'Grocery item status updated successfully.');
} catch (Throwable $exception) {
    sendErrorResponse('Could not update grocery item status.', 500, [
        'error' => $exception->getMessage()
    ]);
}
