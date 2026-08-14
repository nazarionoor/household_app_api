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

    $email = strtolower(trim((string)($inputData['email'] ?? '')));

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendJsonResponse(false, 'A valid email is required.', 400);
    }

    $database = new Database();
    $connection = $database->getConnection();

    $userStatement = $connection->prepare(
        'SELECT US_ID, US_EMAIL
         FROM us_users
         WHERE US_EMAIL = :email
         LIMIT 1'
    );
    $userStatement->execute([':email' => $email]);
    $userData = $userStatement->fetch(PDO::FETCH_ASSOC);

    /*
     * Security note:
     * In production, return the same generic response whether the email exists or not.
     * For local development, this still returns success without exposing account details.
     */
    if (!$userData) {
        sendJsonResponse(true, 'If that email exists, a reset link has been created.');
    }

    $plainToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $plainToken);
    $expiresAt = (new DateTime('+1 hour'))->format('Y-m-d H:i:s');

    $updateStatement = $connection->prepare(
        'UPDATE us_users
         SET US_PASSWORD_RESET_TOKEN = :tokenHash,
             US_PASSWORD_RESET_EXPIRES_AT = :expiresAt,
             US_UPDATED_AT = CURRENT_TIMESTAMP
         WHERE US_ID = :userId'
    );
    $updateStatement->execute([
        ':tokenHash' => $tokenHash,
        ':expiresAt' => $expiresAt,
        ':userId' => $userData['US_ID']
    ]);

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $hostName = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $resetUrl = $scheme . '://' . $hostName . '/projects/household_app_api/api/reset_password.html?token=' . urlencode($plainToken);

    sendJsonResponse(true, 'Password reset link created. For local testing, use the link below.', 200, [
        'resetUrl' => $resetUrl,
        'expiresAt' => $expiresAt
    ]);
} catch (Throwable $exception) {
    sendJsonResponse(false, 'Server error while requesting password reset.', 500, [
        'details' => $exception->getMessage()
    ]);
}
