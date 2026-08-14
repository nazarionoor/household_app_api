<?php

function sendJsonResponse(bool $success, string $message, array $data = [], int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json');

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);

    exit;
}

function getJsonInput(): array
{
    $input = json_decode(file_get_contents('php://input'), true);

    if (!is_array($input)) {
        return [];
    }

    return $input;
}
