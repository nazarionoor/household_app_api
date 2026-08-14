<?php

require_once __DIR__ . '/../../api/config/database.php';

$pdo = getDatabaseConnection();

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS gr_grocery_lists (
        GR_ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        GR_HOUSEHOLD_ID BIGINT UNSIGNED NOT NULL,
        GR_CREATED_BY_USER_ID BIGINT UNSIGNED NOT NULL,
        GR_TITLE VARCHAR(160) NOT NULL,
        GR_STATUS ENUM('active', 'closed', 'archived') NOT NULL DEFAULT 'active',
        GR_OPENED_AT DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        GR_CLOSED_AT DATETIME NULL,
        GR_CLOSED_BY_USER_ID BIGINT UNSIGNED NULL,
        GR_CREATED_AT TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        GR_UPDATED_AT TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (GR_ID),
        KEY IDX_gr_grocery_lists_household_status (GR_HOUSEHOLD_ID, GR_STATUS),
        KEY FK_gr_grocery_lists_created_by_user (GR_CREATED_BY_USER_ID),
        KEY FK_gr_grocery_lists_closed_by_user (GR_CLOSED_BY_USER_ID),
        CONSTRAINT FK_gr_grocery_lists_household
            FOREIGN KEY (GR_HOUSEHOLD_ID) REFERENCES ho_households (HO_ID)
            ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT FK_gr_grocery_lists_created_by_user
            FOREIGN KEY (GR_CREATED_BY_USER_ID) REFERENCES us_users (US_ID)
            ON DELETE RESTRICT ON UPDATE CASCADE,
        CONSTRAINT FK_gr_grocery_lists_closed_by_user
            FOREIGN KEY (GR_CLOSED_BY_USER_ID) REFERENCES us_users (US_ID)
            ON DELETE SET NULL ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS gi_grocery_items (
        GI_ID BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        GI_LIST_ID BIGINT UNSIGNED NOT NULL,
        GI_HOUSEHOLD_ID BIGINT UNSIGNED NOT NULL,
        GI_CREATED_BY_USER_ID BIGINT UNSIGNED NOT NULL,
        GI_ITEM_NAME VARCHAR(160) NOT NULL,
        GI_QUANTITY VARCHAR(60) NULL,
        GI_UNIT VARCHAR(60) NULL,
        GI_CATEGORY VARCHAR(100) NULL,
        GI_NOTES TEXT NULL,
        GI_STATUS ENUM('pending', 'bought', 'not_found', 'archived') NOT NULL DEFAULT 'pending',
        GI_IS_CARRY_OVER TINYINT(1) NOT NULL DEFAULT 0,
        GI_CARRIED_FROM_ITEM_ID BIGINT UNSIGNED NULL,
        GI_MARKED_BY_USER_ID BIGINT UNSIGNED NULL,
        GI_MARKED_AT DATETIME NULL,
        GI_CREATED_AT TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
        GI_UPDATED_AT TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (GI_ID),
        KEY IDX_gi_grocery_items_list_status (GI_LIST_ID, GI_STATUS),
        KEY IDX_gi_grocery_items_household_user (GI_HOUSEHOLD_ID, GI_CREATED_BY_USER_ID),
        KEY FK_gi_grocery_items_created_by_user (GI_CREATED_BY_USER_ID),
        KEY FK_gi_grocery_items_marked_by_user (GI_MARKED_BY_USER_ID),
        KEY FK_gi_grocery_items_carried_from_item (GI_CARRIED_FROM_ITEM_ID),
        CONSTRAINT FK_gi_grocery_items_list
            FOREIGN KEY (GI_LIST_ID) REFERENCES gr_grocery_lists (GR_ID)
            ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT FK_gi_grocery_items_household
            FOREIGN KEY (GI_HOUSEHOLD_ID) REFERENCES ho_households (HO_ID)
            ON DELETE CASCADE ON UPDATE CASCADE,
        CONSTRAINT FK_gi_grocery_items_created_by_user
            FOREIGN KEY (GI_CREATED_BY_USER_ID) REFERENCES us_users (US_ID)
            ON DELETE RESTRICT ON UPDATE CASCADE,
        CONSTRAINT FK_gi_grocery_items_marked_by_user
            FOREIGN KEY (GI_MARKED_BY_USER_ID) REFERENCES us_users (US_ID)
            ON DELETE SET NULL ON UPDATE CASCADE,
        CONSTRAINT FK_gi_grocery_items_carried_from_item
            FOREIGN KEY (GI_CARRIED_FROM_ITEM_ID) REFERENCES gi_grocery_items (GI_ID)
            ON DELETE SET NULL ON UPDATE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
);

header('Content-Type: application/json; charset=utf-8');

echo json_encode([
    'success' => true,
    'message' => 'Groceries migration completed successfully.',
    'tables' => [
        'gr_grocery_lists',
        'gi_grocery_items'
    ]
]);
