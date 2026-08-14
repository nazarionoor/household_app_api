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
    $listId = isset($_GET['listId']) ? (int) $_GET['listId'] : 0;

    requireGroceryHouseholdAccess($pdo, $userId, $householdId);
    $list = getGroceryListOrFail($pdo, $listId);

    if ((int) $list['GR_HOUSEHOLD_ID'] !== $householdId) {
        sendErrorResponse('This grocery list does not belong to the selected household.', 403);
    }

    $statement = $pdo->prepare(
        "SELECT
            gi_grocery_items.*,
            us_users.US_FIRST_NAME,
            us_users.US_LAST_NAME,
            us_users.US_EMAIL,
            marked_users.US_FIRST_NAME AS MARKED_FIRST_NAME,
            marked_users.US_LAST_NAME AS MARKED_LAST_NAME,
            marked_users.US_EMAIL AS MARKED_EMAIL
         FROM gi_grocery_items
         INNER JOIN us_users
            ON us_users.US_ID = gi_grocery_items.GI_CREATED_BY_USER_ID
         LEFT JOIN us_users AS marked_users
            ON marked_users.US_ID = gi_grocery_items.GI_MARKED_BY_USER_ID
         WHERE gi_grocery_items.GI_LIST_ID = :listId
           AND gi_grocery_items.GI_HOUSEHOLD_ID = :householdId
         ORDER BY
            FIELD(gi_grocery_items.GI_STATUS, 'pending', 'not_found', 'bought', 'archived'),
            gi_grocery_items.GI_CATEGORY IS NULL,
            gi_grocery_items.GI_CATEGORY ASC,
            gi_grocery_items.GI_ITEM_NAME ASC"
    );

    $statement->execute([
        ':listId' => $listId,
        ':householdId' => $householdId
    ]);

    sendJsonResponse(true, 'Archived grocery list items loaded.', [
        'list' => mapGroceryListRow($list),
        'items' => array_map('mapGroceryItemRow', $statement->fetchAll())
    ]);
} catch (Throwable $exception) {
    sendErrorResponse('Could not load archived grocery list items.', 500, [
        'error' => $exception->getMessage()
    ]);
}
