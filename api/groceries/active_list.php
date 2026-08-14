<?php

require_once __DIR__ . '/grocery_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    applyCorsHeaders();
    handleOptionsRequest();
    sendErrorResponse('Method not allowed.', 405);
}

try {
    $pdo = applyGroceriesBootstrap();
    $userId = getAuthenticatedUserId($pdo);

    $householdId = isset($_GET['householdId']) ? (int) $_GET['householdId'] : 0;
    requireGroceryHouseholdAccess($pdo, $userId, $householdId);

    $activeList = getOrCreateActiveGroceryList($pdo, $householdId, $userId);

    sendJsonResponse(true, 'Active grocery list loaded.', [
        'list' => mapGroceryListRow($activeList)
    ]);
} catch (Throwable $exception) {
    sendErrorResponse('Could not load active grocery list.', 500, [
        'error' => $exception->getMessage()
    ]);
}
