<?php

function applyCorsHeaders(): void
{
    $configPath = __DIR__ . '/../config/database.php';

    if (file_exists($configPath)) {
        require_once $configPath;
        $config = getAppConfig();
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

        if ($origin !== '' && in_array($origin, $config['allowedOrigins'], true)) {
            header('Access-Control-Allow-Origin: ' . $origin);
        }
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
}

function handleOptionsRequest(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

function sendJsonResponse(bool $success, string $message, array $data = [], int $statusCode = 200): void
{
    http_response_code($statusCode);

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);

    exit;
}

function sendErrorResponse(string $message, int $statusCode = 400, array $data = []): void
{
    sendJsonResponse(false, $message, $data, $statusCode);
}
