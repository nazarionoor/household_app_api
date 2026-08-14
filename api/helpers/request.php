<?php

function getJsonRequestBody(): array
{
    $rawBody = file_get_contents('php://input');

    if ($rawBody === false || trim($rawBody) === '') {
        return [];
    }

    $data = json_decode($rawBody, true);

    if (!is_array($data)) {
        return [];
    }

    return $data;
}

function requirePostMethod(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendErrorResponse('Method not allowed.', 405);
    }
}

function requireGetMethod(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        sendErrorResponse('Method not allowed.', 405);
    }
}

function getBearerToken(): ?string
{
    $authorizationHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

    if ($authorizationHeader === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        $authorizationHeader = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }

    if (!preg_match('/Bearer\s+(.+)/', $authorizationHeader, $matches)) {
        return null;
    }

    return trim($matches[1]);
}
