<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/database.php';

try {
    $databaseConnection = getDatabaseConnection();

    $tablesStatement = $databaseConnection->query(
        "SELECT TABLE_NAME
         FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME IN ('hh_households', 'us_users', 'uh_user_households')
         ORDER BY TABLE_NAME"
    );

    echo json_encode([
        'success' => true,
        'message' => 'Database connection works.',
        'database' => $databaseConnection->query('SELECT DATABASE()')->fetchColumn(),
        'tablesFound' => $tablesStatement->fetchAll(PDO::FETCH_COLUMN)
    ]);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed.',
        'errorDetails' => $exception->getMessage()
    ]);
}
