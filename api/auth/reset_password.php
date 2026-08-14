\
<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';

function sendJsonResponse(bool $success, string $message, int $statusCode = 200, array $extraData = []): void
{
    http_response_code($statusCode);
    echo json_encode(array_merge([
        'success' => $success,
        'message' => $message
    ], $extraData));
    exit;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(false, 'Only POST requests are allowed.', 405);
    }

    $rawInput = file_get_contents('php://input');
    $inputData = json_decode($rawInput, true);

    if (!is_array($inputData)) {
        sendJsonResponse(false, 'Invalid JSON payload.', 400);
    }

    $plainToken = trim((string)($inputData['token'] ?? ''));
    $password = (string)($inputData['password'] ?? '');
    $confirmPassword = (string)($inputData['confirmPassword'] ?? '');

    if ($plainToken === '') {
        sendJsonResponse(false, 'Reset token is required.', 400);
    }

    if (strlen($password) < 8) {
        sendJsonResponse(false, 'Password must be at least 8 characters.', 400);
    }

    if ($password !== $confirmPassword) {
        sendJsonResponse(false, 'Passwords do not match.', 400);
    }

    $tokenHash = hash('sha256', $plainToken);
    $database = new Database();
    $connection = $database->getConnection();

    $userStatement = $connection->prepare(
        'SELECT US_ID
         FROM us_users
         WHERE US_PASSWORD_RESET_TOKEN = :tokenHash
           AND US_PASSWORD_RESET_EXPIRES_AT >= NOW()
         LIMIT 1'
    );
    $userStatement->execute([':tokenHash' => $tokenHash]);
    $userData = $userStatement->fetch(PDO::FETCH_ASSOC);

    if (!$userData) {
        sendJsonResponse(false, 'Invalid or expired reset token.', 400);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $updateStatement = $connection->prepare(
        'UPDATE us_users
         SET US_PASSWORD_HASH = :passwordHash,
             US_PASSWORD_RESET_TOKEN = NULL,
             US_PASSWORD_RESET_EXPIRES_AT = NULL,
             US_UPDATED_AT = CURRENT_TIMESTAMP
         WHERE US_ID = :userId'
    );
    $updateStatement->execute([
        ':passwordHash' => $passwordHash,
        ':userId' => $userData['US_ID']
    ]);

    sendJsonResponse(true, 'Password updated successfully. You can now log in.');
} catch (Throwable $exception) {
    sendJsonResponse(false, 'Server error while resetting password.', 500, [
        'details' => $exception->getMessage()
    ]);
}
