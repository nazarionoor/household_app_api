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
    $filterUserId = isset($_GET['userId']) && $_GET['userId'] !== '' && $_GET['userId'] !== 'all'
        ? (int) $_GET['userId']
        : 0;
    $status = isset($_GET['status']) ? strtolower(trim((string) $_GET['status'])) : 'active';

    requireGroceryHouseholdAccess($pdo, $userId, $householdId);

    $activeList = getOrCreateActiveGroceryList($pdo, $householdId, $userId);
    $params = [
        ':householdId' => $householdId
    ];

    $where = ['gi_grocery_items.GI_HOUSEHOLD_ID = :householdId'];

    if ($status === 'active') {
        $where[] = 'gr_grocery_lists.GR_STATUS = "active"';
        $where[] = 'gi_grocery_items.GI_STATUS <> "archived"';
    } elseif ($status === 'pending') {
        $where[] = 'gr_grocery_lists.GR_STATUS = "active"';
        $where[] = 'gi_grocery_items.GI_STATUS = "pending"';
    } elseif ($status === 'bought') {
        $where[] = 'gr_grocery_lists.GR_STATUS = "active"';
        $where[] = 'gi_grocery_items.GI_STATUS = "bought"';
    } elseif ($status === 'not_found') {
        $where[] = 'gr_grocery_lists.GR_STATUS = "active"';
        $where[] = 'gi_grocery_items.GI_STATUS = "not_found"';
    } elseif ($status === 'all') {
        $where[] = 'gi_grocery_items.GI_STATUS <> "archived"';
    } elseif ($status === 'archived') {
        $where[] = 'gi_grocery_items.GI_STATUS = "archived"';
    } else {
        sendErrorResponse('status must be active, pending, bought, not_found, all, or archived.', 422);
    }

    if ($filterUserId > 0) {
        $where[] = 'gi_grocery_items.GI_CREATED_BY_USER_ID = :filterUserId';
        $params[':filterUserId'] = $filterUserId;
    }

    $sql = '
        SELECT
            gi_grocery_items.*,
            us_users.US_FIRST_NAME,
            us_users.US_LAST_NAME,
            us_users.US_EMAIL,
            marked_users.US_FIRST_NAME AS MARKED_FIRST_NAME,
            marked_users.US_LAST_NAME AS MARKED_LAST_NAME,
            marked_users.US_EMAIL AS MARKED_EMAIL
        FROM gi_grocery_items
        INNER JOIN gr_grocery_lists
            ON gr_grocery_lists.GR_ID = gi_grocery_items.GI_LIST_ID
        INNER JOIN us_users
            ON us_users.US_ID = gi_grocery_items.GI_CREATED_BY_USER_ID
        LEFT JOIN us_users AS marked_users
            ON marked_users.US_ID = gi_grocery_items.GI_MARKED_BY_USER_ID
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY
            FIELD(gi_grocery_items.GI_STATUS, "pending", "not_found", "bought", "archived"),
            gi_grocery_items.GI_CATEGORY IS NULL,
            gi_grocery_items.GI_CATEGORY ASC,
            gi_grocery_items.GI_ITEM_NAME ASC
    ';

    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    $items = array_map('mapGroceryItemRow', $statement->fetchAll());

    sendJsonResponse(true, 'Grocery items loaded.', [
        'list' => mapGroceryListRow($activeList),
        'items' => $items
    ]);
} catch (Throwable $exception) {
    sendErrorResponse('Could not load grocery items.', 500, [
        'error' => $exception->getMessage()
    ]);
}
