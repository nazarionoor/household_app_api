<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

$debugMode = true; // Local development only. Set false before production.

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function sendJsonResponse(int $statusCode, bool $success, string $message, array $data = []): void
{
    http_response_code($statusCode);
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJsonResponse(405, false, 'Method not allowed.');
}

require_once __DIR__ . '/../config/database.php';

$rawInput = file_get_contents('php://input');
$requestData = json_decode($rawInput, true);

if (!is_array($requestData)) {
    sendJsonResponse(400, false, 'Invalid JSON request.');
}

$userName = trim((string)($requestData['userName'] ?? ''));
$userEmail = strtolower(trim((string)($requestData['userEmail'] ?? '')));
$householdName = trim((string)($requestData['householdName'] ?? ''));
$userPassword = (string)($requestData['userPassword'] ?? '');

if ($userName === '' || $userEmail === '' || $householdName === '' || $userPassword === '') {
    sendJsonResponse(400, false, 'All fields are required.');
}

if (!filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
    sendJsonResponse(400, false, 'Invalid email address.');
}

if (strlen($userPassword) < 8) {
    sendJsonResponse(400, false, 'Password must have at least 8 characters.');
}

try {
    $databaseConnection = getDatabaseConnection();
    $databaseConnection->beginTransaction();

    $existingUserStatement = $databaseConnection->prepare(
        'SELECT US_ID FROM us_users WHERE US_EMAIL = :userEmail LIMIT 1'
    );
    $existingUserStatement->execute([':userEmail' => $userEmail]);

    if ($existingUserStatement->fetch()) {
        $databaseConnection->rollBack();
        sendJsonResponse(409, false, 'Email already exists.');
    }

    /*
     * IMPORTANT:
     * Your existing us_users foreign key points to ho_households(HO_ID), not hh_households(HH_ID).
     * So the household must be inserted into ho_households first, then that HO_ID is saved in us_users.
     */
    $householdStatement = $databaseConnection->prepare(
        'INSERT INTO ho_households (HO_NAME) VALUES (:householdName)'
    );
    $householdStatement->execute([':householdName' => $householdName]);
    $householdId = (int)$databaseConnection->lastInsertId();

    $passwordHash = password_hash($userPassword, PASSWORD_DEFAULT);

    $userStatement = $databaseConnection->prepare(
        'INSERT INTO us_users (US_NAME, US_EMAIL, US_PASSWORD_HASH, US_PRIMARY_HOUSEHOLD_ID)
         VALUES (:userName, :userEmail, :passwordHash, :householdId)'
    );
    $userStatement->execute([
        ':userName' => $userName,
        ':userEmail' => $userEmail,
        ':passwordHash' => $passwordHash,
        ':householdId' => $householdId
    ]);

    $userId = (int)$databaseConnection->lastInsertId();

    $membershipTableStatement = $databaseConnection->query(
        "SELECT COUNT(*)
         FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'uh_user_households'"
    );

    if ((int)$membershipTableStatement->fetchColumn() === 1) {
        $membershipStatement = $databaseConnection->prepare(
            'INSERT INTO uh_user_households (UH_USER_ID, UH_HOUSEHOLD_ID, UH_ROLE)
             VALUES (:userId, :householdId, :role)'
        );
        $membershipStatement->execute([
            ':userId' => $userId,
            ':householdId' => $householdId,
            ':role' => 'admin'
        ]);
    }

    $databaseConnection->commit();

    sendJsonResponse(201, true, 'Account created successfully.', [
        'userId' => $userId,
        'householdId' => $householdId
    ]);
} catch (Throwable $exception) {
    if (isset($databaseConnection) && $databaseConnection instanceof PDO && $databaseConnection->inTransaction()) {
        $databaseConnection->rollBack();
    }

    error_log('Create account error: ' . $exception->getMessage());

    $responseData = [];
    if ($debugMode) {
        $responseData['errorDetails'] = $exception->getMessage();
        $responseData['errorFile'] = basename($exception->getFile());
        $responseData['errorLine'] = $exception->getLine();
    }

    sendJsonResponse(500, false, 'Server error while creating account.', $responseData);
}
