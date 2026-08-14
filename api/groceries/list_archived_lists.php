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

    $statement = $pdo->prepare(
        "SELECT
            gr_grocery_lists.*,
            COUNT(gi_grocery_items.GI_ID) AS ITEMS_COUNT,
            SUM(CASE WHEN gi_grocery_items.GI_STATUS = 'bought' THEN 1 ELSE 0 END) AS BOUGHT_COUNT,
            SUM(CASE WHEN gi_grocery_items.GI_STATUS = 'not_found' THEN 1 ELSE 0 END) AS NOT_FOUND_COUNT,
            SUM(CASE WHEN gi_grocery_items.GI_STATUS = 'pending' THEN 1 ELSE 0 END) AS PENDING_COUNT
         FROM gr_grocery_lists
         LEFT JOIN gi_grocery_items
            ON gi_grocery_items.GI_LIST_ID = gr_grocery_lists.GR_ID
         WHERE gr_grocery_lists.GR_HOUSEHOLD_ID = :householdId
           AND gr_grocery_lists.GR_STATUS IN ('closed', 'archived')
         GROUP BY gr_grocery_lists.GR_ID
         ORDER BY COALESCE(gr_grocery_lists.GR_CLOSED_AT, gr_grocery_lists.GR_UPDATED_AT) DESC,
                  gr_grocery_lists.GR_ID DESC"
    );

    $statement->execute([
        ':householdId' => $householdId
    ]);

    $lists = array_map(function (array $row): array {
        $list = mapGroceryListRow($row);
        $list['itemsCount'] = (int) ($row['ITEMS_COUNT'] ?? 0);
        $list['boughtCount'] = (int) ($row['BOUGHT_COUNT'] ?? 0);
        $list['notFoundCount'] = (int) ($row['NOT_FOUND_COUNT'] ?? 0);
        $list['pendingCount'] = (int) ($row['PENDING_COUNT'] ?? 0);
        return $list;
    }, $statement->fetchAll());

    sendJsonResponse(true, 'Archived grocery lists loaded.', [
        'lists' => $lists
    ]);
} catch (Throwable $exception) {
    sendErrorResponse('Could not load archived grocery lists.', 500, [
        'error' => $exception->getMessage()
    ]);
}
