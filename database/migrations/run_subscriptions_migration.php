<?php

require_once __DIR__ . '/../../api/config/database.php';

$pdo = getDatabaseConnection();

function columnExists(PDO $pdo, string $tableName, string $columnName): bool
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*) AS TOTAL
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :tableName
           AND COLUMN_NAME = :columnName'
    );

    $statement->execute([
        ':tableName' => $tableName,
        ':columnName' => $columnName
    ]);

    return (int) $statement->fetch()['TOTAL'] > 0;
}

function indexExists(PDO $pdo, string $tableName, string $indexName): bool
{
    $statement = $pdo->prepare(
        'SELECT COUNT(*) AS TOTAL
         FROM INFORMATION_SCHEMA.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :tableName
           AND INDEX_NAME = :indexName'
    );

    $statement->execute([
        ':tableName' => $tableName,
        ':indexName' => $indexName
    ]);

    return (int) $statement->fetch()['TOTAL'] > 0;
}

$pdo->exec(
    "ALTER TABLE su_subscriptions
     MODIFY COLUMN SU_RENEWAL_INTERVAL ENUM('daily', 'weekly', 'monthly', 'quarterly', 'yearly') NOT NULL DEFAULT 'monthly'"
);

$columns = [
    'SU_LINK' => 'ALTER TABLE su_subscriptions ADD COLUMN SU_LINK VARCHAR(500) NULL AFTER SU_NAME',
    'SU_SUBSCRIPTION_DATE' => 'ALTER TABLE su_subscriptions ADD COLUMN SU_SUBSCRIPTION_DATE DATE NULL AFTER SU_LINK',
    'SU_EXPIRATION_DATE' => 'ALTER TABLE su_subscriptions ADD COLUMN SU_EXPIRATION_DATE DATE NULL AFTER SU_SUBSCRIPTION_DATE',
    'SU_CATEGORY' => 'ALTER TABLE su_subscriptions ADD COLUMN SU_CATEGORY VARCHAR(100) NULL AFTER SU_RENEWAL_INTERVAL',
    'SU_PAYMENT_METHOD' => 'ALTER TABLE su_subscriptions ADD COLUMN SU_PAYMENT_METHOD VARCHAR(100) NULL AFTER SU_CATEGORY',
    'SU_AUTO_RENEW' => 'ALTER TABLE su_subscriptions ADD COLUMN SU_AUTO_RENEW TINYINT(1) NOT NULL DEFAULT 1 AFTER SU_PAYMENT_METHOD',
    'SU_REMINDER_DAYS' => 'ALTER TABLE su_subscriptions ADD COLUMN SU_REMINDER_DAYS INT UNSIGNED NOT NULL DEFAULT 7 AFTER SU_AUTO_RENEW'
];

foreach ($columns as $columnName => $sql) {
    if (!columnExists($pdo, 'su_subscriptions', $columnName)) {
        $pdo->exec($sql);
    }
}

$pdo->exec(
    'UPDATE su_subscriptions
     SET SU_SUBSCRIPTION_DATE = COALESCE(SU_SUBSCRIPTION_DATE, SU_NEXT_RENEWAL_DATE)
     WHERE SU_SUBSCRIPTION_DATE IS NULL'
);

$pdo->exec(
    'ALTER TABLE su_subscriptions
     MODIFY COLUMN SU_SUBSCRIPTION_DATE DATE NOT NULL'
);

$indexes = [
    'IDX_su_subscriptions_created_by' => 'CREATE INDEX IDX_su_subscriptions_created_by ON su_subscriptions (SU_CREATED_BY_USER_ID)',
    'IDX_su_subscriptions_expiration' => 'CREATE INDEX IDX_su_subscriptions_expiration ON su_subscriptions (SU_EXPIRATION_DATE)'
];

foreach ($indexes as $indexName => $sql) {
    if (!indexExists($pdo, 'su_subscriptions', $indexName)) {
        $pdo->exec($sql);
    }
}

header('Content-Type: application/json');

echo json_encode([
    'success' => true,
    'message' => 'Subscriptions migration completed.'
]);
